<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk modul Laporan pada app/Services/Laporan yang
 *             mendaftarkan peta kelas layanan dan builder 10 sub-modul laporan.
 */

namespace App\Services\Laporan;

use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\Modules\BuildAdministrasiRbacReport;
use App\Services\Laporan\Modules\BuildAnggaranMakReport;
use App\Services\Laporan\Modules\BuildKomitmenPpkReport;
use App\Services\Laporan\Modules\BuildPembayaranSp2dReport;
use App\Services\Laporan\Modules\BuildPenerimaanBmnReport;
use App\Services\Laporan\Modules\BuildPengadaanPpbjReport;
use App\Services\Laporan\Modules\BuildPenugasanPpReport;
use App\Services\Laporan\Modules\BuildPermohonanSendiriReport;
use App\Services\Laporan\Modules\BuildRekapitulasiDipaReport;
use App\Services\Laporan\Modules\BuildVerifikasiUsulanReport;

return [
    'constants' => LaporanModuleConstants::class,
    'resolver' => ResolveActiveReportModules::class,
    'formatter' => LaporanRowFormatter::class,
    'riwayat' => BuildAuditRiwayatList::class,
    'summary' => BuildSemuaModulSummary::class,
    'csv_export' => BuildLaporanCsvExport::class,
    'modules' => [
        'rekapitulasi_dipa' => BuildRekapitulasiDipaReport::class,
        'permohonan_sendiri' => BuildPermohonanSendiriReport::class,
        'verifikasi_usulan' => BuildVerifikasiUsulanReport::class,
        'anggaran_mak' => BuildAnggaranMakReport::class,
        'pengadaan_ppbj' => BuildPengadaanPpbjReport::class,
        'penugasan_pp' => BuildPenugasanPpReport::class,
        'komitmen_ppk' => BuildKomitmenPpkReport::class,
        'penerimaan_bmn' => BuildPenerimaanBmnReport::class,
        'pembayaran_sp2d' => BuildPembayaranSp2dReport::class,
        'administrasi_rbac' => BuildAdministrasiRbacReport::class,
    ],
];
