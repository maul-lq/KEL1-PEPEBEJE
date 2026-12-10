<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola konfigurasi penerima RBAC, tanggal pemicu, dan status aktif jadwal pengingat oleh pemegang izin `spk.create`.
 */

namespace App\Services\Notifikasi;

use App\Models\AuditLog;
use App\Models\Reminder;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;

/**
 * Layanan Pengelolaan Konfigurasi Jadwal Pengingat (ManageReminderScheduleService)
 *
 * Memusatkan pemetaan pilihan penerima pengingat (`ppbj`, `keuangan`, `ppk`, `perlengkapan`) ke slug izin RBAC
 * dan memproses pembaruan jadwal pengingat induk dari halaman `/notifikasi?tab=jadwal`.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance layanan pengelola konfigurasi jadwal pengingat.
 *
 * Contoh pemanggilan:
 * `$updated = app(ManageReminderScheduleService::class)->updateSchedule($request, $reminder, Auth::user());`
 */
class ManageReminderScheduleService
{
    /**
     * Definisi pilihan penerima pengingat beserta label tampilan dan kelompok izin RBAC padanannya.
     *
     * @var array<string, array{label: string, short: string, permissions: array<int, string>}>
     */
    public const TARGET_OPTIONS = [
        'ppbj' => [
            'label' => 'Unit Pengadaan (PPBJ)',
            'short' => 'PPBJ',
            'permissions' => ['spk.create', 'pembayaran.pengajuan', 'pembayaran.spp_terbitkan', 'paket.create'],
        ],
        'keuangan' => [
            'label' => 'Bagian Keuangan',
            'short' => 'Keuangan',
            'permissions' => ['pembayaran.pencairan_sp2d'],
        ],
        'ppk' => [
            'label' => 'PPK Penanggung Jawab',
            'short' => 'PPK',
            'permissions' => ['reviu.ppk', 'pembayaran.memo_ppk'],
        ],
        'perlengkapan' => [
            'label' => 'Unit Perlengkapan',
            'short' => 'Perlengkapan',
            'permissions' => ['penerimaan.bast_create'],
        ],
    ];

    /**
     * Daftar kunci penerima bawaan saat kontrak diterbitkan tanpa pilihan kustom.
     *
     * @var array<int, string>
     */
    public const DEFAULT_KONTRAK_TARGET_KEYS = ['ppbj', 'keuangan', 'ppk', 'perlengkapan'];

