<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller PembayaranController yang mengatur halaman antrean tagihan, pengajuan bayar, disposisi memo paralel, penerbitan SPP, dan pencairan SP2D melalui layanan domain Pembayaran.
 */

namespace App\Http\Controllers;

use App\Services\Pembayaran\ProcessPembayaranFlowService;
use App\Services\Pembayaran\QueryPembayaranQueuesService;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Manajemen Tagihan & Pencairan Pembayaran (PembayaranController)
 *
 * Menyediakan titik masuk HTTP yang ringkas untuk grup rute `/pembayaran/*` dan mendelegasikan kueri antrean
 * maupun pemrosesan alur pembayaran ke `App\Services\Pembayaran`.
 *
 * Parameter konstruktor: Layanan notifikasi dan dua layanan domain Pembayaran.
 * Nilai kembali         : View `pembayaran.index` atau RedirectResponse status transaksi.
 *
 * Contoh pemanggilan:
 * `Route::post('/pembayaran/terbitkan-spp', [PembayaranController::class, 'terbitkanSppWeb']);`
 */
class PembayaranController extends Controller
{
    /**
     * Menyuntikkan layanan notifikasi dan layanan domain pembayaran melalui DI Laravel.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @param  QueryPembayaranQueuesService  $queryService  Penyusun seluruh antrean pembayaran lintas peran.
     * @param  ProcessPembayaranFlowService  $flowService  Pelaksana pengajuan, revisi, ACC memo, SPP, dan SP2D.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(PembayaranController::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public QueryPembayaranQueuesService $queryService,
        public ProcessPembayaranFlowService $flowService
    ) {}

    /**
     * Menampilkan seluruh antrean pembayaran (siap bayar pasca-BAST, memo menunggu ACC, siap terbit SPP, siap cair SP2D, ditolak, dan lunas).
     *
     * @param  Request  $request  Request halaman pembayaran yang disaring sesuai izin RBAC pengguna aktif.
     * @return View Tampilan Blade `pembayaran.index`.
     *
     * Contoh pemanggilan:
     * `GET /pembayaran`
     */
    public function pembayaranIndex(Request $request): View
    {
        return view('pembayaran.index', $this->queryService->indexViewData(Auth::user()));
    }

    /**
     * Menyediakan metode alias `index` yang meneruskan langsung ke `pembayaranIndex`.
     *
     * @param  Request  $request  Objek request halaman pembayaran.
     * @return View Tampilan Blade `pembayaran.index`.
     *
     * Contoh pemanggilan:
     * `$controller->index($request);`
     */
    public function index(Request $request): View
    {
        return $this->pembayaranIndex($request);
    }

    /**
     * Memproses pengajuan berkas pembayaran termin oleh PPBJ setelah BAST terbit.
     *
     * @param  Request  $request  Payload pengajuan pembayaran, nomor kwitansi, berkas invoice, dan penunjang.
     * @return RedirectResponse Redirect ke `pembayaran.index` dengan status tagihan `reviu_memo`.
     *
     * Contoh pemanggilan:
     * `POST /pembayaran/pengajuan`
     */
    public function storePengajuanBayarWeb(Request $request): RedirectResponse
    {
        return $this->flowService->storePengajuan($request, Auth::user());
    }

    /**
     * Memproses perbaikan berkas tagihan oleh PPBJ dan hanya mereset memo yang sebelumnya ditolak.
     *
     * @param  Request  $request  Payload unggahan ulang berkas dan catatan perbaikan.
     * @param  string  $nomorPembayaran  Nomor tagihan sasaran perbaikan.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah status kembali ke `reviu_memo`.
     *
     * Contoh pemanggilan:
     * `PUT /pembayaran/{nomor_pembayaran}`
     */
    public function pembayaranUpdate(Request $request, string $nomorPembayaran): RedirectResponse
    {
        return $this->flowService->updateBerkasDitolak($request, $nomorPembayaran, Auth::user());
    }

    /**
     * Menyediakan metode alias `update` yang meneruskan langsung ke `pembayaranUpdate`.
     *
     * @param  Request  $request  Objek request perbaikan berkas tagihan.
     * @param  string  $nomorPembayaran  Nomor pembayaran target perbaikan.
     * @return RedirectResponse Hasil redirect dari `pembayaranUpdate`.
     *
     * Contoh pemanggilan:
     * `$controller->update($request, $nomorPembayaran);`
     */
    public function update(Request $request, string $nomorPembayaran): RedirectResponse
    {
        return $this->pembayaranUpdate($request, $nomorPembayaran);
    }

    /**
     * Memproses persetujuan atau penolakan memo bayar oleh Wadir 2 atau PPK.
     *
     * @param  Request  $request  Payload `id_memo_bayar`, `status_memo`, `nomor_memo`, `file_memo`, dan `catatan_memo`.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah memperbarui status memo dan tagihan induknya.
     *
     * Contoh pemanggilan:
     * `POST /pembayaran/memo/approve`
     */
    public function approveMemoBayarWeb(Request $request): RedirectResponse
    {
        return $this->flowService->approveMemoBayar($request, Auth::user());
    }

    /**
     * Menerbitkan Surat Perintah Pembayaran (SPP) oleh PPBJ setelah seluruh memo bayar disetujui.
     *
     * @param  Request  $request  Payload `nomor_pembayaran`, `file_spp`, legalitas vendor opsional, dan catatan akhir.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah status tagihan menjadi `perintah_bayar`.
     *
     * Contoh pemanggilan:
     * `POST /pembayaran/terbitkan-spp`
     */
    public function terbitkanSppWeb(Request $request): RedirectResponse
    {
        return $this->flowService->terbitkanSpp($request, Auth::user());
    }

    /**
     * Mencatat transaksi pencairan dana SP2D oleh Bagian Keuangan sambil mencegah pencairan ganda.
     *
     * @param  Request  $request  Payload nomor pembayaran, nomor transaksi bank unik, tanggal/nominal cair, bank, dan bukti transfer.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah seluruh siklus pengadaan ditandai selesai.
     *
     * Contoh pemanggilan:
     * `POST /pembayaran`
     */
    public function storePembayaran(Request $request): RedirectResponse
    {
        return $this->flowService->storePencairanSp2d($request, Auth::user());
    }

    /**
     * Menyediakan metode alias `store` yang meneruskan langsung ke `storePembayaran`.
     *
     * @param  Request  $request  Payload pencairan dana SP2D.
     * @return RedirectResponse Hasil redirect dari `storePembayaran`.
     *
     * Contoh pemanggilan:
     * `$controller->store($request);`
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->storePembayaran($request);
    }
}
