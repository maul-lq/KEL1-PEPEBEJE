<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait query scope isolasi berkas PaketPengadaan berbasis kombinasi izin RBAC pengguna.
 */

namespace App\Models\Concerns;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Trait Query Scope Isolasi RBAC Paket (PaketRbacScope)
 *
 * Menjaga pembatasan akses baris `paket_pengadaan` agar PPK hanya melihat paket tugasnya, PP melihat jalur
 * Rp50jt-200jt/penugasannya, PPBJ melihat paket miliknya atau global, dan pengusul melihat paket dari suratnya.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Query scope Eloquent `scopeForUser` untuk model `PaketPengadaan`.
 *
 * Contoh pemanggilan:
 * `PaketPengadaan::forUser(auth()->user())->paginate(15);`
 */
trait PaketRbacScope
{
    /**
     * Menyaring daftar paket berdasarkan izin RBAC dan aturan isolasi penugasan agar tidak terjadi kebocoran berkas lintas akun maupun peran tanpa izin.
     *
     * @param  Builder  $query  Query builder Eloquent PaketPengadaan.
     * @param  User  $user  Pengguna aktif yang diperiksa izin `paket.*`, `reviu.*`, `spk.create`, `pp.monitoring_aktivitas`, dan `permohonan.view_own`.
     * @return Builder Query terfilter sesuai hak akses pengguna.
     *
     * Contoh pemanggilan:
     * `PaketPengadaan::forUser(auth()->user())->paginate(15);`
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->hasAnyPermission(['paket.view_all', 'paket.reassign_ppk'])) {
            return $query;
        }

        $canPpkScope = $user->hasPermission('reviu.ppk') || ($user->hasPermission('paket.view_assigned') && ! $user->hasPermission('reviu.pp'));
        $canPpScope = $user->hasAnyPermission(['reviu.pp', 'pp.monitoring_aktivitas']);
        $canPpbjScope = $user->hasAnyPermission(['paket.create', 'spk.create', 'permohonan.split_jenis']);
        $canOwnScope = $user->hasPermission('permohonan.view_own') && ! $user->hasPermission('permohonan.view_all');

        if (! $canPpkScope && ! $canPpScope && ! $canPpbjScope && ! $canOwnScope) {
            // mencegah role tanpa izin modul paket (seperti keuangan atau perlengkapan) melihat seluruh baris paket secara bawaan.
            return $query->whereRaw('1 = 0');
        }

        return $query->where(function (Builder $q) use ($user, $canPpkScope, $canPpScope, $canPpbjScope, $canOwnScope): void {
            if ($canPpkScope) {
                $q->orWhere('id_user_ppk', $user->id_user);
            }

            if ($canPpScope) {
                $q->orWhere('jalur_routing', self::ROUTING_PP)
                    ->orWhere('id_user_pp', $user->id_user);
            }

            if ($canPpbjScope) {
                $q->orWhere('id_user_ppbj', $user->id_user);
            }

            if ($canOwnScope) {
                $q->orWhereHas('permohonan', function ($pq) use ($user): void {
                    $pq->where('id_user', $user->id_user);
                });
            }
        });
    }
}
