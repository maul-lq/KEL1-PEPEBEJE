<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Dashboard pada app/Services/Dashboard.
 */

namespace App\Services\Dashboard;

return [
    'compact_rupiah' => FormatCompactRupiah::class,
    'recent_activities' => BuildUserRecentActivities::class,
    'admin_module' => BuildAdminDashboardModule::class,
    'permohonan_module' => BuildPermohonanDashboardModule::class,
    'verifikasi_module' => BuildVerifikasiDashboardModule::class,
    'pengadaan_module' => BuildPengadaanDashboardModule::class,
    'perlengkapan_keuangan_module' => BuildPerlengkapanKeuanganDashboardModule::class,
    'modular_data' => BuildDashboardModularData::class,
];
