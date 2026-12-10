<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyinkronkan pembuatan, pembaruan idempoten, dan penonaktifan jadwal reminder Belanja Langsung, Kontrak/SPK, serta Pembayaran.
 */

namespace App\Services\Paket;

use App\Models\KontrakSPK;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\Reminder;
use App\Services\Notifikasi\ManageReminderScheduleService;
use App\Services\PengadaanNotificationService;
use Carbon\Carbon;

/**
 * Layanan Sinkronisasi Jadwal Reminder Paket & Pembayaran
 *
 * Dipanggil oleh fasad statis `PengadaanRoutingService` agar pembentukan jadwal H-2/Hari-H dan penonaktifan
 * alarm selesai/lunas terpusat dalam satu layanan idempoten.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Pembaruan dan penciptaan rekaman `Reminder` beserta penerima awalnya.
 *
 * Contoh pemanggilan:
 * `app(SyncPengadaanReminderScheduleService::class)->syncKontrakSchedules($spk);`
 */
class SyncPengadaanReminderScheduleService
{
    /**
     * Menerbitkan notifikasi selesai Belanja Langsung (<=50jt) dan membuat jadwal pengingat pengiriman jika tanggal target tersedia.
     *
     * @param  PaketPengadaan  $paket  Paket belanja langsung terkait.
     * @param  string|null  $jadwalPengiriman  Tanggal target kedatangan barang opsional.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$sync->generateBelanjaLangsungReminder($paket, '2026-11-30');`
     */
    public function generateBelanjaLangsungReminder(PaketPengadaan $paket, ?string $jadwalPengiriman = null): void
    {
        $nominal = (float) ($paket->nominal_harga_akhir ?: $paket->nilai_hps);

        // memakai firstOrCreate pada master reminder agar pemanggilan ulang tidak membanjiri pengguna dengan alert kwitansi ganda.
        $reminderBelanja = Reminder::firstOrCreate(
            [
                'nomor_paket' => $paket->nomor_paket,
                'tipe_reminder' => 'belanja_langsung_kwitansi',
                'parent_reminder_id' => null,
            ],
            [
                'waktu_trigger' => now(),
                'interval_bulan' => null,
                'is_recurring' => false,
                'is_active' => false,
                'last_triggered_at' => now(),
                'target_permissions' => ['penerimaan.bast_create', 'pembayaran.pencairan_sp2d'],
                'judul_alert' => 'Belanja Langsung Selesai: '.$paket->nama_paket,
                'pesan_alert' => 'Belanja Langsung (Kwitansi '.($paket->nomor_kwitansi_belanja ?? '-').') senilai Rp '.number_format($nominal, 0, ',', '.').' telah dicatat tanpa kontrak. Menunggu pemeriksaan barang Perlengkapan.',
            ]
        );

        $users = PengadaanNotificationService::resolveActiveUsersByLogicalRoles(['perlengkapan', 'keuangan']);

        foreach ($users as $targetUser) {
            NotifikasiUser::firstOrCreate(
                [
                    'id_user' => $targetUser->id_user,
                    'id_reminder' => $reminderBelanja->id_reminder,
                ],
                [
                    'is_read' => false,
                    'is_dismissed' => false,
                ]
            );
        }

        if ($jadwalPengiriman) {
            $jadwalCarbon = Carbon::parse($jadwalPengiriman);

            $this->upsertSchedule(
                [
                    'nomor_paket' => $paket->nomor_paket,
                    'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
                    'parent_reminder_id' => null,
                ],
                [
                    'waktu_trigger' => $jadwalCarbon->copy()->startOfDay(),
                    'interval_bulan' => null,
                    'is_recurring' => false,
                    'is_active' => true,
                    'target_permissions' => ['penerimaan.bast_create', 'spk.create', 'reviu.ppk'],
                    'judul_alert' => 'Jadwal Pengiriman Belanja Langsung: '.$paket->nama_paket,
                    'pesan_alert' => 'Target kedatangan barang Belanja Langsung pada '.$jadwalCarbon->format('d M Y').'.',
                ]
            );

            // menambahkan jadwal H-2 terpisah agar unit Perlengkapan dan pengawal paket punya jeda persiapan gudang sebelum barang tiba.
            $this->upsertSchedule(
                [
                    'nomor_paket' => $paket->nomor_paket,
                    'tipe_reminder' => Reminder::TIPE_H_MINUS_2_TERMIN,
                    'parent_reminder_id' => null,
                ],
                [
                    'waktu_trigger' => $jadwalCarbon->copy()->subDays(2)->startOfDay(),
                    'interval_bulan' => null,
                    'is_recurring' => false,
                    'is_active' => true,
                    'target_permissions' => ['penerimaan.bast_create', 'spk.create', 'reviu.ppk'],
                    'judul_alert' => 'H-2 Pengiriman Belanja Langsung: '.$paket->nama_paket,
                    'pesan_alert' => 'Memasuki H-2 target kedatangan barang Belanja Langsung ('.$jadwalCarbon->format('d M Y').').',
                ]
            );
        }
    }

