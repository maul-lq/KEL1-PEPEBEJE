<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller HomeController yang mengatur dashboard multi-modul berbasis RBAC, profil pengguna, pengunduh PDF resmi, dan health check sistem.
 */

namespace App\Http\Controllers;

use App\Services\Dashboard\BuildDashboardModularData;
use App\Services\DokumenPdf\AuthorizeAndStreamPdfService;
use App\Services\PengadaanNotificationService;
use App\Services\Profil\ManageUserProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Dashboard & Layanan Profil Utama (HomeController)
 *
 * Merampingkan HomeController menjadi gerbang HTTP tipis yang mendelegasikan penyusunan modul dashboard,
 * otorisasi unduhan PDF, pengelolaan profil, dan pemantauan kesehatan sistem ke layanan domain masing-masing.
 *
 * Parameter konstruktor: Layanan notifikasi pengadaan, penyusun modul dashboard, streamer PDF, dan pengelola profil.
 * Nilai kembali         : Instance controller yang melayani `/dashboard`, `/profil`, `/dokumen-pdf`, dan `/health`.
 *
 * Contoh pemanggilan:
 * `Route::get('/dashboard', [HomeController::class, 'index'])->name('dashboard');`
 */
class HomeController extends Controller
{
    /**
     * Menyuntikkan dependensi layanan domain dashboard, dokumen PDF, profil, dan notifikasi melalui DI Laravel.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan notifikasi terpadu.
     * @param  BuildDashboardModularData  $dashboardDataService  Penyusun statistik dan modul dashboard kumulatif.
     * @param  AuthorizeAndStreamPdfService  $pdfStreamService  Otorisator dan penghasil aliran biner PDF resmi.
     * @param  ManageUserProfileService  $profileService  Pengelola biodata profil, foto, pengingat email, dan health check.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$home = app(HomeController::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public BuildDashboardModularData $dashboardDataService,
        public AuthorizeAndStreamPdfService $pdfStreamService,
        public ManageUserProfileService $profileService
    ) {}

    /**
     * Menyiapkan statistik sistem, daftar permohonan/paket terbaru, notifikasi aktif, dan modul dashboard RBAC.
     *
     * @return View Mengembalikan tampilan Blade `dashboard.index` lengkap dengan `$roleData` komposisi modul aktif.
     *
     * Contoh pemanggilan:
     * `GET /dashboard`
     */
    public function index(): View
    {
        return view('dashboard.index', $this->dashboardDataService->prepareViewData(Auth::user()));
    }

    /**
     * Menghasilkan aliran biner PDF ringkas sesuai kategori dokumen setelah otorisasi per jenis terpenuhi.
     *
     * @param  Request  $request  Request unduhan dokumen PDF resmi.
     * @param  string  $jenis  Kategori dokumen (`permohonan`, `paket`, `spk`, `bast`, atau `transfer`).
     * @param  string  $id  Nomor referensi dokumen target.
     * @return Response Mengembalikan respons HTTP biner `application/pdf` siap unduh.
     *
     * Contoh pemanggilan:
     * `GET /dokumen-pdf/bast/BAST-001`
     */
    public function unduhDokumenPdf(Request $request, string $jenis, string $id): Response
    {
        return $this->pdfStreamService->stream(Auth::user(), $jenis, $id);
    }

    /**
     * Menampilkan halaman profil pengguna aktif beserta relasi unit kerjanya.
     *
     * @return View Mengembalikan view `profile.index` dengan data `$user`.
     *
     * Contoh pemanggilan:
     * `GET /profil`
     */
    public function profileIndex(): View
    {
        $user = Auth::user();
        if ($user) {
            $user->load('unit');
        }

        return view('profile.index', compact('user'));
    }

    /**
     * Memvalidasi dan menyimpan perubahan profil pengguna aktif termasuk unggah atau penghapusan foto profil.
     *
     * @param  Request  $request  Memvalidasi biodata dan berkas foto profil maksimal 2 MB.
     * @return RedirectResponse Mengembalikan redirect kembali dengan pesan sukses pembaruan profil.
     *
     * Contoh pemanggilan:
     * `PUT /profil`
     */
    public function profileUpdate(Request $request): RedirectResponse
    {
        return $this->profileService->updateProfile($request, Auth::user());
    }

    /**
     * Menyimpan preferensi pengguna untuk mengaktifkan atau menjeda pengiriman pengingat melalui email.
     *
     * @param  Request  $request  Memvalidasi flag boolean `enabled`.
     * @return JsonResponse|RedirectResponse Mengembalikan JSON untuk toggle AJAX atau redirect kembali untuk submit standar.
     *
     * Contoh pemanggilan:
     * `POST /profil/reminder-email`
     */
    public function updateReminderEmail(Request $request): JsonResponse|RedirectResponse
    {
        return $this->profileService->updateReminderEmail($request, Auth::user());
    }

    /**
     * Mengecek konektivitas database dan keterbacaan disk public untuk pemantauan ketersediaan layanan.
     *
     * @return JsonResponse Mengembalikan JSON status kesehatan (`healthy` atau `unhealthy`).
     *
     * Contoh pemanggilan:
     * `GET /health`
     */
    public function healthCheck(): JsonResponse
    {
        return $this->profileService->checkHealth();
    }
}
