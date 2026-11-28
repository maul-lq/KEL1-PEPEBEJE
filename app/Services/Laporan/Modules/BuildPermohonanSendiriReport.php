<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 2 Permohonan Unit Sendiri yang terisolasi pada
 *             usulan milik akun pengusul terkait.
 */

namespace App\Services\Laporan\Modules;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\LaporanRowFormatter;
use App\Services\Laporan\ResolveActiveReportModules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI dan daftar usulan pengadaan milik pengusul (`permohonan_sendiri`).
 *
 * Tujuan: memisahkan agregasi realisasi unit sendiri agar tidak bercampur dengan laporan
 * verifikasi lintas unit kerja.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildPermohonanSendiriReport())->build($user, $filters);`
 */
final class BuildPermohonanSendiriReport
{
    /**
     * Modul 2: Permohonan Unit Sendiri (`permohonan.create` / `permohonan.view_own` tanpa `view_all`).
     *
     * Tujuan: menyajikan rekapitulasi usulan pengadaan, kontrak, dan serapan anggaran khusus
     * milik pengusul pada unit kerja terkait.
     *
     * @param  User  $user  Pengusul yang sedang melihat laporan unitnya.
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, status usulan, dan kata kunci.
     * @return array<string, mixed> Payload KPI dan daftar permohonan milik pengguna.
     *
     * Contoh pemanggilan:
     * `$own = $builder->build($user, $filters);`
     */
    public function build(User $user, array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $status = $filters['status'];
        $search = $filters['q'];

        $unitNama = $user->unit?->nama_unit ?? $user->kode_unit ?? 'Unit Kerja';
        $items = PermohonanPengadaan::with(['paketPengadaan.kontrakSpk', 'paketPengadaan.pembayaran.transaksiPencairan'])
            ->where('id_user', $user->id_user)
            ->where('status_permohonan', '!=', 'digantikan_oleh_revisi')
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_pengajuan', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_pengajuan', $bulan))
            ->when($status !== '', fn (Builder $q) => ResolveActiveReportModules::applyPermohonanStatusFilter($q, $status))
            ->latest('tanggal_pengajuan')
            ->get();

        $totalUsulan = (float) $items->sum('estimasi_total_pagu');
        $disetujuiCount = $items->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj', 'selesai'])->count();
        $prosesCount = $items->whereNotIn('status_permohonan', ['disetujui', 'diproses_ppbj', 'selesai', 'ditolak', 'batal'])->count();

        $permohonanNomor = $items->pluck('nomor_surat');
        $paketNomor = PaketPengadaan::whereIn('nomor_surat', $permohonanNomor)->pluck('nomor_paket');
        $totalKontrak = (float) KontrakSPK::whereIn('nomor_paket', $paketNomor)->sum('nilai_kontrak');
        $pembayaranNomor = Pembayaran::whereIn('nomor_paket', $paketNomor)->pluck('nomor_pembayaran');
        $totalRealisasi = (float) TransaksiPencairan::whereIn('nomor_pembayaran', $pembayaranNomor)->sum('nominal_transfer');
        $serapanPct = $totalUsulan > 0 ? round(($totalRealisasi / $totalUsulan) * 100, 1) : 0.0;

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($items as $item) {
            $kontrakVal = (float) $item->paketPengadaan->sum(fn (PaketPengadaan $pkt) => (float) ($pkt->kontrakSpk?->nilai_kontrak ?? 0));
            $cairVal = (float) $item->paketPengadaan->sum(
                fn (PaketPengadaan $pkt) => (float) $pkt->pembayaran->sum(
                    fn (Pembayaran $byr) => (float) ($byr->transaksiPencairan?->nominal_transfer ?? 0)
                )
            );

            $row = [
                'no' => $no,
                'col1' => $item->nomor_surat,
                'col2' => $item->judul_pengadaan,
                'col3' => $item->tanggal_pengajuan ? Carbon::parse($item->tanggal_pengajuan)->translatedFormat('d M Y') : '-',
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
                $item->kode_unit ?? $user->kode_unit ?? '-',
                $item->judul_pengadaan,
                $item->tanggal_pengajuan ? Carbon::parse($item->tanggal_pengajuan)->format('Y-m-d') : '',
                LaporanRowFormatter::rawNumeric($item->estimasi_total_pagu),
                LaporanRowFormatter::rawNumeric($kontrakVal),
                LaporanRowFormatter::rawNumeric($cairVal),
                ucwords(str_replace('_', ' ', (string) $item->status_permohonan)),
            ];
            $no++;
        }

        return [
            'key' => 'permohonan_sendiri',
            'tab_label' => 'Usulan Unit Saya',
            'description' => 'Rekapitulasi permohonan pengadaan milik pengusul pada unit '.$unitNama.'.',
            'ringkasan_title' => 'Ringkasan Pengadaan Unit Kerja ('.$user->nama.')',
            'table_title' => 'Daftar Rekapitulasi Usulan Pengadaan Unit ('.$unitNama.')',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'locked_own',
                'status_label' => 'Status Usulan',
                'status_options' => LaporanModuleConstants::permohonanStatusOptions(),
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Estimasi Usulan Unit', 'val' => 'Rp '.number_format($totalUsulan, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => 'Total usulan unit Anda'],
                ['label' => 'Total Pencairan Dana', 'val' => 'Rp '.number_format($totalRealisasi, 0, ',', '.'), 'icon' => 'check-circle', 'sub' => 'Dana belanja sudah cair'],
                ['label' => 'Total Nilai Kontrak', 'val' => 'Rp '.number_format($totalKontrak, 0, ',', '.'), 'icon' => 'document-check', 'sub' => 'Kontrak aktif'],
                ['label' => 'Usulan Telah Disetujui', 'val' => $disetujuiCount.' Berkas', 'icon' => 'check-badge', 'sub' => 'Disetujui Wadir 2 & siap diproses'],
                ['label' => 'Usulan Sedang Diproses', 'val' => $prosesCount.' Berkas', 'icon' => 'clock', 'sub' => 'Tahap verifikasi & pengadaan'],
                ['label' => 'Persentase Serapan Unit', 'val' => $serapanPct.'%', 'icon' => 'chart-pie', 'sub' => 'Rasio realisasi belanja unit'],
            ],
            'columns' => ['No.', 'Nomor Surat', 'Nama Pengadaan', 'Tanggal Pengajuan', 'Estimasi Pagu', 'Status Pengadaan'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Surat', 'Kode Unit', 'Nama Pengadaan', 'Tanggal Pengajuan', 'Estimasi Pagu (IDR)', 'Nilai Kontrak (IDR)', 'Pencairan Dana (IDR)', 'Status Pengadaan'],
            'csv_rows' => $csvRows,
        ];
    }
}