    /**
     * Menyinkronkan jadwal reminder pengiriman (sekali jalan maupun berkala bulanan) serta H-2 dari Kontrak/SPK.
     *
     * @param  KontrakSPK  $spk  Entitas kontrak SPK aktif.
     * @param  PaketPengadaan|null  $paket  Paket terkait bila sudah termuat.
     * @param  array<int, string>|null  $targetPermissions  Daftar izin RBAC penerima pilihan PPBJ (null = gunakan default tanpa menimpa konfigurasi tersimpan).
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$sync->syncKontrakSchedules($spk, $paket, ['spk.create', 'pembayaran.pencairan_sp2d']);`
     */
    public function syncKontrakSchedules(KontrakSPK $spk, ?PaketPengadaan $paket = null, ?array $targetPermissions = null): void
    {
        $paket = $paket ?? $spk->paket;
        // melewati pembuatan jadwal jika paket sudah final/batal atau SPK masih draft agar pengingat tidak memicu alarm palsu.
        if (! $paket || in_array($paket->status_paket, ['selesai', 'batal'], true)) {
            return;
        }

        if (! in_array($spk->status_spk, ['terbit', 'aktif'], true)) {
            return;
        }

        // menyamakan sifat kontrak termin bulanan dan kontrak tahunan menjadi pengingat berkala setiap 1 bulan sesuai FR 12.3.
        $intervalBulan = match ($spk->sifat_kontrak) {
            KontrakSPK::TIPE_TERMIN_BULANAN, KontrakSPK::TIPE_KONTRAK_TAHUNAN => 1,
            default => null,
        };
        $isRecurring = $intervalBulan !== null;

        // memulai siklus bulanan dari jadwal_pengiriman (atau tanggal_mulai + 1 bulan bila kosong) agar kontrak tahunan langsung aktif di bulan pertama.
        if (! empty($spk->jadwal_pengiriman)) {
            $jadwalCarbon = Carbon::parse($spk->jadwal_pengiriman);
        } elseif ($isRecurring && ! empty($spk->tanggal_mulai)) {
            $jadwalCarbon = Carbon::parse($spk->tanggal_mulai)->addMonthsNoOverflow(1);
            if (! empty($spk->tanggal_selesai)) {
                $batasAkhir = Carbon::parse($spk->tanggal_selesai);
                if ($jadwalCarbon->gt($batasAkhir)) {
                    $jadwalCarbon = $batasAkhir;
                }
            }
        } elseif (! empty($spk->tanggal_selesai)) {
            $jadwalCarbon = Carbon::parse($spk->tanggal_selesai);
        } else {
            return;
        }

        $labelSifat = match ($spk->sifat_kontrak) {
            KontrakSPK::TIPE_TERMIN_BULANAN => ' (Kontrak Termin Bulanan)',
            KontrakSPK::TIPE_KONTRAK_TAHUNAN => ' (Kontrak Tahunan - Berkala Bulanan)',
            default => '',
        };

        $overwriteTargets = $targetPermissions !== null && $targetPermissions !== [];
        $resolvedPermissions = $overwriteTargets
            ? array_values(array_unique($targetPermissions))
            : ManageReminderScheduleService::targetKeysToPermissions(ManageReminderScheduleService::DEFAULT_KONTRAK_TARGET_KEYS);

        $this->upsertSchedule(
            [
                'nomor_paket' => $paket->nomor_paket,
                'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
                'parent_reminder_id' => null,
            ],
            [
                'waktu_trigger' => $jadwalCarbon->copy()->startOfDay(),
                'interval_bulan' => $intervalBulan,
                'is_recurring' => $isRecurring,
                'is_active' => true,
                'target_permissions' => $resolvedPermissions,
                'judul_alert' => ($isRecurring ? 'Pengingat Berkala Bulanan Kontrak: ' : 'Jadwal Pengiriman Barang: ').$paket->nama_paket,
                'pesan_alert' => "Jadwal pengiriman / termin{$labelSifat} kontrak {$spk->nomor_spk} pada tanggal ".$jadwalCarbon->format('d M Y').'.',
            ],
            $overwriteTargets
        );

        $this->upsertSchedule(
            [
                'nomor_paket' => $paket->nomor_paket,
                'tipe_reminder' => Reminder::TIPE_H_MINUS_2_TERMIN,
                'parent_reminder_id' => null,
            ],
            [
                'waktu_trigger' => $jadwalCarbon->copy()->subDays(2)->startOfDay(),
                'interval_bulan' => null,
                'is_recurring' => false,
                'is_active' => true,
                'target_permissions' => $resolvedPermissions,
                'judul_alert' => 'H-2 Pengiriman Barang: '.$paket->nama_paket,
                'pesan_alert' => 'Pengadaan memasuki H-2 batas waktu pengiriman barang sesuai kontrak '.$spk->nomor_spk.' ('.$jadwalCarbon->format('d M Y').'). Mohon koordinasi dengan vendor.',
            ],
            $overwriteTargets
        );
    }

