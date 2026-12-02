<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller PenerimaanBarangController yang mendelegasikan kueri antrean, pemeriksaan fisik (`penerimaan.bast_create`), dan pengesahan BAST (`penerimaan.bast_sign`) ke layanan domain Penerimaan.
 */

namespace App\Http\Controllers;

use App\Services\Penerimaan\ProcessPenerimaanBastService;
use App\Services\Penerimaan\QueryPenerimaanBarangService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Penerimaan Fisik & BAST (PenerimaanBarangController)
 *
 * Menyediakan lapisan gerbang otorisasi RBAC untuk tiga izin modul Penerimaan (`penerimaan.view`,
 * `penerimaan.bast_create`, `penerimaan.bast_sign`) serta mendelegasikan proses bisnis ke `App\Services\Penerimaan`.
 *
 * Parameter konstruktor: `QueryPenerimaanBarangService` dan `ProcessPenerimaanBastService`.
 * Nilai kembali         : View `penerimaan.index` atau `RedirectResponse` hasil penyimpanan.
 *
 * Contoh pemanggilan:
 * `Route::post('/penerimaan-barang', [PenerimaanBarangController::class, 'storePenerimaan'])->middleware('role:penerimaan.bast_create');`
 */
class PenerimaanBarangController extends Controller
{
    /**
     * Menyuntikkan layanan kueri dan pemrosesan BAST modul Penerimaan Barang.
     *
     * @param  QueryPenerimaanBarangService  $queryService  Penyusun daftar siap periksa, antrean pengesahan, dan BAST.
     * @param  ProcessPenerimaanBastService  $processService  Pelaksana pemeriksaan fisik dan pengesahan BAST.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(PenerimaanBarangController::class);`
     */
    public function __construct(
        public QueryPenerimaanBarangService $queryService,
        public ProcessPenerimaanBastService $processService
    ) {}

    /**
     * Menampilkan halaman penerimaan barang sesuai cakupan izin baca, periksa fisik, maupun pengesahan BAST.
     *
     * @return View Tampilan Blade `penerimaan.index`.
     *
     * Contoh pemanggilan:
     * `GET /penerimaan-barang`
     */
    public function penerimaanIndex(): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin membuka halaman penerimaan barang.');
        }

        return view('penerimaan.index', $this->queryService->indexViewData());
    }

    /**
     * Menyediakan metode alias `index` yang meneruskan langsung ke `penerimaanIndex`.
     *
     * @return View Tampilan Blade `penerimaan.index`.
     *
     * Contoh pemanggilan:
     * `$controller->index();`
     */
    public function index(): View
    {
        return $this->penerimaanIndex();
    }

    /**
     * Memproses penyimpanan pemeriksaan fisik barang oleh pemegang izin `penerimaan.bast_create` (sekaligus BAST bila memegang `penerimaan.bast_sign`).
     *
     * @param  Request  $request  Payload pemeriksaan fisik, foto dokumentasi, dan jenis belanja.
     * @return RedirectResponse Redirect kembali ke `penerimaan.index`.
     *
     * Contoh pemanggilan:
     * `POST /penerimaan-barang`
     */
    public function storePenerimaan(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('penerimaan.bast_create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memeriksa fisik barang dan mengunggah dokumentasi.');
        }

        return $this->processService->storeInspeksiOrBast($request, $user);
    }

    /**
     * Menyediakan metode alias `store` yang meneruskan langsung ke `storePenerimaan`.
     *
     * @param  Request  $request  Objek request penyimpanan pemeriksaan.
     * @return RedirectResponse Hasil redirect dari `storePenerimaan`.
     *
     * Contoh pemanggilan:
     * `$controller->store($request);`
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->storePenerimaan($request);
    }

    /**
     * Mengesahkan dan menerbitkan tanda tangan digital BAST oleh pemegang izin `penerimaan.bast_sign`.
     *
     * @param  Request  $request  Payload opsional berkas BAST bertanda tangan dan catatan.
     * @param  int  $id  ID baris penerimaan barang (`id_penerimaan`) yang menunggu pengesahan.
     * @return RedirectResponse Redirect kembali ke `penerimaan.index`.
     *
     * Contoh pemanggilan:
     * `POST /penerimaan-barang/{id}/sign`
     */
    public function signBastWeb(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('penerimaan.bast_sign')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin menerbitkan Berita Acara Serah Terima (BAST).');
        }

        return $this->processService->signBast($request, $id, $user);
    }

    /**
     * Memperbarui status pemeriksaan `tidak_sesuai` menjadi `terima` (atau `menunggu_bast`) setelah barang pengganti dinyatakan sesuai.
     *
     * @param  Request  $request  Payload opsional tanggal terima, foto barang pengganti, berkas BAST, dan catatan pemeriksaan.
     * @param  int  $id  ID baris penerimaan barang (`id_penerimaan`) yang sedang ditahan pada status tidak sesuai.
     * @return RedirectResponse Redirect kembali ke `penerimaan.index`.
     *
     * Contoh pemanggilan:
     * `POST /penerimaan-barang/{id}/terima`
     */
    public function resolveTidakSesuaiWeb(Request $request, int $id): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('penerimaan.bast_create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memperbarui hasil pemeriksaan barang.');
        }

        return $this->processService->resolveTidakSesuai($request, $id, $user);
    }
}
