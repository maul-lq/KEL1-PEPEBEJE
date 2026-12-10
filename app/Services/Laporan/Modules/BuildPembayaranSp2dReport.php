<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 9 Pembayaran dan Pencairan SP2D dengan dukungan
 *             isolasi data paket PPK murni.
 */

namespace App\Services\Laporan\Modules;

use App\Models\Pembayaran;
use App\Models\User;
use App\Services\Laporan\LaporanRowFormatter;
use App\Services\Laporan\ResolveActiveReportModules;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI pembayaran dan tabel rincian tagihan/pencairan dana (`pembayaran_sp2d`).
 *
 * Tujuan: merangkum status tagihan, perintah bayar, serta realisasi transfer ke penyedia dengan
 * menghormati batasan isolasi PPK bila pengguna hanya berwenang menandatangani memo bayar PPK.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildPembayaranSp2dReport($resolver))->build($user, $filters);`
 */
final class BuildPembayaranSp2dReport
{
    /**
     * Menyuntikkan resolver aturan isolasi pembayaran PPK.
     *
     * @param  ResolveActiveReportModules  $resolver  Resolver cakupan RBAC modul laporan.
     */
    public function __construct(private ResolveActiveReportModules $resolver) {}

    /**
     * Modul 9: Pembayaran dan Pencairan SP2D (`pembayaran.*`).
     *
     * Tujuan: menghimpun tagihan, status SPP/SP2D, dan nominal transfer dengan menerapkan
     * isolasi paket PPK bila pengguna hanya memegang izin `pembayaran.memo_ppk`.
     *
     * @param  User  $user  Pengguna yang meminta laporan pembayaran.
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, status pembayaran, dan kata kunci.
     * @return array<string, mixed> Payload KPI pembayaran dan tabel transaksi tagihan/pencairan.
     *
     * Contoh pemanggilan:
     * `$bayar = $builder->build($user, $filters);`
     */
    public function build(User $user, array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];
        $strictPpk = $this->resolver->isStrictPpkPembayaranScope($user);

        $items = Pembayaran::with(['paket.vendor', 'transaksiPencairan', 'paket.permohonan'])
            ->when($strictPpk, fn (Builder $q) => $q->whereHas('paket', fn (Builder $pq) => $pq->where('id_user_ppk', $user->id_user)))
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_pengajuan', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_pengajuan', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('paket.permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)))
            ->when($status !== '', fn (Builder $q) => $q->where('status_pembayaran', $status))
            ->latest('tanggal_pengajuan')
            ->get();

        $sppSiap = $items->where('status_pembayaran', Pembayaran::STATUS_PENGAJUAN)->count();
        $sp2dSiap = $items->where('status_pembayaran', Pembayaran::STATUS_PERINTAH_BAYAR)->count();
        $totalCairTx = $items->filter(fn (Pembayaran $p): bool => $p->transaksiPencairan !== null)->count();
        $totalNominalCair = round((float) $items->sum(fn (Pembayaran $p): float => (float) ($p->transaksiPencairan?->nominal_transfer ?? 0)), 2);

        // mengecualikan berkas pembayaran ditolak dari akumulasi nilai tagihan masuk dan sisa tagihan aktif agar KPI keuangan tidak tergelembung.
        $itemsAktif = $items->filter(fn (Pembayaran $p): bool => $p->status_pembayaran !== Pembayaran::STATUS_DITOLAK);
        $totalTagihan = round((float) $itemsAktif->sum(fn (Pembayaran $p): float => (float) ($p->nominal_pengajuan ?? 0)), 2);
        $sisaTagihan = round((float) $itemsAktif
            ->filter(fn (Pembayaran $p): bool => $p->status_pembayaran !== Pembayaran::STATUS_LUNAS && $p->transaksiPencairan === null)
            ->sum(fn (Pembayaran $p): float => (float) ($p->nominal_pengajuan ?? 0)), 2);

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($items as $item) {
            $nominalTagihan = (float) ($item->nominal_pengajuan ?? 0);
            $nominalCair = (float) ($item->transaksiPencairan?->nominal_transfer ?? 0);
            $namaPaketAtauVendor = $item->paket?->nama_paket ?? ('Tagihan '.($item->paket?->vendor?->nama_vendor ?? 'Vendor'));

            $row = [
                'no' => $no,
                'col1' => $item->nomor_pembayaran,
                'col2' => $namaPaketAtauVendor,
                'col3' => $item->tanggal_pengajuan ? Carbon::parse($item->tanggal_pengajuan)->translatedFormat('d M Y') : '-',
                'col4' => 'Rp '.number_format($nominalTagihan, 0, ',', '.'),
                'col5' => ucwords(str_replace('_', ' ', (string) $item->status_pembayaran)),
                'link' => route('pembayaran.index', ['nomor_paket' => $item->nomor_paket]),
                'nomor_surat' => $item->nomor_pembayaran,
                'judul' => $namaPaketAtauVendor,
                'kode_unit' => $item->paket?->permohonan?->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $item->nomor_pembayaran,
                $item->nomor_paket ?? '-',
                $item->paket?->permohonan?->kode_unit ?? '-',
                $item->paket?->nama_paket ?? '-',
                $item->paket?->vendor?->nama_vendor ?? '-',
                $item->nomor_kwitansi ?? $item->paket?->nomor_kwitansi_belanja ?? '',
                $item->nomor_invoice ?? '',
                $item->tanggal_pengajuan ? Carbon::parse($item->tanggal_pengajuan)->format('Y-m-d') : '',
                LaporanRowFormatter::rawNumeric($nominalTagihan),
                LaporanRowFormatter::rawNumeric($nominalCair),
                ucwords(str_replace('_', ' ', (string) $item->status_pembayaran)),
            ];
            $no++;
        }

        return [
            'key' => 'pembayaran_sp2d',
            'tab_label' => 'Pembayaran & Pencairan Dana',
            'description' => $strictPpk
                ? 'Rekapitulasi pengajuan pembayaran & memo bayar khusus paket komitmen PPK Anda.'
                : 'Rekapitulasi tagihan penyedia, perintah bayar, serta pencairan dana.',
            'ringkasan_title' => 'Ringkasan Pembayaran & Pencairan Dana',
            'table_title' => 'Daftar Verifikasi Pembayaran & Pencairan Dana',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Status Pembayaran',
                'status_options' => [
                    ['value' => Pembayaran::STATUS_PENGAJUAN, 'label' => 'Pengajuan / Memo Bayar'],
                    ['value' => Pembayaran::STATUS_PERINTAH_BAYAR, 'label' => 'Perintah Bayar Terbit'],
                    ['value' => Pembayaran::STATUS_LUNAS, 'label' => 'Lunas (Dana Cair)'],
                    ['value' => Pembayaran::STATUS_DITOLAK, 'label' => 'Ditolak / Revisi'],
                ],
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Pengajuan & Memo Bayar', 'val' => $sppSiap.' Berkas', 'sub' => 'Dalam reviu memo PPK / Wadir 2'],
                ['label' => 'Siap Dicairkan', 'val' => $sp2dSiap.' Berkas', 'sub' => 'Perintah bayar terbit'],
                ['label' => 'Transaksi Lunas / Cair', 'val' => $totalCairTx.' Transaksi', 'sub' => 'Dana berhasil ditransfer'],
                ['label' => 'Total Pencairan Dana', 'val' => 'Rp '.number_format($totalNominalCair, 0, ',', '.'), 'sub' => 'Dana sudah cair ke penyedia'],
                ['label' => 'Total Nilai Tagihan Masuk', 'val' => 'Rp '.number_format($totalTagihan, 0, ',', '.'), 'sub' => 'Akumulasi nominal pengajuan'],
                ['label' => 'Sisa Tagihan Dalam Proses', 'val' => 'Rp '.number_format($sisaTagihan, 0, ',', '.'), 'sub' => 'Antrean verifikasi & pencairan'],
            ],
            'columns' => ['No.', 'Nomor Pembayaran', 'Nama Paket / Rekanan', 'Tanggal Pengajuan', 'Nominal Pembayaran', 'Status Pembayaran'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Pembayaran', 'Nomor Paket', 'Kode Unit', 'Nama Paket', 'Vendor / Rekanan', 'Nomor Kwitansi', 'Nomor Invoice', 'Tanggal Pengajuan', 'Nominal Tagihan (IDR)', 'Pencairan Dana (IDR)', 'Status Pembayaran'],
            'csv_rows' => $csvRows,
        ];
    }
}
