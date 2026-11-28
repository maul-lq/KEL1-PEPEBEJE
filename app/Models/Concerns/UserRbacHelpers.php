<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait scope query dan helper pemeriksaan peran/izin RBAC dinamis untuk model User.
 */

namespace App\Models\Concerns;

use Illuminate\Database\Eloquent\Builder;

/**
 * Trait Helper Otorisasi RBAC User (UserRbacHelpers)
 *
 * Menyediakan query scope (`withRole`, `eligibleForPpk`, `eligibleForPermissions`) dan pemeriksaan izin fitur
 * berbasis relasi tunggal `roleEntity` agar model `User` tetap ringkas dan berkohesi tinggi.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Query scope Eloquent dan method pengecekan izin RBAC pada model `User`.
 *
 * Contoh pemanggilan:
 * `$ppkList = User::eligibleForPpk()->get();`
 */
trait UserRbacHelpers
{
    /**
     * Memfilter pengguna berdasarkan satu atau lebih slug peran pada relasi `roleEntity`.
     *
     * @param  Builder  $query  Query builder Eloquent User.
     * @param  string|array<int, string>  $roles  Slug peran tunggal atau array slug peran sasaran.
     * @return Builder Query terfilter melalui `whereHas('roleEntity', ...)`.
     *
     * Contoh pemanggilan:
     * `$ppkList = User::withRole([User::ROLE_PPK])->where('status_aktif', true)->get();`
     */
    public function scopeWithRole(Builder $query, string|array $roles): Builder
    {
        $roleList = is_array($roles) ? $roles : [$roles];

        return $query->whereHas('roleEntity', fn (Builder $q) => $q->whereIn('nama_role', $roleList));
    }

    /**
     * Memeriksa apakah slug peran aktif pengguna cocok dengan salah satu peran yang diminta.
     *
     * @param  string|array<int, string>  $roles  Slug peran atau daftar slug peran pembanding.
     * @return bool True jika peran pengguna cocok secara ketat.
     *
     * Contoh pemanggilan:
     * `if ($user->hasRole(User::ROLE_ADMIN)) { ... }`
     */
    public function hasRole(string|array $roles): bool
    {
        $roleList = is_array($roles) ? $roles : [$roles];
        $roleSlug = $this->roleEntity?->nama_role;

        return $roleSlug !== null && in_array($roleSlug, $roleList, true);
    }

    /**
     * Mendelegasikan pengecekan satu izin fitur granular ke entitas Role milik pengguna.
     *
     * @param  string  $permissionSlug  Slug permission RBAC seperti `'paket.create'`.
     * @return bool True bila role pengguna memegang izin tersebut.
     *
     * Contoh pemanggilan:
     * `if ($user->hasPermission('dokumen.unduh_pdf')) { ... }`
     */
    public function hasPermission(string $permissionSlug): bool
    {
        return $this->roleEntity ? $this->roleEntity->hasPermission($permissionSlug) : false;
    }

    /**
     * Memeriksa apakah pengguna memiliki minimal satu dari daftar izin RBAC yang diberikan.
     *
     * @param  array<int, string>  $permissions  Array slug permission yang dianggap sah.
     * @return bool True segera setelah satu permission cocok (short-circuit).
     *
     * Contoh pemanggilan:
     * `if ($user->hasAnyPermission(['reviu.pp', 'reviu.ppk'])) { ... }`
     */
    public function hasAnyPermission(array $permissions): bool
    {
        foreach ($permissions as $perm) {
            if ($this->hasPermission($perm)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Memeriksa hak akses pemantauan aktivitas Pejabat Pengadaan secara murni berbasis izin fitur.
     *
     * @return bool True jika pengguna memiliki `pp.monitoring_aktivitas`.
     *
     * Contoh pemanggilan:
     * `if ($user->canMonitorPp()) { ... }`
     */
    public function canMonitorPp(): bool
    {
        return $this->hasPermission('pp.monitoring_aktivitas');
    }

    /**
     * Menyaring pengguna aktif dan disetujui berdasarkan kepemilikan izin fitur PPK maupun peran bawaan `ppk`.
     *
     * @param  Builder  $query  Query builder model User.
     * @return Builder Query terfilter kandidat PPK aktif.
     *
     * Contoh pemanggilan:
     * `$ppkList = User::eligibleForPpk()->get();`
     */
    public function scopeEligibleForPpk(Builder $query): Builder
    {
        return $query->where('status_aktif', true)
            ->where('status_registrasi', self::STATUS_REGISTRASI_DISETUJUI)
            ->whereHas('roleEntity', function (Builder $roleQuery): void {
                // menyertakan peran kustom yang diberi izin PPK agar pemilihan penanggung jawab tidak terpaku ke akun role bawaan.
                $roleQuery->where('nama_role', self::ROLE_PPK)
                    ->orWhereHas('permissions', fn (Builder $pq) => $pq->whereIn('nama_permission', [
                        'verifikasi.ppk_approve',
                        'reviu.ppk',
                        'pembayaran.memo_ppk',
                    ]));
            });
    }

    /**
     * Memeriksa apakah pengguna memenuhi syarat untuk ditugaskan sebagai penanggung jawab PPK.
     *
     * @return bool True jika pengguna memegang peran `ppk` atau salah satu izin PPK terkait.
     *
     * Contoh pemanggilan:
     * `if (! $target->isEligiblePpk()) { ... }`
     */
    public function isEligiblePpk(): bool
    {
        return $this->hasRole(self::ROLE_PPK)
            || $this->hasAnyPermission(['verifikasi.ppk_approve', 'reviu.ppk', 'pembayaran.memo_ppk']);
    }

    /**
     * Menyaring pengguna aktif yang memiliki salah satu izin sasaran atau peran bawaan cadangan.
     *
     * @param  Builder  $query  Query builder model User.
     * @param  array<int, string>  $permissions  Daftar slug izin RBAC target.
     * @param  string|null  $fallbackRole  Slug peran bawaan opsional bila diperlukan kompatibilitas.
     * @return Builder Query terfilter pengguna aktif dan disetujui.
     *
     * Contoh pemanggilan:
     * `$ppUsers = User::eligibleForPermissions(['reviu.pp'], User::ROLE_PP)->get();`
     */
    public function scopeEligibleForPermissions(Builder $query, array $permissions, ?string $fallbackRole = null): Builder
    {
        return $query->where('status_aktif', true)
            ->where('status_registrasi', self::STATUS_REGISTRASI_DISETUJUI)
            ->whereHas('roleEntity', function (Builder $roleQuery) use ($permissions, $fallbackRole): void {
                $roleQuery->whereHas('permissions', fn (Builder $pq) => $pq->whereIn('nama_permission', $permissions));
                if ($fallbackRole !== null) {
                    $roleQuery->orWhere('nama_role', $fallbackRole);
                }
            });
    }
}
