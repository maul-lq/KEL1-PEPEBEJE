<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyelesaikan daftar modul laporan yang aktif bagi pengguna berdasarkan izin RBAC
 *             serta aturan isolasi data pembayaran PPK dan penyaringan status permohonan.
 */

namespace App\Services\Laporan;

use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menentukan cakupan modul laporan dan isolasi RBAC pengguna.
 *
 * Tujuan: memisahkan evaluasi izin RBAC kumulatif dan pembatasan scope data dari logika
 * agregasi tiap modul laporan sehingga aturan akses lebih mudah diaudit.
 *
 * Contoh pemanggilan:
 * `$resolver = new ResolveActiveReportModules(); $keys = $resolver->resolve($user);`
 */
final class ResolveActiveReportModules
{
    /**
     * Menentukan daftar key modul laporan yang aktif sesuai izin RBAC pengguna saat ini.
     *
     * Tujuan: menyusun daftar modul secara kumulatif berdasarkan permission aktif agar
     * pengguna dengan peran gabungan otomatis mendapatkan seluruh modul relevan.
     *
     * @param  User  $user  Entitas pengguna yang sedang mengakses laporan.
     * @return array<int, string> Daftar key modul terurut sesuai urutan kanonik.
     *
     * Contoh pemanggilan:
     * `$keys = $resolver->resolve($user);`
     */
    public function resolve(User $user): array
    {
        $user->loadMissing(['unit', 'roleEntity.permissions']); // memuat relasi peran dan izin lebih awal agar pengecekan RBAC tidak memicu query N+1.

        $active = [];

        if ($user->hasAnyPermission(['admin.approval_registrasi', 'admin.user_manage', 'admin.role_manage'])) {
            $active[] = 'administrasi_rbac';
        }

        if ($user->hasPermission('laporan.rekapitulasi')) {
            $active[] = 'rekapitulasi_dipa';
        }

        // mengecualikan pemegang view_all agar modul unit sendiri tidak tumpang tindih dengan verifikasi usulan global.
        if ($user->hasAnyPermission(['permohonan.create', 'permohonan.view_own', 'permohonan.revisi']) && ! $user->hasPermission('permohonan.view_all')) {
            $active[] = 'permohonan_sendiri';
        }

        if ($user->hasAnyPermission(['verifikasi.bidang_2_view', 'verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide', 'permohonan.view_all'])) {
            $active[] = 'verifikasi_usulan';
        }

        if ($user->hasAnyPermission(['anggaran.mak_view', 'anggaran.mak_manage', 'anggaran.mak_alokasi', 'anggaran.mak_lock', 'permohonan.split_mak'])) {
            $active[] = 'anggaran_mak';
        }

        if ($user->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.reassign_ppk', 'spk.create', 'pp.monitoring_aktivitas'])) {
            $active[] = 'pengadaan_ppbj';
        }

        if ($user->hasPermission('reviu.pp')) {
            $active[] = 'penugasan_pp';
        }

        if ($user->hasPermission('reviu.ppk')) {
            $active[] = 'komitmen_ppk';
        }

        if ($user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign'])) {
            $active[] = 'penerimaan_bmn';
        }

        if ($user->hasAnyPermission(['pembayaran.pengajuan', 'pembayaran.memo_ppk', 'pembayaran.memo_wadir2', 'pembayaran.spp_terbitkan', 'pembayaran.pencairan_sp2d'])) {
            $active[] = 'pembayaran_sp2d';
        }

        return $active;
    }

    /**
     * Memeriksa apakah user hanya berhak melihat data pembayarannya sendiri (isolasi PPK murni).
     *
     * Tujuan: membatasi cakupan data pembayaran agar PPK yang tidak memiliki izin pencairan
     * global hanya dapat meninjau paket yang memang ditugaskan kepadanya.
     *
     * @param  User  $user  Entitas pengguna terautentikasi.
     * @return bool Bernilai true bila user harus diisolasi pada paket PPK miliknya sendiri.
     *
     * Contoh pemanggilan:
     * `$isolated = $resolver->isStrictPpkPembayaranScope($user);`
     */
    public function isStrictPpkPembayaranScope(User $user): bool
    {
        return $user->hasPermission('pembayaran.memo_ppk')
            && ! $user->hasAnyPermission([
                'pembayaran.pencairan_sp2d',
                'pembayaran.memo_wadir2',
                'pembayaran.pengajuan',
                'pembayaran.spp_terbitkan',
                'paket.view_all',
            ]);
    }

    /**
     * Menerapkan filter status permohonan pada kueri laporan usulan.
     *
     * Tujuan: menyatukan nilai status revisi (`revisi` dan `perlu_revisi`) agar pilihan
     * filter UI tetap ringkas namun mencakup variasi status historis di database.
     *
     * @param  Builder  $query  Instance Eloquent Builder target.
     * @param  string  $status  Nilai status permohonan dari filter pengguna.
     * @return void
     *
     * Contoh pemanggilan:
     * `ResolveActiveReportModules::applyPermohonanStatusFilter($query, $status);`
     */
    public static function applyPermohonanStatusFilter(Builder $query, string $status): void
    {
        // gabungkan dua konstanta status revisi lama dan baru agar berkas pasca-migrasi tetap terjaring filter.
        if ($status === 'revisi') {
            $query->whereIn('status_permohonan', ['revisi', 'perlu_revisi']);

            return;
        }
        $query->where('status_permohonan', $status);
    }
}
