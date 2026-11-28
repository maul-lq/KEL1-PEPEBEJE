<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 3 Verifikasi & Telaah Usulan lintas unit kerja.
 */

namespace App\Services\Laporan\Modules;

use App\Models\PermohonanPengadaan;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\LaporanRowFormatter;
use App\Services\Laporan\ResolveActiveReportModules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI verifikasi dan tabel rekap usulan masuk (`verifikasi_usulan`).
 *
 * Tujuan: merangkum antrean telaah administrasi, reviu paralel, dan status kelulusan usulan
 * lintas jurusan bagi pejabat penelaah maupun pimpinan.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildVerifikasiUsulanReport())->build($filters);`
 */
final class BuildVerifikasiUsulanReport
{
    /**
     * Modul 3: Verifikasi & Telaah Usulan (`verifikasi.bidang_2_view`, `verifikasi.wadir_2_*`, `permohonan.view_all`).
     *
     * Tujuan: merangkum antrean telaah administrasi, reviu paralel, dan status kelulusan usulan
     * dari seluruh jurusan/unit kerja bagi verifikator dan pimpinan.
     *
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, status berkas, dan pencarian.
     * @return array<string, mixed> Payload KPI verifikasi dan tabel berkas usulan masuk.
     *
     * Contoh pemanggilan:
     * `$verif = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];

        $items = PermohonanPengadaan::with('unit')
            ->where('status_permohonan', '!=', 'digantikan_oleh_revisi')
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_pengajuan', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_pengajuan', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->where('kode_unit', $kodeUnit))
            ->when($status !== '', fn (Builder $q) => ResolveActiveReportModules::applyPermohonanStatusFilter($q, $status))
            ->latest('tanggal_pengajuan')
            ->get();

        $totalMasuk = $items->count();
        $menungguTelaah = $items->whereIn('status_permohonan', ['diajukan', PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2])->count();
        $reviuParalel = $items->whereIn('status_permohonan', [
            PermohonanPengadaan::STATUS_REVIU_PARALEL,
            PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
            'pending_anggaran',
        ])->count();
        $disetujui = $items->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj', 'selesai'])->count();
        $revisiTolak = $items->whereIn('status_permohonan', ['ditolak', 'revisi', 'perlu_revisi'])->count();
        $totalPaguMasuk = (float) $items->sum('estimasi_total_pagu');

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($items as $item) {
            $row = [
                'no' => $no,
                'col1' => $item->nomor_surat,
                'col2' => $item->unit?->nama_unit ?? $item->kode_unit ?? '-',
                'col3' => $item->judul_pengadaan,
                'col4' => 'Rp '.number_format((float) $item->estimasi_total_pagu, 0, ',', '.'),
                'col5' => ucwords(str_replace('_', ' ', (string) $item->status_permohonan)),
                'link' => route('permohonan.index', ['selected' => $item->nomor_surat]),
                'nomor_surat' => $item->nomor_surat,
                'judul' => $item->judul_pengadaan,
                'kode_unit' => $item->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $item->nomor_surat,
                $item->kode_unit ?? '-',
                $item->unit?->nama_unit ?? $item->kode_unit ?? '-',
                $item->judul_pengadaan,
                $item->tanggal_pengajuan ? Carbon::parse($item->tanggal_pengajuan)->format('Y-m-d') : '',
                LaporanRowFormatter::rawNumeric($item->estimasi_total_pagu),
                $item->kode_mak ?? '',
                ucwords(str_replace('_', ' ', (string) $item->status_permohonan)),
            ];
            $no++;
        }

        return [
            'key' => 'verifikasi_usulan',
            'tab_label' => 'Verifikasi & Usulan',
            'description' => 'Rekapitulasi berkas usulan permohonan masuk, telaah administrasi, dan persetujuan pimpinan.',
            'ringkasan_title' => 'Ringkasan Penerimaan & Verifikasi Usulan Pengadaan',
            'table_title' => 'Rekapitulasi Usulan Pengadaan Lintas Unit Kerja',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Status Berkas',
                'status_options' => LaporanModuleConstants::permohonanStatusOptions(),
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Berkas Usulan Masuk', 'val' => $totalMasuk.' Berkas', 'icon' => 'document-text', 'sub' => 'Dari jurusan & unit kerja'],
                ['label' => 'Menunggu Telaah Administrasi', 'val' => $menungguTelaah.' Berkas', 'icon' => 'clock', 'sub' => 'Tahap pemeriksaan berkas awal'],
                ['label' => 'Reviu Anggaran & Pimpinan', 'val' => $reviuParalel.' Berkas', 'icon' => 'arrow-path', 'sub' => 'Cek anggaran & persetujuan Wadir 2'],
                ['label' => 'Berkas Disetujui / Proses', 'val' => $disetujui.' Berkas', 'icon' => 'check-badge', 'sub' => 'Lolos verifikasi & siap diproses'],
                ['label' => 'Berkas Ditolak / Revisi', 'val' => $revisiTolak.' Berkas', 'icon' => 'x-circle', 'sub' => 'Perlu perbaikan oleh unit'],
                ['label' => 'Total Pagu Usulan Masuk', 'val' => 'Rp '.number_format($totalPaguMasuk, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => 'Akumulasi estimasi usulan'],
            ],
            'columns' => ['No.', 'Nomor Surat', 'Jurusan / Unit Pengusul', 'Nama Pengadaan', 'Estimasi Pagu', 'Status Berkas'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Surat', 'Kode Unit', 'Unit Pengusul', 'Nama Pengadaan', 'Tanggal Pengajuan', 'Estimasi Pagu (IDR)', 'Kode Pos Anggaran', 'Status Berkas'],
            'csv_rows' => $csvRows,
        ];
    }
}
