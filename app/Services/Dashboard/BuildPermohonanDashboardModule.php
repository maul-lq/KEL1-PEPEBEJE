<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun statistik usulan pribadi, daftar tindakan revisi, dan aktivitas terkini untuk modul dashboard Pengusul.
 */

namespace App\Services\Dashboard;

use App\Models\NotifikasiUser;
use App\Models\PermohonanPengadaan;
use App\Models\User;

/**
 * Penyusun Modul Dashboard Pemohon / Unit Pengusul
 *
 * Menghitung KPI pengajuan milik sendiri, menyaring daftar berkas yang perlu direvisi apabila izin
 * `permohonan.revisi` dimiliki, serta melampirkan riwayat aktivitas pengusul.
 *
 * Parameter konstruktor: `BuildUserRecentActivities $recentActivities` — penyusun linimasa aktivitas pengusul.
 * Nilai kembali         : Menambahkan modul `'permohonan_user'` ke payload dashboard.
 *
 * Contoh pemanggilan:
 * `$data = app(BuildPermohonanDashboardModule::class)->append($user, $data);`
 */
class BuildPermohonanDashboardModule
{
    /**
     * Mengikat penyusun riwayat aktivitas pengusul ke dalam builder modul pengusul.
     *
     * @param  BuildUserRecentActivities  $recentActivities  Layanan penyusun riwayat aktivitas pengguna.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$builder = app(BuildPermohonanDashboardModule::class);`
     */
    public function __construct(
        public BuildUserRecentActivities $recentActivities
    ) {}

    /**
     * Menambahkan statistik permohonan pribadi, antrean perlu revisi, dan riwayat aktivitas ke payload dashboard.
     *
     * @param  User  $user  Pengguna aktif yang diperiksa kepemilikan izin usulannya.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard setelah diperkaya modul pengusul.
     *
     * Contoh pemanggilan:
     * `$data = $builder->append($user, $data);`
     */
    public function append(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['permohonan.create', 'permohonan.view_own'])) {
            return $data;
        }

        $data['active_modules'][] = 'permohonan_user';
        $ownBase = PermohonanPengadaan::where('id_user', $user->id_user)
            ->where('status_permohonan', '!=', 'digantikan_oleh_revisi');

        // mengeluarkan status ditolak permanen dari daftar tindakan karena hanya berkas perlu_revisi yang dapat direvisi oleh pemegang izin permohonan.revisi.
        $canRevisiOwn = $user->hasPermission('permohonan.revisi');
        $revisiStatuses = ['revisi', 'perlu_revisi'];
        $prosesStatuses = [
            'diajukan',
            PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
            PermohonanPengadaan::STATUS_REVIU_PARALEL,
            PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
            'pending_anggaran',
            'diproses_ppbj',
        ];

        $revisiCount = (clone $ownBase)->whereIn('status_permohonan', $revisiStatuses)->count();

        $data['stats'] = array_merge($data['stats'], [
            'total_usulan' => (clone $ownBase)->count(),
            'usulan_proses' => (clone $ownBase)->whereIn('status_permohonan', $prosesStatuses)->count(),
            'usulan_disetujui' => (clone $ownBase)->where('status_permohonan', 'disetujui')->count(),
            'usulan_revisi' => $revisiCount,
            'usulan_selesai' => (clone $ownBase)->where('status_permohonan', 'selesai')->count(),
            'pengajuan_aktif' => (clone $ownBase)->whereNotIn('status_permohonan', ['selesai', 'ditolak'])->count(),
            'menunggu_tindakan' => $canRevisiOwn ? $revisiCount : 0,
            'notifikasi_belum_dibaca' => NotifikasiUser::where('id_user', $user->id_user)
                ->where('is_read', false)
                ->where('is_dismissed', false)
                ->count(),
        ]);

        $perluTindakanItems = $canRevisiOwn
            ? (clone $ownBase)
                ->whereIn('status_permohonan', $revisiStatuses)
                ->latest('updated_at')
                ->take(5)
                ->get()
            : collect();

        $data['revisi_alerts'] = $perluTindakanItems;
        $data['perlu_tindakan'] = $perluTindakanItems;
        $data['aktivitas_terbaru'] = $this->recentActivities->handle($user);

        return $data;
    }
}