    /**
     * Menyinkronkan jadwal pengingat H-2 dan Hari-H jatuh tempo pembayaran tagihan, atau menonaktifkannya jika lunas/ditolak.
     *
     * @param  Pembayaran  $pembayaran  Tagihan pembayaran sasaran sinkronisasi jadwal.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$sync->syncPembayaranSchedules($pembayaran);`
     */
    public function syncPembayaranSchedules(Pembayaran $pembayaran): void
    {
        if (in_array($pembayaran->status_pembayaran, [Pembayaran::STATUS_LUNAS, Pembayaran::STATUS_DITOLAK], true)) {
            $this->deactivateForPembayaran($pembayaran->nomor_pembayaran);

            return;
        }

        if (empty($pembayaran->jatuh_tempo)) {
            return;
        }

        $jatuhTempo = Carbon::parse($pembayaran->jatuh_tempo);
        $namaPaket = $pembayaran->paket?->nama_paket ?? $pembayaran->nomor_paket;
        $nominal = number_format((float) ($pembayaran->nominal_pengajuan ?? 0), 0, ',', '.');
        // menyertakan PPBJ, Keuangan, dan PPK penanggung jawab secara eksplisit pada jadwal jatuh tempo pembayaran termin (FR 12.1 & 12.2).
        $targetPermissions = ['pembayaran.pencairan_sp2d', 'pembayaran.spp_terbitkan', 'pembayaran.pengajuan', 'pembayaran.memo_ppk'];

        $this->upsertSchedule(
            [
                'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
                'tipe_reminder' => Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2,
                'parent_reminder_id' => null,
            ],
            [
                'nomor_paket' => $pembayaran->nomor_paket,
                'waktu_trigger' => $jatuhTempo->copy()->subDays(2)->startOfDay(),
                'interval_bulan' => null,
                'is_recurring' => false,
                'is_active' => true,
                'target_permissions' => $targetPermissions,
                'judul_alert' => "H-2 Jatuh Tempo Tagihan: {$pembayaran->nomor_pembayaran}",
                'pesan_alert' => "Tagihan pembayaran termin {$pembayaran->tahap_termin} paket '{$namaPaket}' senilai Rp {$nominal} memasuki H-2 jatuh tempo ({$jatuhTempo->format('d M Y')}).",
            ]
        );

        $this->upsertSchedule(
            [
                'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
                'tipe_reminder' => Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN,
                'parent_reminder_id' => null,
            ],
            [
                'nomor_paket' => $pembayaran->nomor_paket,
                'waktu_trigger' => $jatuhTempo->copy()->startOfDay(),
                'interval_bulan' => null,
                'is_recurring' => false,
                'is_active' => true,
                'target_permissions' => $targetPermissions,
                'judul_alert' => "Jatuh Tempo Pembayaran Hari Ini: {$pembayaran->nomor_pembayaran}",
                'pesan_alert' => "Tagihan pembayaran '{$namaPaket}' nomor {$pembayaran->nomor_pembayaran} senilai Rp {$nominal} jatuh tempo pada {$jatuhTempo->format('d M Y')}. Segera proses penyelesaian SP2D.",
            ]
        );
    }

