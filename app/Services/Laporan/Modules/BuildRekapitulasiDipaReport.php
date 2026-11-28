<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 1 Rekapitulasi Anggaran DIPA dan distribusi usulan
 *             antar jurusan/unit kerja pada PNJ.
 */

namespace App\Services\Laporan\Modules;

use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\Unit;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI dan tabel distribusi anggaran per unit kerja (`rekapitulasi_dipa`).
 *
 * Tujuan: mengagregasi total pagu anggaran, estimasi usulan, nilai kontrak, serta realisasi
 * pencairan dana tanpa mencampur logika kueri dari modul laporan lainnya.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildRekapitulasiDipaReport())->build($filters);`
 */
final class BuildRekapitulasiDipaReport
{
    /**
     * Modul 1: Rekapitulasi DIPA & Distribusi Unit (`laporan.rekapitulasi`).
     *
     * Tujuan: mengagregasi total pagu anggaran, estimasi usulan, kontrak, realisasi pencairan,
     * serta pangsa usulan per jurusan/unit kerja di PNJ.
     *
     * @param  array<string, mixed>  $filters  Filter laporan (tahun, bulan, unit, q).
     * @return array<string, mixed> Payload KPI dan tabel distribusi per unit kerja.
     *
     * Contoh pemanggilan:
     * `$dipa = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $search = $filters['q'];

        $totalPaguDipa = (float) AnggaranMAK::query()
            ->when($tahun, fn (Builder $q) => $q->where('tahun_anggaran', $tahun))
            ->sum('pagu_anggaran');

        // kecualikan permohonan berstatus digantikan_oleh_revisi agar total usulan tidak terhitung ganda.
        $permohonans = PermohonanPengadaan::query()
            ->where('status_permohonan', '!=', 'digantikan_oleh_revisi')
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_pengajuan', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_pengajuan', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->where('kode_unit', $kodeUnit))
            ->get();

        $totalUsulan = (float) $permohonans->sum('estimasi_total_pagu');

        $kontrakQuery = KontrakSPK::query()
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_spk', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_spk', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('paket.permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)));
        $totalKontrak = (float) $kontrakQuery->sum('nilai_kontrak');

        $cairQuery = TransaksiPencairan::query()
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_transfer', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_transfer', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('pembayaran.paket.permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)));
        $totalRealisasi = (float) $cairQuery->sum('nominal_transfer');

        $sisaAnggaran = max(0, $totalPaguDipa - $totalRealisasi);
        $persentaseSerapan = $totalPaguDipa > 0 ? round(($totalRealisasi / $totalPaguDipa) * 100, 1) : 0.0;

        $units = Unit::orderBy('kode_unit')->get();
        $groupedByUnit = $permohonans->groupBy('kode_unit');

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($units as $u) {
            if ($kodeUnit !== '' && $u->kode_unit !== $kodeUnit) {
                continue;
            }
            $unitItems = $groupedByUnit->get($u->kode_unit, collect());
            $countP = $unitItems->count();
            $nilaiP = (float) $unitItems->sum('estimasi_total_pagu');
            $sharePct = $totalUsulan > 0 ? round(($nilaiP / $totalUsulan) * 100, 1) : 0.0;

            $row = [
                'no' => $no,
                'col1' => $u->kode_unit,
                'col2' => $u->nama_unit,
                'col3' => $countP.' Berkas',
                'col4' => 'Rp '.number_format($nilaiP, 0, ',', '.'),
                'col5' => $sharePct.'%',
                'link' => route('permohonan.index', ['unit' => $u->kode_unit]),
                'nomor_surat' => $u->kode_unit,
                'judul' => $u->nama_unit,
                'kode_unit' => $u->kode_unit,
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $u->kode_unit,
                $u->nama_unit,
                $countP,
                LaporanRowFormatter::rawNumeric($nilaiP),
                $sharePct,
            ];
            $no++;
        }

        return [
            'key' => 'rekapitulasi_dipa',
            'tab_label' => 'Rekapitulasi Anggaran',
            'description' => 'Rekapitulasi serapan anggaran institusi dan distribusi usulan per unit.',
            'ringkasan_title' => 'Ringkasan Realisasi Anggaran Institusi',
            'table_title' => 'Distribusi Anggaran per Jurusan dan Unit Kerja',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => null,
                'status_options' => [],
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Pagu Anggaran', 'val' => 'Rp '.number_format($totalPaguDipa, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => $tahun ? 'Anggaran tahun '.$tahun : 'Semua tahun'],
                ['label' => 'Total Pencairan Dana', 'val' => 'Rp '.number_format($totalRealisasi, 0, ',', '.'), 'icon' => 'check-circle', 'sub' => 'Dana sudah cair'],
                ['label' => 'Total Estimasi Usulan', 'val' => 'Rp '.number_format($totalUsulan, 0, ',', '.'), 'icon' => 'document-text', 'sub' => $kodeUnit !== '' ? 'Unit '.$kodeUnit : 'Semua usulan'],
                ['label' => 'Sisa Anggaran Belum Terserap', 'val' => 'Rp '.number_format($sisaAnggaran, 0, ',', '.'), 'icon' => 'calculator', 'sub' => 'Sisa alokasi anggaran'],
                ['label' => 'Total Nilai Kontrak', 'val' => 'Rp '.number_format($totalKontrak, 0, ',', '.'), 'icon' => 'document-check', 'sub' => 'Kontrak aktif'],
                ['label' => 'Persentase Serapan Anggaran', 'val' => $persentaseSerapan.'%', 'icon' => 'chart-pie', 'sub' => 'Realisasi terhadap pagu'],
            ],
            'columns' => ['No.', 'Kode Unit', 'Nama Jurusan / Unit Kerja', 'Jumlah Usulan', 'Total Nilai Usulan', 'Pangsa Usulan (%)'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Kode Unit', 'Nama Jurusan / Unit Kerja', 'Jumlah Usulan (Berkas)', 'Total Nilai Usulan (IDR)', 'Pangsa Usulan (%)'],
            'csv_rows' => $csvRows,
        ];
    }
}