    /**
     * Menerjemahkan daftar kunci penerima (`ppbj`, `keuangan`, `ppk`, `perlengkapan`) menjadi daftar slug izin RBAC.
     *
     * @param  array<int, string>  $targetKeys  Daftar kunci penerima yang dipilih PPBJ.
     * @param  string|null  $tipeReminder  Tipe jadwal pengingat agar izin pembayaran vs pengiriman tetap presisi.
     * @return array<int, string> Daftar unik slug permission RBAC sasaran.
     *
     * Contoh pemanggilan:
     * `$perms = ManageReminderScheduleService::targetKeysToPermissions(['ppbj', 'keuangan']);`
     */
    public static function targetKeysToPermissions(array $targetKeys, ?string $tipeReminder = null): array
    {
        $isPembayaran = in_array($tipeReminder, [
            Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2,
            Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN,
        ], true);

        $permissions = [];
        foreach ($targetKeys as $key) {
            $mapped = match ($key) {
                'ppbj' => $isPembayaran ? ['pembayaran.spp_terbitkan', 'pembayaran.pengajuan'] : ['spk.create'],
                'keuangan' => ['pembayaran.pencairan_sp2d'],
                'ppk' => $isPembayaran ? ['pembayaran.memo_ppk'] : ['reviu.ppk'],
                'perlengkapan' => ['penerimaan.bast_create'],
                default => [],
            };

            foreach ($mapped as $perm) {
                $permissions[] = $perm;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * Memetakan daftar slug izin RBAC pada record `Reminder` kembali ke daftar kunci penerima UI (`ppbj`, `keuangan`, `ppk`, `perlengkapan`).
     *
     * @param  array<int, string>|null  $permissions  Daftar izin RBAC tersimpan pada jadwal.
     * @param  string|null  $tipeReminder  Tipe jadwal pengingat sebagai fallback bila kolom `target_permissions` kosong.
     * @return array<int, string> Daftar kunci penerima aktif dalam urutan kanonik.
     *
     * Contoh pemanggilan:
     * `$keys = ManageReminderScheduleService::permissionsToTargetKeys($reminder->target_permissions, $reminder->tipe_reminder);`
     */
    public static function permissionsToTargetKeys(?array $permissions, ?string $tipeReminder = null): array
    {
        if (! is_array($permissions) || $permissions === []) {
            return in_array($tipeReminder, [
                Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2,
                Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN,
            ], true)
                ? ['ppbj', 'keuangan', 'ppk']
                : self::DEFAULT_KONTRAK_TARGET_KEYS;
        }

        $matchedKeys = [];
        foreach (self::TARGET_OPTIONS as $key => $meta) {
            if (array_intersect($permissions, $meta['permissions']) !== []) {
                $matchedKeys[] = $key;
            }
        }

        return $matchedKeys;
    }

    /**
     * Mengubah daftar izin RBAC jadwal pengingat menjadi daftar label singkat untuk ditampilkan pada baris jadwal.
     *
     * @param  array<int, string>|null  $permissions  Daftar izin RBAC tersimpan pada jadwal.
     * @param  string|null  $tipeReminder  Tipe jadwal pengingat sebagai fallback bila kosong.
     * @return array<int, string> Daftar label singkat penerima (mis. `['PPBJ', 'Keuangan', 'PPK']`).
     *
     * Contoh pemanggilan:
     * `$labels = ManageReminderScheduleService::permissionsToTargetLabels($reminder->target_permissions);`
     */
    public static function permissionsToTargetLabels(?array $permissions, ?string $tipeReminder = null): array
    {
        $keys = self::permissionsToTargetKeys($permissions, $tipeReminder);

        return array_values(array_map(
            static fn (string $key): string => self::TARGET_OPTIONS[$key]['short'],
            $keys
        ));
    }

    /**
     * Memvalidasi dan menyimpan pembaruan tanggal pemicu, daftar penerima RBAC, serta status aktif jadwal pengingat induk.
     *
     * @param  Request  $request  Payload pembaruan jadwal dari form inline `/notifikasi?tab=jadwal`.
     * @param  Reminder  $reminder  Jadwal pengingat induk yang hendak diperbarui.
     * @param  User  $user  Pengguna PPBJ pemegang izin `spk.create`.
     * @return Reminder Model jadwal pengingat yang telah diperbarui.
     *
     * Contoh pemanggilan:
     * `$jadwal = $service->updateSchedule($request, $reminder, Auth::user());`
     */
    public function updateSchedule(Request $request, Reminder $reminder, User $user): Reminder
    {
        // membatasi suntingan hanya pada jadwal induk terjadwal agar rekaman riwayat notifikasi (occurrence) tidak pernah dimodifikasi.
        if (
            $reminder->parent_reminder_id !== null
            || ! in_array($reminder->tipe_reminder, Reminder::SCHEDULED_TYPES, true)
        ) {
            abort(404, 'Jadwal pengingat tidak ditemukan.');
        }

        $validated = $request->validate([
            'waktu_trigger' => ['required', 'date'],
            'is_active' => ['required', 'boolean'],
            'reminder_targets' => ['required', 'array', 'min:1'],
            'reminder_targets.*' => ['string', 'in:ppbj,keuangan,ppk,perlengkapan'],
        ], [
            'waktu_trigger.required' => 'Tanggal pemicu pengingat wajib diisi.',
            'reminder_targets.required' => 'Pilih minimal satu penerima pengingat.',
            'reminder_targets.min' => 'Pilih minimal satu penerima pengingat.',
        ]);

        $oldSummary = sprintf(
            'tanggal=%s; aktif=%s; penerima=%s',
            $reminder->waktu_trigger?->format('Y-m-d') ?? '-',
            $reminder->is_active ? 'ya' : 'tidak',
            implode(',', self::permissionsToTargetLabels($reminder->target_permissions, $reminder->tipe_reminder))
        );

        $newTrigger = Carbon::parse($validated['waktu_trigger'])->startOfDay();
        $newPermissions = self::targetKeysToPermissions($validated['reminder_targets'], $reminder->tipe_reminder);
        $newActive = (bool) $validated['is_active'];

        $reminder->waktu_trigger = $newTrigger;
        $reminder->is_active = $newActive;
        $reminder->save();
        $reminder->syncTargetPermissions($newPermissions);

        $newSummary = sprintf(
            'tanggal=%s; aktif=%s; penerima=%s',
            $newTrigger->format('Y-m-d'),
            $newActive ? 'ya' : 'tidak',
            implode(',', self::permissionsToTargetLabels($newPermissions, $reminder->tipe_reminder))
        );

        AuditLog::catat(
            $user->id_user,
            'UBAH_KONFIGURASI_REMINDER',
            'reminder',
            (string) $reminder->id_reminder,
            $oldSummary,
            $newSummary,
            "Memperbarui konfigurasi jadwal pengingat '{$reminder->judul_alert}' ({$newSummary})."
        );

        return $reminder;
    }
}
