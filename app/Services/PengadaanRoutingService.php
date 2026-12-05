<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Fasad statis PengadaanRoutingService untuk penetapan jalur pengadaan berbasis nominal HPS, efisiensi anggaran akhir, dan delegasi jadwal reminder.
 */

namespace App\Services;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Services\Paket\SyncPengadaanReminderScheduleService;

/**
 * Service Penentuan Jalur & Fasad Penjadwalan Reminder (PengadaanRoutingService)
 *
 * Mempertahankan API statis terpadu untuk auto-routing 3 jalur nominal dan efisiensi anggaran akhir sekaligus
 * mendelegasikan orkestrasi sinkronisasi jadwal reminder ke `SyncPengadaanReminderScheduleService`.
 *
 * Parameter konstruktor: Tidak ada (seluruh utilitas bersifat statis).
 * Nilai kembali         : Kumpulan metode statis mutasi routing, efisiensi pagu, dan sinkronisasi reminder.
 *
 * Contoh pemanggilan:
 * `PengadaanRoutingService::assignJalur($paket);`
 */
class PengadaanRoutingService
{
    /**
     * Menentukan jalur pengadaan paket otomatis berdasarkan batas nilai HPS atau alokasi pagu paket.
     *
     * @param  PaketPengadaan  $paket  Model paket yang diisi `jalur_routing` serta dikosongkan `nomor_memo_ppbj` bila jalur PPK.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::assignJalur($paket);`
     */
    public static function assignJalur(PaketPengadaan $paket): void
    {
        // memprioritaskan nilai_hps terbaru lalu jatuh ke alokasi_pagu_paket agar routing tetap konsisten bila salah satu bernilai 0.
        $nominal = (float) ($paket->nilai_hps ?: $paket->alokasi_pagu_paket);
        $paket->jalur_routing = PaketPengadaan::tentukanRouting($nominal);

        // mengosongkan nomor memo PPBJ pada jalur >200jt karena proses penawaran/lelang dikawal langsung oleh PPK tanpa memo pengadaan PPBJ.
        if ($paket->jalur_routing === PaketPengadaan::ROUTING_PPK) {
            $paket->nomor_memo_ppbj = null;
        }
    }

    /**
     * Mengembalikan selisih efisiensi anggaran ke saldo MAK, alokasi MAK, pagu permohonan, dan HPS paket saat harga akhir lebih rendah.
     *
     * @param  PaketPengadaan  $paket  Paket pengadaan terkait.
     * @param  float  $hpsLama  Plafon perkiraan harga sebelum realisasi akhir dicatat.
     * @param  float  $nilaiRealisasi  Nominal akhir hasil belanja langsung atau kontrak.
     * @return float Nominal selisih efisiensi yang dikembalikan ke pos anggaran.
     *
     * Contoh pemanggilan:
     * `$hemat = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir($paket, $hpsLama, $hargaAkhir);`
     */
    public static function terapkanEfisiensiAnggaranAkhir(PaketPengadaan $paket, float $hpsLama, float $nilaiRealisasi): float
    {
        $selisihEfisiensi = max(0.0, $hpsLama - $nilaiRealisasi);
        if ($selisihEfisiensi <= 0.0) {
            return 0.0;
        }

        $paket->nilai_hps = $nilaiRealisasi;
        $paket->alokasi_pagu_paket = $nilaiRealisasi;

        $permohonan = $paket->permohonan;
        if ($permohonan) {
            $permohonan->estimasi_total_pagu = max(0.0, (float) $permohonan->estimasi_total_pagu - $selisihEfisiensi);
            $permohonan->save();

            if (! empty($permohonan->kode_mak)) {
                $mak = AnggaranMAK::lockForUpdate()->find($permohonan->kode_mak);
                if ($mak) {
                    $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + $selisihEfisiensi;
                    $mak->save();
                }

                $alokasi = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
                    ->where('kode_mak', $permohonan->kode_mak)
                    ->first();
                if ($alokasi) {
                    $alokasi->nominal_alokasi = max(0.0, (float) $alokasi->nominal_alokasi - $selisihEfisiensi);
                    $alokasi->save();
                }
            }
        }

        return $selisihEfisiensi;
    }

