<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 8 Penerimaan Barang & BAST BMN beserta rincian
 *             klasifikasi belanja barang atau modal.
 */

namespace App\Services\Laporan\Modules;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;
use App\Services\Laporan\LaporanRowFormatter;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI serah terima barang dan tabel BAST BMN (`penerimaan_bmn`).
 *
 * Tujuan: menghitung berkas yang belum diperiksa fisik, sebaran kategori belanja barang/modal,
 * serta total nilai barang yang telah diserahterimakan.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildPenerimaanBmnReport())->build($filters);`
 */
final class BuildPenerimaanBmnReport
{
    /**
     * Modul 8: Penerimaan Barang dan BAST BMN (`penerimaan.view`, `penerimaan.bast_create`, `penerimaan.bast_sign`).
     *
     * Tujuan: merangkum berkas kontrak dan belanja langsung yang masuk tahap pemeriksaan
     * fisik, klasifikasi belanja barang/modal, serta total nilai aset serah terima.
     *
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, kategori/status fisik, dan pencarian.
     * @return array<string, mixed> Payload KPI penerimaan BMN dan tabel daftar BAST.
     *
     * Contoh pemanggilan:
     * `$bmn = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];

        $items = PenerimaanBarang::with(['paket.vendor', 'paket.permohonan.unit', 'paket.kontrakSpk', 'kontrak'])
            ->when($tahun, fn (Builder $q) => $q->whereYear('tanggal_penerimaan', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('tanggal_penerimaan', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('paket.permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)))
            ->when($status !== '', function (Builder $q) use ($status) {
                if (in_array($status, [PenerimaanBarang::KATEGORI_BELANJA_BARANG, PenerimaanBarang::KATEGORI_BELANJA_MODAL], true)) {
                    $q->where('kategori_belanja', $status);
                } else {
                    $q->where('status_fisik', $status);
                }
            })
            ->latest('tanggal_penerimaan')
            ->get();

        $totalSpkMasuk = KontrakSPK::count() + PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
            ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
            ->count();
        $belumDiperiksa = KontrakSPK::whereDoesntHave('paket.penerimaanBarang')->count()
            + PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
                ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
                ->whereDoesntHave('penerimaanBarang')
                ->count();
        $barangCount = $items->where('kategori_belanja', PenerimaanBarang::KATEGORI_BELANJA_BARANG)->count();
        $modalCount = $items->where('kategori_belanja', PenerimaanBarang::KATEGORI_BELANJA_MODAL)->count();

        $totalNilaiBast = 0.0;
        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($items as $item) {
            $nilaiFisik = (float) ($item->kontrak?->nilai_kontrak
                ?? $item->paket?->kontrakSpk?->nilai_kontrak
                ?? $item->paket?->nominal_harga_akhir
                ?? $item->paket?->nilai_hps
                ?? 0);
            $totalNilaiBast += $nilaiFisik;

            $bastNo = $item->nomor_bast ?: ('BAST-'.str_pad((string) $item->id_penerimaan, 4, '0', STR_PAD_LEFT));
            $statusFisikLabel = match ($item->status_fisik) {
                PenerimaanBarang::STATUS_TERIMA, PenerimaanBarang::STATUS_DITERIMA_LENGKAP => 'Diterima Lengkap',
                PenerimaanBarang::STATUS_PENDING => 'Dalam Pemeriksaan',
                PenerimaanBarang::STATUS_TIDAK_SESUAI => 'Tidak Sesuai',
                default => ucwords(str_replace('_', ' ', (string) ($item->status_fisik ?? 'Diterima'))),
            };

            $row = [
                'no' => $no,
                'col1' => $bastNo,
                'col2' => $item->paket?->nama_paket ?? 'Penerimaan Hasil Pengadaan',
                'col3' => $item->tanggal_penerimaan ? Carbon::parse($item->tanggal_penerimaan)->translatedFormat('d M Y') : '-',
                'col4' => ucwords(str_replace('_', ' ', (string) ($item->kategori_belanja ?? 'Belanja Barang'))),
                'col5' => $statusFisikLabel,
                'link' => route('penerimaan.index'),
                'nomor_surat' => $bastNo,
                'judul' => $item->paket?->nama_paket ?? 'Barang Pengadaan',
                'kode_unit' => $item->paket?->permohonan?->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $bastNo,
                $item->nomor_paket,
                $item->paket?->permohonan?->kode_unit ?? '-',
                $item->paket?->nama_paket ?? 'Penerimaan Hasil Pengadaan',
                $item->paket?->vendor?->nama_vendor ?? 'Belanja Langsung / Rekanan',
                $item->tanggal_penerimaan ? Carbon::parse($item->tanggal_penerimaan)->format('Y-m-d') : '',
                ucwords(str_replace('_', ' ', (string) ($item->kategori_belanja ?? 'Belanja Barang'))),
                LaporanRowFormatter::rawNumeric($nilaiFisik),
                $statusFisikLabel,
            ];
            $no++;
        }

        return [
            'key' => 'penerimaan_bmn',
            'tab_label' => 'Penerimaan & Serah Terima',
            'description' => 'Rekapitulasi serah terima barang dan kategori belanja.',
            'ringkasan_title' => 'Ringkasan Penerimaan Barang & Aset',
            'table_title' => 'Daftar Penerimaan Barang & Serah Terima',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Kategori / Status Fisik',
                'status_options' => [
                    ['value' => PenerimaanBarang::KATEGORI_BELANJA_BARANG, 'label' => 'Kategori: Belanja Barang'],
                    ['value' => PenerimaanBarang::KATEGORI_BELANJA_MODAL, 'label' => 'Kategori: Belanja Modal'],
                    ['value' => PenerimaanBarang::STATUS_TERIMA, 'label' => 'Status: Diterima Lengkap'],
                    ['value' => PenerimaanBarang::STATUS_PENDING, 'label' => 'Status: Dalam Pemeriksaan (Pending)'],
                    ['value' => PenerimaanBarang::STATUS_TIDAK_SESUAI, 'label' => 'Status: Tidak Sesuai'],
                ],
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Kontrak / Belanja Masuk', 'val' => $totalSpkMasuk.' Berkas', 'icon' => 'document-check', 'sub' => 'Kontrak & belanja langsung'],
                ['label' => 'Menunggu Pemeriksaan Fisik', 'val' => $belumDiperiksa.' Paket', 'icon' => 'clock', 'sub' => 'Belum dilakukan serah terima'],
                ['label' => 'Total Bukti Serah Terima', 'val' => $items->count().' Dokumen', 'icon' => 'check-badge', 'sub' => 'Serah terima tercatat'],
                ['label' => 'Aset Belanja Barang', 'val' => $barangCount.' Berkas', 'icon' => 'cube', 'sub' => 'Barang habis pakai'],
                ['label' => 'Aset Belanja Modal', 'val' => $modalCount.' Berkas', 'icon' => 'building-library', 'sub' => 'Aset tetap & inventaris'],
                ['label' => 'Total Nilai Fisik Diterima', 'val' => 'Rp '.number_format($totalNilaiBast, 0, ',', '.'), 'icon' => 'banknotes', 'sub' => 'Akumulasi barang sesuai filter'],
            ],
            'columns' => ['No.', 'Nomor Serah Terima', 'Nama Paket / Barang', 'Tanggal Penerimaan', 'Kategori Belanja', 'Status Verifikasi'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Serah Terima', 'Nomor Paket', 'Kode Unit', 'Nama Paket / Barang', 'Vendor / Rekanan', 'Tanggal Penerimaan', 'Kategori Belanja', 'Nilai Fisik (IDR)', 'Status Fisik'],
            'csv_rows' => $csvRows,
        ];
    }
}
