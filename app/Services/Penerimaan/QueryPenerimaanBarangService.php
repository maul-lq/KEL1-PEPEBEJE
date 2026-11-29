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
     * Mengumpulkan daftar kontrak siap periksa, paket belanja langsung siap periksa, antrean pengesahan BAST, dan daftar BAST.
     *
     * @return array<string, mixed> Array berisi `kontrakList`, `belanjaLangsungList`, `antreanPengesahanBast`, dan `bastList`.
     *
     * Contoh pemanggilan:
     * `return view('penerimaan.index', $queryService->indexViewData());`
     */
    public function indexViewData(): array
    {
        $kontrakList = KontrakSPK::with(['paket.vendor'])
            ->whereIn('status_spk', ['aktif', 'terbit'])
            ->whereDoesntHave('paket.penerimaanBarang')
            ->get();

        // memuat paket Belanja Langsung <= Rp 50 juta yang sudah memiliki kwitansi karena serah terima fisik tetap dilakukan di Perlengkapan.
        $belanjaLangsungList = PaketPengadaan::with(['vendor', 'permohonan'])
            ->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
            ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
            ->whereDoesntHave('penerimaanBarang')
            ->get();

        // memuat hasil pemeriksaan fisik dari pemegang izin penerimaan.bast_create yang masih menunggu pengesahan penerimaan.bast_sign.
        $antreanPengesahanBast = PenerimaanBarang::with(['kontrak', 'paket.vendor', 'fotoDokumentasi', 'user'])
            ->where('status_fisik', PenerimaanBarang::STATUS_MENUNGGU_BAST)
            ->latest('waktu_selesai_inspeksi')
            ->get();

        $bastList = PenerimaanBarang::with(['kontrak', 'paket.vendor', 'fotoDokumentasi', 'user'])
            ->latest()
            ->paginate(15);

        return compact('kontrakList', 'belanjaLangsungList', 'antreanPengesahanBast', 'bastList');
    }
}