    /**
     * Menonaktifkan jadwal pengingat aktif milik paket tertentu ketika BAST diterima atau paket resmi ditutup.
     *
     * @param  string  $nomorPaket  Nomor paket target.
     * @param  bool  $onlyNonRecurringDelivery  True agar kontrak berkala tetap hidup setelah BAST pertama.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$sync->deactivateForPaket($paket->nomor_paket, true);`
     */
    public function deactivateForPaket(string $nomorPaket, bool $onlyNonRecurringDelivery = false): void
    {
        $query = Reminder::query()
            ->where('nomor_paket', $nomorPaket)
            ->whereNull('parent_reminder_id')
            ->where('is_active', true);

        // menjaga jadwal berkala (termin_bulanan / kontrak_tahunan) tetap hidup setelah BAST pertama agar siklus bulan berikutnya tetap teringat.
        if ($onlyNonRecurringDelivery) {
            $query->where('is_recurring', false)
                ->whereIn('tipe_reminder', [Reminder::TIPE_PENGIRIMAN, Reminder::TIPE_H_MINUS_2_TERMIN]);
        }

        $query->update(['is_active' => false]);
    }

    /**
     * Mematikan seluruh jadwal jatuh tempo aktif milik nomor pembayaran tertentu saat lunas atau ditolak.
     *
     * @param  string  $nomorPembayaran  Nomor pembayaran target.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$sync->deactivateForPembayaran($pembayaran->nomor_pembayaran);`
     */
    public function deactivateForPembayaran(string $nomorPembayaran): void
    {
        Reminder::query()
            ->where('nomor_pembayaran', $nomorPembayaran)
            ->whereNull('parent_reminder_id')
            ->where('is_active', true)
            ->update(['is_active' => false]);
    }

    /**
     * Membuat atau memperbarui jadwal pengingat induk tanpa menimpa tanggal trigger jadwal berkala yang sudah pernah berjalan.
     *
     * @param  array<string, mixed>  $attributes  Atribut pencocokan unik jadwal induk.
     * @param  array<string, mixed>  $values  Nilai waktu trigger, flag berkala, permission sasaran, dan pesan alert.
     * @return Reminder Master jadwal Reminder yang dibuat atau diperbarui.
     *
     * Contoh pemanggilan:
     * `$this->upsertSchedule(['nomor_paket' => $no, 'tipe_reminder' => 'pengiriman', 'parent_reminder_id' => null], $values);`
     */
    protected function upsertSchedule(array $attributes, array $values, bool $overwriteTargetPermissions = false): Reminder
    {
        $targetPermissions = $values['target_permissions'] ?? null;
        unset($values['target_permissions']);

        $existing = Reminder::query()->where($attributes)->first();

        if (! $existing) {
            $created = Reminder::create(array_merge($attributes, $values));
            if (is_array($targetPermissions)) {
                $created->syncTargetPermissions($targetPermissions);
            }

            return $created;
        }

        $existing->interval_bulan = $values['interval_bulan'] ?? $existing->interval_bulan;
        $existing->is_recurring = $values['is_recurring'] ?? $existing->is_recurring;

        // hanya mengizinkan pembaruan waktu_trigger apabila jadwal belum pernah terpicu agar siklus berkala yang sedang berjalan tidak mundur kembali ke tanggal awal kontrak.
        if ($existing->last_triggered_at === null) {
            $existing->waktu_trigger = $values['waktu_trigger'];
            $existing->judul_alert = $values['judul_alert'];
            $existing->pesan_alert = $values['pesan_alert'];
            if (array_key_exists('nomor_paket', $values)) {
                $existing->nomor_paket = $values['nomor_paket'];
            }
        }

        $existing->save();

        // mempertahankan target_permissions yang sudah dikustomisasi PPBJ kecuali pemanggil secara eksplisit mengirim konfigurasi baru.
        if (is_array($targetPermissions) && ($overwriteTargetPermissions || empty($existing->target_permissions))) {
            $existing->syncTargetPermissions($targetPermissions);
        }

        return $existing;
    }
}
