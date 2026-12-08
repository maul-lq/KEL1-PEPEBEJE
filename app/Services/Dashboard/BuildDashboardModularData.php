<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengorkestrasi komposisi data dashboard ringkas dan seluruh modul RBAC kumulatif untuk HomeController::index.
 */

namespace App\Services\Dashboard;

use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;

/**
 * Orkestrator Data Dashboard Multi-Modul RBAC
 *
 * Menggabungkan statistik umum berlingkup RBAC pengguna dengan 11 blok modul dashboard yang dirakit
 * oleh builder masing-masing domain agar HomeController tetap ramping.
 *
 * Parameter konstruktor: 5 builder modul dashboard terpisah berdasarkan domain tanggung jawab.
 * Nilai kembali         : Array lengkap variabel view `dashboard.index`.
 *
 * Contoh pemanggilan:
 * `$viewData = app(BuildDashboardModularData::class)->prepareViewData($user);`
 */
class BuildDashboardModularData
{
    /**
     * Mengikat seluruh penyusun modul dashboard yang dikomposisikan oleh orkestrator ini.
     *
     * @param  BuildAdminDashboardModule  $adminModule  Penyusun modul admin.
     * @param  BuildPermohonanDashboardModule  $permohonanModule  Penyusun modul usulan pribadi.
     * @param  BuildVerifikasiDashboardModule  $verifikasiModule  Penyusun modul Bidang II, Perencanaan, dan Wadir II.
     * @param  BuildPengadaanDashboardModule  $pengadaanModule  Penyusun modul PPK, PPBJ, Monitoring PP, dan PP.
     * @param  BuildPerlengkapanKeuanganDashboardModule  $perlengkapanKeuanganModule  Penyusun modul Perlengkapan dan Keuangan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$orchestrator = app(BuildDashboardModularData::class);`
     */
    public function __construct(
        public BuildAdminDashboardModule $adminModule,
        public BuildPermohonanDashboardModule $permohonanModule,
        public BuildVerifikasiDashboardModule $verifikasiModule,
        public BuildPengadaanDashboardModule $pengadaanModule,
        public BuildPerlengkapanKeuanganDashboardModule $perlengkapanKeuanganModule
    ) {}

    /**
     * Menyiapkan statistik umum berlingkup RBAC dan komposisi modul aktif untuk `dashboard.index`.
     *
     * @param  User|null  $user  Pengguna yang sedang login, atau null bila belum termuat.
     * @return array<string, mixed> Peta variabel lengkap (`user`, `stats`, `roleData`).
     *
     * Contoh pemanggilan:
     * `$viewData = $orchestrator->prepareViewData(Auth::user());`
     */
    public function prepareViewData(?User $user): array
    {
        if ($user) {
            $user->load(['unit', 'roleEntity.permissions']);
        }

        // menyelaraskan cakupan hitung statistik dasar dashboard sesuai RBAC (view_all melihat semua, view_own hanya milik sendiri).
        $permohonanScope = PermohonanPengadaan::where('status_permohonan', '!=', 'digantikan_oleh_revisi');
        if ($user) {
            $permohonanScope->forUser($user);
        }

        $paketScope = PaketPengadaan::query();
        if ($user) {
            $paketScope->forUser($user);
        }

        $stats = [
            'total_permohonan' => (clone $permohonanScope)->count(),
            'total_paket' => (clone $paketScope)->count(),
        ];

        // menyusun modul spesifik per hak akses RBAC secara kumulatif.
        $roleData = $user ? $this->buildModularData($user) : ['active_modules' => [], 'stats' => []];

        if (! empty($roleData['stats'])) {
            $stats = array_merge($stats, $roleData['stats']);
        }

        return compact('user', 'stats', 'roleData');
    }

    /**
     * Menyusun daftar modul dashboard aktif secara kumulatif berdasarkan seluruh izin RBAC pengguna (tanpa switch-case peran).
     *
     * @param  User  $user  Pengguna aktif yang dicek seluruh izin RBAC-nya.
     * @return array<string, mixed> Array berisi `active_modules`, `stats`, dan daftar antrean per modul aktif.
     *
     * Contoh pemanggilan:
     * `$roleData = $orchestrator->buildModularData($user);`
     */
    public function buildModularData(User $user): array
    {
        $data = [
            'active_modules' => [],
            'stats' => [],
        ];

        $data = $this->adminModule->append($user, $data);
        $data = $this->permohonanModule->append($user, $data);
        $data = $this->verifikasiModule->append($user, $data);
        $data = $this->pengadaanModule->append($user, $data);

        return $this->perlengkapanKeuanganModule->append($user, $data);
    }
}
