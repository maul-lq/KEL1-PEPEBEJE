<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 4 Anggaran dan MAK DIPA untuk pemantauan pagu,
 *             saldo tersedia, penguncian rekening, dan antrean penetapan pos anggaran.
 */

namespace App\Services\Laporan\Modules;

use App\Models\AnggaranMAK;
use App\Models\PermohonanPengadaan;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI pos anggaran dan tabel daftar MAK DIPA (`anggaran_mak`).
 *
 * Tujuan: mengisolasi perhitungan sisa pagu MAK dan jumlah rekening aktif/terkunci dari
 * modul pelaporan lainnya.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildAnggaranMakReport())->build($filters);`
 */
final class BuildAnggaranMakReport
{
    /**
     * Modul 4: Anggaran dan MAK DIPA (`anggaran.mak_*`, `permohonan.split_mak`).
     *
     * Tujuan: menghimpun daftar rekening MAK beserta pagu, alokasi, sisa saldo, status kunci,
     * dan antrean usulan yang belum memperoleh kode MAK.
     *
     * @param  array<string, mixed>  $filters  Filter tahun, status kunci rekening, dan kata kunci.
     * @return array<string, mixed> Payload KPI anggaran dan tabel daftar MAK DIPA.
     *
     * Contoh pemanggilan:
     * `$mak = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $tahun = $filters['tahun'];
        $status = $filters['status'];
        $search = $filters['q'];

        $makList = AnggaranMAK::query()
            ->when($tahun, fn (Builder $q) => $q->where('tahun_anggaran', $tahun))
            ->when($status === 'terkunci', fn (Builder $q) => $q->where('is_locked', true))
            ->when($status === 'aktif', fn (Builder $q) => $q->where('is_locked', false))
            ->latest('updated_at')
            ->get();

        $totalPaguDipa = (float) $makList->sum('pagu_anggaran');
        $totalSisaMak = (float) $makList->sum('sisa_pagu_mak');
        $paguTeralokasi = max(0, $totalPaguDipa - $totalSisaMak);
        $lockedCount = $makList->where('is_locked', true)->count();
        $activeCount = $makList->where('is_locked', false)->count();
        $menungguMak = PermohonanPengadaan::withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
            ->whereIn('status_permohonan', [
                'diajukan',
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
                'pending_anggaran',
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            ])->where(function (Builder $q) {
                $q->whereNull('kode_mak')
                    ->orWhere('kode_mak', '')
                    ->orWhere('status_anggaran', '!=', 'tersedia');
            })->count();

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($makList as $item) {
            $teralokasi = max(0, (float) $item->pagu_anggaran - (float) $item->sisa_pagu_mak);
            $uraian = $item->uraian_mak ?: ($item->nama_mak ?? 'Mata Anggaran Kegiatan');
            $kunciLabel = $item->is_locked ? 'Terkunci' : 'Terbuka';

            $row = [
                'no' => $no,
                'col1' => $item->kode_mak,
                'col2' => $uraian.' ('.$kunciLabel.')',
                'col3' => (string) $item->tahun_anggaran,
                'col4' => 'Rp '.number_format((float) $item->pagu_anggaran, 0, ',', '.'),
                'col5' => 'Rp '.number_format((float) $item->sisa_pagu_mak, 0, ',', '.'),
                'link' => route('verifikasi.perencanaan'),
                'nomor_surat' => $item->kode_mak,
                'judul' => $uraian,
                'kode_unit' => '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $item->kode_mak,
                $uraian,
                $item->sumber_dana ?? '-',
                (int) $item->tahun_anggaran,
                LaporanRowFormatter::rawNumeric($item->pagu_anggaran),
                LaporanRowFormatter::rawNumeric($teralokasi),
                LaporanRowFormatter::rawNumeric($item->sisa_pagu_mak),
                $kunciLabel,
            ];
            $no++;
        }

        return [
            'key' => 'anggaran_mak',
            'tab_label' => 'Pos Anggaran',
            'description' => 'Rekapitulasi pagu, sisa saldo, serta status penguncian pos anggaran.',
            'ringkasan_title' => 'Ringkasan Alokasi Pos Anggaran (Perencanaan)',
            'table_title' => 'Daftar Alokasi Pos Anggaran',
            'filters' => [
                'tahun' => true,
                'bulan' => false,
                'unit' => 'none',
                'status_label' => 'Status Kunci Anggaran',
                'status_options' => [
                    ['value' => 'aktif', 'label' => 'Terbuka / Aktif'],
                    ['value' => 'terkunci', 'label' => 'Terkunci'],
                ],
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Pagu Anggaran', 'val' => 'Rp '.number_format($totalPaguDipa, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => $tahun ? 'Anggaran tahun '.$tahun : 'Semua tahun'],
                ['label' => 'Anggaran Teralokasi', 'val' => 'Rp '.number_format($paguTeralokasi, 0, ',', '.'), 'icon' => 'check-circle', 'sub' => 'Alokasi pengadaan'],
                ['label' => 'Sisa Saldo Anggaran', 'val' => 'Rp '.number_format($totalSisaMak, 0, ',', '.'), 'icon' => 'calculator', 'sub' => 'Saldo belum terserap'],
                ['label' => 'Pos Anggaran Terkunci', 'val' => $lockedCount.' Rekening', 'icon' => 'lock-closed', 'sub' => 'Dikunci Perencanaan'],
                ['label' => 'Pos Anggaran Aktif', 'val' => $activeCount.' Rekening', 'icon' => 'lock-open', 'sub' => 'Tersedia untuk usulan'],
                ['label' => 'Usulan Menunggu Cek Anggaran', 'val' => $menungguMak.' Berkas', 'icon' => 'clock', 'sub' => 'Antrean verifikasi anggaran'],
            ],
            'columns' => ['No.', 'Kode Pos Anggaran', 'Uraian Anggaran', 'Tahun', 'Pagu Anggaran', 'Sisa Saldo'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Kode Pos Anggaran', 'Uraian Anggaran', 'Sumber Dana', 'Tahun Anggaran', 'Pagu Anggaran (IDR)', 'Anggaran Teralokasi (IDR)', 'Sisa Saldo (IDR)', 'Status Kunci'],
            'csv_rows' => $csvRows,
        ];
    }
}
