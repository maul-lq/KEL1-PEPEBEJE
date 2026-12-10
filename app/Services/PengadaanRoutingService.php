<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Fasad statis PengadaanRoutingService untuk penetapan jalur pengadaan berbasis nominal HPS, efisiensi anggaran akhir, dan delegasi jadwal reminder.
 */

namespace App\Services;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Services\Paket\SyncPengadaanReminderScheduleService;
use App\Services\Verifikasi\SyncAlokasiMakService;
use Illuminate\Support\Facades\Auth;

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
 * `$hemat = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir($paket, $hpsLama, $hargaAkhir);`
 */
class PengadaanRoutingService
{
    /**
     * Mengembalikan selisih efisiensi anggaran ke saldo MAK, alokasi MAK, pagu permohonan, dan HPS paket saat harga akhir lebih rendah.
     *
     * @param  PaketPengadaan  $paket  Paket pengadaan terkait.
     * @param  float  $hpsLama  Plafon perkiraan harga sebelum realisasi akhir dicatat.
     * @param  float  $nilaiRealisasi  Nominal akhir hasil belanja langsung atau kontrak.
     * @param  int|null  $actorId  ID pengguna pelaksana untuk pencatatan AuditLog pada `anggaran_mak`.
     * @return float Nominal selisih efisiensi yang dikembalikan ke pos anggaran.
     *
     * Contoh pemanggilan:
     * `$hemat = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir($paket, $hpsLama, $hargaAkhir, $user->id_user);`
     */
    public static function terapkanEfisiensiAnggaranAkhir(
        PaketPengadaan $paket,
        float $hpsLama,
        float $nilaiRealisasi,
        ?int $actorId = null
    ): float {
        $hpsLama = round($hpsLama, 2);
        $nilaiRealisasi = round($nilaiRealisasi, 2);
        $selisihEfisiensi = max(0.0, round($hpsLama - $nilaiRealisasi, 2));

        if ($selisihEfisiensi > 0.0) {
            $paket->nilai_hps = $nilaiRealisasi;
        }

        $permohonan = $paket->nomor_surat
            ? PermohonanPengadaan::where('nomor_surat', $paket->nomor_surat)->lockForUpdate()->first()
            : null;

        if ($permohonan) {
            // menyelaraskan penuh alokasi MAK dan estimasi permohonan ke nilai realisasi akhir melalui layanan terpusat agar selisih tercatat di AuditLog.
            $mutasi = app(SyncAlokasiMakService::class)->adjustExistingAllocation(
                $permohonan,
                $nilaiRealisasi,
                $actorId ?? (int) (Auth::id() ?? 1),
                'EFISIENSI_ANGGARAN_REALISASI',
                "Efisiensi anggaran realisasi paket {$paket->nomor_paket}",
                false
            );
            $permohonan->estimasi_total_pagu = $nilaiRealisasi;
            $permohonan->save();

            if ($mutasi['selisih'] < 0) {
                return round(abs($mutasi['selisih']), 2);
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
