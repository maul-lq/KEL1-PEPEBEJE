<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 6 Penugasan Pejabat Pengadaan untuk paket bernilai
 *             50 sampai 200 juta atau yang ditugaskan langsung ke Pejabat Pengadaan.
 */

namespace App\Services\Laporan\Modules;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\User;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI Pejabat Pengadaan dan daftar paket pengadaan langsung (`penugasan_pp`).
 *
 * Tujuan: merangkum paket jalur PP, antrean reviu kelengkapan, menunggu approval PPK, serta
 * total nilai kontrak hasil negosiasi.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildPenugasanPpReport())->build($user, $filters);`
 */
final class BuildPenugasanPpReport
{
    /**
     * Modul 6: Penugasan Pejabat Pengadaan (`reviu.pp`).
     *
     * Tujuan: menyajikan daftar paket bernilai 50-200 juta atau yang ditugaskan langsung ke
     * akun Pejabat Pengadaan beserta progres reviu, negosiasi, dan nilai kontraknya.
     *
     * @param  User  $user  Akun Pejabat Pengadaan yang mengakses laporan.
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, status paket, dan kata kunci.
     * @return array<string, mixed> Payload KPI PP dan tabel paket pengadaan langsung.
     *
     * Contoh pemanggilan:
     * `$pp = $builder->build($user, $filters);`
     */
    public function build(User $user, array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];

        $pakets = PaketPengadaan::with(['permohonan.unit', 'vendor', 'kontrakSpk'])
            ->where(function (Builder $q) use ($user) {
                $q->whereIn('jalur_routing', [PaketPengadaan::ROUTING_PP, 'pp_50_sd_200jt'])
                    ->orWhere('id_user_pp', $user->id_user);
            })
            ->when($tahun, fn (Builder $q) => $q->whereYear('created_at', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('created_at', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)))
            ->when($status !== '', fn (Builder $q) => $q->where('status_paket', $status))
            ->latest('created_at')
            ->get();

        $totalPaket = $pakets->count();
        $reviuCount = $pakets->whereIn('status_paket', ['terdaftar', 'reviu_dokumen', 'perlu_perbaikan'])->count();
        $menungguPpkCount = $pakets->where('status_paket', PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)->count();
        $siapBelanjaCount = $pakets->whereIn('status_paket', [
            PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
            PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            'reviu_dokumen_disetujui',
            'spk_terbit',
            'selesai',
        ])->count();
        $totalHps = (float) $pakets->sum('nilai_hps');
        $totalKontrak = (float) KontrakSPK::whereIn('nomor_paket', $pakets->pluck('nomor_paket'))->sum('nilai_kontrak');

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($pakets as $p) {
            $hargaAkhir = (float) ($p->kontrakSpk?->nilai_kontrak ?? $p->nominal_harga_akhir ?? $p->nilai_hasil_negosiasi ?? 0);
            $row = [
                'no' => $no,
                'col1' => $p->nomor_paket,
                'col2' => $p->nama_paket,
                'col3' => ucwords(str_replace('_', ' ', (string) ($p->metode_pengadaan ?? 'Pengadaan Langsung'))),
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
                $p->permohonan?->kode_unit ?? '-',
                $p->nama_paket,
                ucwords(str_replace('_', ' ', (string) ($p->metode_pengadaan ?? 'Pengadaan Langsung'))),
                $p->vendor?->nama_vendor ?? 'Belum ditetapkan',
                LaporanRowFormatter::rawNumeric($p->nilai_hps),
                LaporanRowFormatter::rawNumeric($hargaAkhir),
                ucwords(str_replace('_', ' ', (string) $p->status_paket)),
            ];
            $no++;
        }

        return [
            'key' => 'penugasan_pp',
            'tab_label' => 'Penugasan Pejabat Pengadaan',
            'description' => 'Rekapitulasi paket pengadaan Rp 50-200 Juta dalam penanganan Pejabat Pengadaan.',
            'ringkasan_title' => 'Ringkasan Pejabat Pengadaan ('.$user->nama.')',
            'table_title' => 'Daftar Paket Pengadaan Langsung',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Status Paket',
                'status_options' => LaporanModuleConstants::paketStatusOptions(),
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Paket Penugasan', 'val' => $totalPaket.' Paket', 'icon' => 'briefcase', 'sub' => 'Paket nilai 50jt - 200jt'],
                ['label' => 'Dalam Reviu & Negosiasi', 'val' => $reviuCount.' Paket', 'icon' => 'clock', 'sub' => 'Tahap periksa dokumen & harga'],
                ['label' => 'Menunggu Persetujuan PPK', 'val' => $menungguPpkCount.' Paket', 'icon' => 'shield-check', 'sub' => 'Menunggu persetujuan PPK'],
                ['label' => 'Siap Belanja / Kontrak Terbit', 'val' => $siapBelanjaCount.' Paket', 'icon' => 'check-badge', 'sub' => 'Sudah disetujui'],
                ['label' => 'Total Perkiraan Harga', 'val' => 'Rp '.number_format($totalHps, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => 'Total perkiraan harga'],
                ['label' => 'Total Nilai Kontrak', 'val' => 'Rp '.number_format($totalKontrak, 0, ',', '.'), 'icon' => 'document-check', 'sub' => 'Nilai kontrak final'],
            ],
            'columns' => ['No.', 'Nomor Paket', 'Nama Paket Pengadaan', 'Metode Pengadaan', 'Perkiraan Harga', 'Status Paket'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Paket', 'Kode Unit', 'Nama Paket Pengadaan', 'Metode Pengadaan', 'Vendor / Rekanan', 'Perkiraan Harga (IDR)', 'Harga Negosiasi / Kontrak (IDR)', 'Status Paket'],
            'csv_rows' => $csvRows,
        ];
    }
}
