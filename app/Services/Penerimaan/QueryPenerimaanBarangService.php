<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun data antrean pemeriksaan fisik, antrean pengesahan BAST, dan riwayat serah terima barang untuk halaman Penerimaan Barang.
 */

namespace App\Services\Penerimaan;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;

/**
 * Layanan Kueri Modul Penerimaan Barang & BAST (QueryPenerimaanBarangService)
 *
 * Memisahkan penyusunan daftar paket siap periksa fisik (jalur kontrak > Rp 50 juta dan jalur Belanja Langsung <= Rp 50 juta),
 * daftar hasil pemeriksaan yang menunggu tanda tangan digital BAST (`penerimaan.bast_sign`), serta tabel riwayat BAST.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Peta variabel view untuk `penerimaan.index`.
 *
 * Contoh pemanggilan:
 * `$data = app(QueryPenerimaanBarangService::class)->indexViewData();`
 */
class QueryPenerimaanBarangService
{
    /**
     * Mengumpulkan daftar kontrak siap periksa, paket belanja langsung siap periksa, antrean tindak lanjut tidak sesuai, antrean pengesahan BAST, dan daftar BAST.
     *
     * @return array<string, mixed> Array berisi `kontrakList`, `belanjaLangsungList`, `antreanTidakSesuai`, `antreanPengesahanBast`, dan `bastList`.
     *
     * Contoh pemanggilan:
     * `return view('penerimaan.index', $queryService->indexViewData());`
     */
    public function indexViewData(): array
    {
        // hanya memuat paket yang belum memiliki catatan penerimaan agar tidak tercipta BAST ganda; paket tidak_sesuai dikelola di antrean tindak lanjut.
        $kontrakList = KontrakSPK::with(['paket.vendor'])
            ->whereIn('status_spk', ['aktif', 'terbit'])
            ->whereDoesntHave('paket.penerimaanBarang')
            ->get();

        // memuat paket Belanja Langsung <= Rp 50 juta yang sudah memiliki kwitansi dan belum dicatat pemeriksaannya.
        $belanjaLangsungList = PaketPengadaan::with(['vendor', 'permohonan'])
            ->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
            ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
            ->whereDoesntHave('penerimaanBarang')
            ->get();

        // memuat paket yang ditahan pada status tidak_sesuai (termasuk data lama pending) agar dapat langsung diubah menjadi terima saat barang sudah sesuai.
        $antreanTidakSesuai = PenerimaanBarang::with(['kontrak', 'paket.vendor', 'fotoDokumentasi', 'user'])
            ->whereIn('status_fisik', [PenerimaanBarang::STATUS_TIDAK_SESUAI, PenerimaanBarang::STATUS_PENDING])
            ->latest('waktu_selesai_inspeksi')
            ->get();

        // memuat hasil pemeriksaan fisik dari pemegang izin penerimaan.bast_create yang masih menunggu pengesahan penerimaan.bast_sign.
        $antreanPengesahanBast = PenerimaanBarang::with(['kontrak', 'paket.vendor', 'fotoDokumentasi', 'user'])
            ->where('status_fisik', PenerimaanBarang::STATUS_MENUNGGU_BAST)
            ->latest('waktu_selesai_inspeksi')
            ->get();

        $bastList = PenerimaanBarang::with(['kontrak', 'paket.vendor', 'fotoDokumentasi', 'user'])
            ->latest()
            ->paginate(15);

        // menghitung statistik KPI hanya dari BAST yang sudah dinyatakan terima agar baris tidak_sesuai tidak terhitung sebagai serah terima terbit.
        $statusSah = [PenerimaanBarang::STATUS_TERIMA, PenerimaanBarang::STATUS_DITERIMA_LENGKAP, 'sesuai'];
        $stats = [
            'total_bast_terbit' => PenerimaanBarang::whereIn('status_fisik', $statusSah)
                ->whereNotNull('ttd_digital_bast')
                ->count(),
            'belanja_modal' => PenerimaanBarang::whereIn('status_fisik', $statusSah)
                ->where('kategori_belanja', PenerimaanBarang::KATEGORI_BELANJA_MODAL)
                ->count(),
            'belanja_barang' => PenerimaanBarang::whereIn('status_fisik', $statusSah)
                ->where('kategori_belanja', PenerimaanBarang::KATEGORI_BELANJA_BARANG)
                ->count(),
            'paket_perlu_tindakan' => $kontrakList->count()
                + $belanjaLangsungList->count()
                + $antreanTidakSesuai->count()
                + $antreanPengesahanBast->count(),
        ];

        return compact('kontrakList', 'belanjaLangsungList', 'antreanTidakSesuai', 'antreanPengesahanBast', 'bastList', 'stats');
    }
}