    /**
     * Menerbitkan notifikasi dan jadwal pengingat Belanja Langsung melalui `SyncPengadaanReminderScheduleService`.
     *
     * @param  PaketPengadaan  $paket  Paket belanja langsung.
     * @param  string|null  $jadwalPengiriman  Tanggal target pengiriman opsional.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::generateBelanjaLangsungReminder($paket, '2026-11-30');`
     */
    public static function generateBelanjaLangsungReminder(PaketPengadaan $paket, ?string $jadwalPengiriman = null): void
    {
        app(SyncPengadaanReminderScheduleService::class)->generateBelanjaLangsungReminder($paket, $jadwalPengiriman);
    }

    /**
     * Menyinkronkan jadwal pengingat pengiriman dan termin Kontrak/SPK melalui `SyncPengadaanReminderScheduleService`.
     *
     * @param  KontrakSPK  $spk  Entitas kontrak SPK aktif.
     * @param  PaketPengadaan|null  $paket  Paket opsional bila sudah dimuat.
     * @param  array<int, string>|null  $targetPermissions  Daftar izin RBAC penerima pilihan PPBJ (opsional).
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::syncKontrakSchedules($spk, $paket, ['spk.create', 'pembayaran.pencairan_sp2d']);`
     */
    public static function syncKontrakSchedules(KontrakSPK $spk, ?PaketPengadaan $paket = null, ?array $targetPermissions = null): void
    {
        app(SyncPengadaanReminderScheduleService::class)->syncKontrakSchedules($spk, $paket, $targetPermissions);
    }

    /**
     * Menyinkronkan jadwal jatuh tempo pembayaran melalui `SyncPengadaanReminderScheduleService`.
     *
     * @param  Pembayaran  $pembayaran  Tagihan pembayaran terkait.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::syncPembayaranSchedules($pembayaran);`
     */
    public static function syncPembayaranSchedules(Pembayaran $pembayaran): void
    {
        app(SyncPengadaanReminderScheduleService::class)->syncPembayaranSchedules($pembayaran);
    }

    /**
     * Menonaktifkan jadwal pengingat aktif milik paket tertentu melalui `SyncPengadaanReminderScheduleService`.
     *
     * @param  string  $nomorPaket  Nomor paket pengadaan.
     * @param  bool  $onlyNonRecurringDelivery  True untuk hanya mematikan reminder pengiriman non-recurring.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::deactivateForPaket($paket->nomor_paket, true);`
     */
    public static function deactivateForPaket(string $nomorPaket, bool $onlyNonRecurringDelivery = false): void
    {
        app(SyncPengadaanReminderScheduleService::class)->deactivateForPaket($nomorPaket, $onlyNonRecurringDelivery);
    }

    /**
     * Menonaktifkan jadwal jatuh tempo pembayaran melalui `SyncPengadaanReminderScheduleService`.
     *
     * @param  string  $nomorPembayaran  Nomor tagihan pembayaran.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::deactivateForPembayaran($pembayaran->nomor_pembayaran);`
     */
    public static function deactivateForPembayaran(string $nomorPembayaran): void
    {
        app(SyncPengadaanReminderScheduleService::class)->deactivateForPembayaran($nomorPembayaran);
    }

    /**
     * Membangkitkan pengingat jadwal SPK paket secara idempoten.
     *
     * @param  PaketPengadaan  $paket  Konteks paket pengadaan.
     * @param  KontrakSPK|null  $spk  Objek SPK eksplisit opsional.
     * @param  array<int, string>|null  $targetPermissions  Daftar izin RBAC penerima pilihan PPBJ (opsional).
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PengadaanRoutingService::generateReminders($paket, $kontrak, $targetPermissions);`
     */
    public static function generateReminders(PaketPengadaan $paket, ?KontrakSPK $spk = null, ?array $targetPermissions = null): void
    {
        $spk = $spk ?? $paket->kontrakSpk;
        if ($spk) {
            self::syncKontrakSchedules($spk, $paket, $targetPermissions);
        }
    }
}
