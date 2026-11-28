<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan ini menyelesaikan daftar akun penerima notifikasi aktif berbasis pemetaan peran logis ke slug izin RBAC pada tabel peran dan hak akses.
 */

namespace App\Services\Notifikasi;

use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Layanan Resolusi Penerima Notifikasi RBAC (ResolveNotificationRecipientsService)
 *
 * memisahkan logika pencarian penerima notifikasi berbasis permission dari mekanisme penyimpanan
 * agar penambahan atau pemecahan peran di UI Manajemen Role tetap otomatis menerima notifikasi.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance layanan resolusi penerima notifikasi.
 *
 * Contoh pemanggilan:
 * `$users = ResolveNotificationRecipientsService::byLogicalRoles(['perlengkapan', 'keuangan']);`
 */
class ResolveNotificationRecipientsService
{
    /**
     * Pemetaan peran logis ke slug permission RBAC agar penerima notifikasi tetap ditemukan meskipun peran dikustomisasi oleh Admin.
     *
     * @var array<string, array<int, string>>
     */
    public const ROLE_PERMISSION_MAP = [
        'admin' => ['admin.approval_registrasi'],
        'user' => ['permohonan.create'],
        'staff_bidang_2' => ['verifikasi.bidang_2_view'],
        'wadir_2' => ['verifikasi.wadir_2_decide', 'pembayaran.memo_wadir2'],
        'perencanaan' => ['anggaran.mak_alokasi', 'anggaran.mak_lock', 'anggaran.mak_manage'],
        'ppbj' => ['paket.create', 'spk.create', 'pembayaran.pengajuan', 'pembayaran.spp_terbitkan'],
        'pp' => ['reviu.pp'],
        'ppk' => ['verifikasi.ppk_approve', 'reviu.ppk', 'pembayaran.memo_ppk'],
        'perlengkapan' => ['penerimaan.bast_create', 'penerimaan.bast_sign'],
        'keuangan' => ['pembayaran.pencairan_sp2d'],
    ];

    /**
     * mengumpulkan seluruh slug permission RBAC dari satu atau lebih peran logis target.
     *
     * @param  string|array<int, string>  $roles  menerima satu atau daftar peran logis.
     * @return array<int, string> mengembalikan daftar unik slug permission sasaran.
     *
     * Contoh pemanggilan:
     * `$perms = ResolveNotificationRecipientsService::permissionsForRoles(['ppbj', 'keuangan']);`
     */
    public static function permissionsForRoles(string|array $roles): array
    {
        $permissions = [];
        foreach ((array) $roles as $roleKey) {
            foreach (self::ROLE_PERMISSION_MAP[$roleKey] ?? [] as $perm) {
                $permissions[] = $perm;
            }
        }

        return array_values(array_unique($permissions));
    }

    /**
     * mencari seluruh akun pengguna aktif yang mengemban peran logis tertentu atau memiliki permission RBAC padanannya.
     *
     * @param  string|array<int, string>  $roles  menerima satu slug peran atau array slug peran sasaran notifikasi.
     * @return Collection<int, User> mengembalikan koleksi model User aktif (kosong jika input peran kosong).
     *
     * Contoh pemanggilan:
     * `$users = ResolveNotificationRecipientsService::byLogicalRoles(['perlengkapan', 'keuangan']);`
     */
    public static function byLogicalRoles(string|array $roles): Collection
    {
        $rolesList = array_values(array_unique((array) $roles));
        if ($rolesList === []) {
            return collect();
        }

        $permissions = self::permissionsForRoles($rolesList);

        return User::query()
            ->where('status_aktif', true)
            ->whereHas('roleEntity', function ($roleQuery) use ($permissions, $rolesList): void {
                // mengutamakan pencocokan permission RBAC aktif dan hanya memakai fallback nama_role bila peran belum dipasangi permission pada tes terisolasi.
                if ($permissions !== []) {
                    $roleQuery->whereHas('permissions', function ($pq) use ($permissions): void {
                        $pq->whereIn('nama_permission', $permissions);
                    })->orWhere(function ($fallbackQuery) use ($rolesList): void {
                        $fallbackQuery->whereIn('nama_role', $rolesList)
                            ->doesntHave('permissions');
                    });
                } else {
                    $roleQuery->whereIn('nama_role', $rolesList);
                }
            })
            ->get();
    }

    /**
     * mencari seluruh akun aktif yang perannya memiliki minimal satu izin RBAC dari daftar sasaran murni.
     *
     * @param  array<int, string>  $permissions  daftar slug permission RBAC sasaran.
     * @return Collection<int, User> koleksi user aktif pemegang izin tersebut.
     *
     * Contoh pemanggilan:
     * `$users = ResolveNotificationRecipientsService::byPermissions(['anggaran.mak_alokasi']);`
     */
    public static function byPermissions(array $permissions): Collection
    {
        $permList = array_values(array_unique(array_filter($permissions)));
        if ($permList === []) {
            return collect();
        }

        // menyaring penerima hanya dari akun aktif yang perannya memiliki centang izin RBAC sasaran pada modul Manajemen Role.
        return User::query()
            ->where('status_aktif', true)
            ->whereHas('roleEntity.permissions', function ($pq) use ($permList): void {
                $pq->whereIn('nama_permission', $permList);
            })
            ->get();
    }
}
