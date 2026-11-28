<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller KontrakSPKController yang mengatur reviu dokumen PP, pemantauan PP, persetujuan dokumen PPK, dan unggah dokumen kontrak > Rp50jt melalui layanan domain Kontrak.
 */

namespace App\Http\Controllers;

use App\Services\Kontrak\ProcessReviuDokumenService;
use App\Services\Kontrak\QueryKontrakAndReviuService;
use App\Services\Kontrak\StoreKontrakSpkService;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Kontrak/SPK, Reviu PP, & Persetujuan PPK (KontrakSPKController)
 *
 * Menjadi titik masuk HTTP ringkas untuk rute `/kontrak-spk`, `/monitor-pp`, dan `/reviu-pengadaan/ppk`
 * serta mendelegasikan logika query dan mutasi kontrak/reviu ke `App\Services\Kontrak`.
 *
 * Parameter konstruktor: Layanan notifikasi dan tiga layanan domain Kontrak/Reviu.
 * Nilai kembali         : View halaman kontrak/reviu/monitoring atau RedirectResponse keputusan.
 *
 * Contoh pemanggilan:
 * `Route::post('/kontrak-spk', [KontrakSPKController::class, 'storeKontrak'])->middleware('role:spk.create');`
 */
class KontrakSPKController extends Controller
{
    /**
     * Menyuntikkan layanan notifikasi dan layanan domain kontrak/reviu melalui DI Laravel.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @param  QueryKontrakAndReviuService  $queryService  Penyusun dataset terisolasi RBAC untuk kontrak, monitoring PP, dan PPK.
     * @param  StoreKontrakSpkService  $storeKontrakService  Pelaksana penerbitan kontrak tunggal > Rp50jt dan efisiensi MAK.
     * @param  ProcessReviuDokumenService  $reviuService  Pelaksana reviu dokumen PP serta keputusan dokumen PPK.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(KontrakSPKController::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public QueryKontrakAndReviuService $queryService,
        public StoreKontrakSpkService $storeKontrakService,
        public ProcessReviuDokumenService $reviuService
    ) {}

    /**
     * Menampilkan daftar kontrak terbit, antrean paket > Rp50 juta siap kontrak, dan antrean reviu PP/PPK.
     *
     * @param  Request  $request  Query pencarian `q`/`search` serta filter `status_spk`.
     * @return View Tampilan Blade `kontrak.index`.
     *
     * Contoh pemanggilan:
     * `GET /kontrak-spk?status_spk=aktif`
     */
    public function kontrakIndex(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission(['spk.create', 'reviu.pp', 'reviu.ppk', 'pp.monitoring_aktivitas'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk membuka halaman Kontrak Kerja & Tinjauan Dokumen.');
        }

        return view('kontrak.index', $this->queryService->kontrakIndexData($request, $user));
    }

    /**
     * Menyediakan metode alias `index` yang meneruskan langsung ke `kontrakIndex`.
     *
     * @param  Request  $request  Objek request beserta parameter pencarian dan filter.
     * @return View Tampilan Blade `kontrak.index`.
     *
     * Contoh pemanggilan:
     * `$controller->index($request);`
     */
    public function index(Request $request): View
    {
        return $this->kontrakIndex($request);
    }

    /**
     * Menyajikan dashboard pemantauan aktivitas Pejabat Pengadaan (PP) khusus jalur Rp50jt-200jt lengkap dengan KPI.
     *
     * @param  Request  $request  Filter `keyword`/`q` dan `status` paket.
     * @return View Tampilan Blade `pp.monitoring`.
     *
     * Contoh pemanggilan:
     * `GET /monitor-pp?status=menunggu_approval_ppk`
     */
    public function monitorPpIndex(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('pp.monitoring_aktivitas')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memantau aktivitas Pejabat Pengadaan.');
        }

        return view('pp.monitoring', $this->queryService->monitorPpData($request, $user));
    }

    /**
     * Mengunggah tepat satu dokumen perikatan (SPK / Surat Pesanan / Surat Kontrak) untuk paket > Rp50 juta.
     *
     * @param  Request  $request  Payload vendor, nilai kontrak akhir, tanggal, sifat kontrak, dan berkas PDF.
     * @return RedirectResponse Redirect ke `kontrak.index` setelah efisiensi MAK dan reminder diproses.
     *
     * Contoh pemanggilan:
     * `POST /kontrak-spk`
     */
    public function storeKontrak(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('spk.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin menerbitkan dokumen kontrak.');
        }

        return $this->storeKontrakService->handle($request, $user);
    }

    /**
     * Menyediakan metode alias `store` yang meneruskan langsung ke `storeKontrak`.
     *
     * @param  Request  $request  Payload pengunggahan dokumen perikatan.
     * @return RedirectResponse Hasil redirect dari `storeKontrak`.
     *
     * Contoh pemanggilan:
     * `$controller->store($request);`
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->storeKontrak($request);
    }

    /**
     * Memproses hasil reviu dokumen dari PP atau keputusan final PPK sambil menegakkan wewenang masing-masing.
     *
     * @param  Request  $request  Payload `nomor_paket`, `status_reviu`, dan `catatan_perbaikan`.
     * @return RedirectResponse Redirect ke `kontrak.index` dengan status baru paket.
     *
     * Contoh pemanggilan:
     * `POST /kontrak-spk/reviu`
     */
    public function storeReviuWeb(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission(['reviu.pp', 'reviu.ppk'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk menelaah atau menyetujui dokumen pengadaan.');
        }

        return $this->reviuService->storeReviu($request, $user);
    }

    /**
     * Menampilkan halaman khusus PPK untuk meninjau dan menyetujui dokumen paket pengadaan.
     *
     * @param  Request  $request  Memeriksa izin `reviu.ppk` dan menyaring paket milik PPK terkait.
     * @return View Tampilan Blade `ppk.persetujuan-dokumen`.
     *
     * Contoh pemanggilan:
     * `GET /reviu-pengadaan/ppk`
     */
    public function persetujuanDokumenPpkIndex(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('reviu.ppk')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses persetujuan dokumen pengadaan.');
        }

        return view('ppk.persetujuan-dokumen', $this->queryService->persetujuanDokumenPpkData($user));
    }

    /**
     * Memproses keputusan PPK (menyetujui dokumen ke PPBJ atau menolak dengan alasan wajib).
     *
     * @param  Request  $request  Payload `nomor_paket`, `keputusan` (`disetujui`/`ditolak`), dan `catatan_alasan`.
     * @return RedirectResponse Redirect ke `ppk.persetujuan-dokumen.index`.
     *
     * Contoh pemanggilan:
     * `POST /reviu-pengadaan/ppk/keputusan`
     */
    public function keputusanDokumenPpk(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('reviu.ppk')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses persetujuan dokumen pengadaan.');
        }

        return $this->reviuService->decidePpkDocument($request, $user);
    }
}
