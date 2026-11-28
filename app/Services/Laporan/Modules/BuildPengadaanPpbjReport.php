<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 5 Paket & Kontrak Pengadaan PPBJ berdasarkan jalur nilai.
 */

namespace App\Services\Laporan\Modules;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI paket PPBJ dan daftar paket lintas jalur nominal (`pengadaan_ppbj`).
 *
 * Tujuan: menyusun statistik paket belanja langsung, pejabat pengadaan, tender PPK, serta
 * total nilai kontrak aktif secara independen.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildPengadaanPpbjReport())->build($filters);`
 */
final class BuildPengadaanPpbjReport
{
    /**
     * Modul 5: Paket dan Kontrak Pengadaan PPBJ (`paket.create`, `paket.view_all`, `spk.create`, `pp.monitoring_aktivitas`).
     *
     * Tujuan: menyusun statistik distribusi jalur pengadaan (belanja langsung, PP, PPK),
     * nilai kontrak aktif, dan daftar paket pengadaan sesuai filter.
     *
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, status paket, dan kata kunci.
     * @return array<string, mixed> Payload KPI PPBJ dan tabel paket pengadaan.
     *
     * Contoh pemanggilan:
     * `$ppbj = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];

        $pakets = PaketPengadaan::with(['vendor', 'kontrakSpk', 'permohonan.unit'])
            ->when($tahun, fn (Builder $q) => $q->whereYear('created_at', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('created_at', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)))
            ->when($status !== '', fn (Builder $q) => $q->where('status_paket', $status))
            ->latest('created_at')
            ->get();

        $totalPaket = $pakets->count();
        $langsungCount = $pakets->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)->count();
        $ppCount = $pakets->where('jalur_routing', PaketPengadaan::ROUTING_PP)->count();
        $ppkCount = $pakets->where('jalur_routing', PaketPengadaan::ROUTING_PPK)->count();
        $totalKontrak = (float) KontrakSPK::whereIn('nomor_paket', $pakets->pluck('nomor_paket'))->sum('nilai_kontrak');
        $siapPaketCount = PermohonanPengadaan::where('status_permohonan', 'disetujui')->whereDoesntHave('paketPengadaan')->count();

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($pakets as $p) {
            $jalurLabel = match ($p->jalur_routing) {
                PaketPengadaan::ROUTING_LANGSUNG => 'Belanja Langsung (<=50jt)',
                PaketPengadaan::ROUTING_PP => 'Pejabat Pengadaan (50-200jt)',
                PaketPengadaan::ROUTING_PPK => 'PPK (>200jt)',
                default => 'Umum',
            };

            $row = [
                'no' => $no,
                'col1' => $p->nomor_paket,
                'col2' => $p->nama_paket,
                'col3' => $jalurLabel,
                'col4' => 'Rp '.number_format((float) $p->nilai_hps, 0, ',', '.'),
                'col5' => ucwords(str_replace('_', ' ', (string) $p->status_paket)),
                'link' => route('paket.index', ['selected' => $p->nomor_paket]),
                'nomor_surat' => $p->nomor_paket,
                'judul' => $p->nama_paket,
                'kode_unit' => $p->permohonan?->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $p->nomor_paket,
                $p->nomor_surat ?? '-',
                $p->permohonan?->kode_unit ?? '-',
                $p->nama_paket,
                $jalurLabel,
                ucwords(str_replace('_', ' ', (string) ($p->metode_pengadaan ?? '-'))),
                $p->vendor?->nama_vendor ?? 'Belum ditetapkan',
                LaporanRowFormatter::rawNumeric($p->nilai_hps),
                LaporanRowFormatter::rawNumeric($p->kontrakSpk?->nilai_kontrak ?? 0),
                ucwords(str_replace('_', ' ', (string) $p->status_paket)),
            ];
            $no++;
        }

        return [
            'key' => 'pengadaan_ppbj',
            'tab_label' => 'Paket & Kontrak',
            'description' => 'Rekapitulasi paket pengadaan per jalur nilai (<=50Jt, 50-200Jt, >200Jt) beserta dokumen kontrak.',
            'ringkasan_title' => 'Ringkasan Paket Pengadaan (Unit Pengadaan)',
            'table_title' => 'Daftar Paket Pengadaan (Unit Pengadaan)',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Status Paket',
                'status_options' => LaporanModuleConstants::paketStatusOptions(),
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Paket Terdaftar', 'val' => $totalPaket.' Paket', 'icon' => 'briefcase', 'sub' => 'Pengadaan sesuai filter'],
                ['label' => 'Belanja Langsung (<=50Jt)', 'val' => $langsungCount.' Paket', 'icon' => 'bolt', 'sub' => 'Kwitansi tanpa kontrak'],
                ['label' => 'Pejabat Pengadaan (50-200Jt)', 'val' => $ppCount.' Paket', 'icon' => 'user-check', 'sub' => 'Penugasan Pejabat Pengadaan'],
                ['label' => 'Jalur Pokja / PPK (>200Jt)', 'val' => $ppkCount.' Paket', 'icon' => 'shield-check', 'sub' => 'Tender & kontrak PPK'],
                ['label' => 'Total Nilai Kontrak', 'val' => 'Rp '.number_format($totalKontrak, 0, ',', '.'), 'icon' => 'document-check', 'sub' => 'Kontrak aktif'],
                ['label' => 'Usulan Siap Dibuat Paket', 'val' => $siapPaketCount.' Berkas', 'icon' => 'clock', 'sub' => 'Telah disetujui Wadir 2'],
            ],
            'columns' => ['No.', 'Nomor Paket', 'Nama Paket Pengadaan', 'Jalur Pengadaan', 'Perkiraan Harga', 'Status Paket'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Paket', 'Nomor Surat Usulan', 'Kode Unit', 'Nama Paket Pengadaan', 'Jalur Pengadaan', 'Metode Pengadaan', 'Vendor / Rekanan', 'Perkiraan Harga (IDR)', 'Nilai Kontrak (IDR)', 'Status Paket'],
            'csv_rows' => $csvRows,
        ];
    }
}
