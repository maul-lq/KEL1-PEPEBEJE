<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller AuthController yang mengatur rute tamu (login, registrasi, lupa/reset kata sandi) serta logout melalui layanan domain Auth.
 */

namespace App\Http\Controllers;

use App\Models\Unit;
use App\Services\Auth\AuthenticateUserWithThrottleService;
use App\Services\Auth\PasswordRecoveryResetService;
use App\Services\Auth\RegisterUserAccountService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Controller Autentikasi & Registrasi Pengguna (AuthController)
 *
 * Menyajikan titik masuk HTTP ringkas untuk formulir tamu dan mendelegasikan registrasi,
 * autentikasi multi-identitas dengan RateLimiter, logout, serta pemulihan sandi ke `App\Services\Auth`.
 *
 * Parameter konstruktor: Layanan registrasi, autentikasi/throttle, dan pemulihan kata sandi.
 * Nilai kembali         : Instance controller yang dipetakan ke rute autentikasi dan `/logout`.
 *
 * Contoh pemanggilan:
 * `Route::post('/login', [AuthController::class, 'login']);`
 */
class AuthController extends Controller
{
    /**
     * Menyuntikkan tiga layanan autentikasi lokal melalui DI Laravel.
     *
     * @param  RegisterUserAccountService  $registerService  Pengelola validasi dan penyimpanan registrasi akun baru.
     * @param  AuthenticateUserWithThrottleService  $authService  Pengelola login multi-identitas dan pembersihan sesi keluar.
     * @param  PasswordRecoveryResetService  $passwordService  Pengelola tautan lupa password dan reset token.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(AuthController::class);`
     */
    public function __construct(
        public RegisterUserAccountService $registerService,
        public AuthenticateUserWithThrottleService $authService,
        public PasswordRecoveryResetService $passwordService
    ) {}

    /**
     * Merender halaman formulir login resmi SIM-PBJ untuk pengunjung yang belum terautentikasi.
     *
     * @return View Mengembalikan tampilan Blade `auth.login`.
     *
     * Contoh pemanggilan:
     * `GET /login`
     */
    public function showLoginForm(): View
    {
        return view('auth.login');
    }

    /**
     * Menampilkan formulir pendaftaran pegawai baru beserta daftar master unit kerja PNJ.
     *
     * @return View Mengembalikan tampilan Blade `auth.register` dengan variabel `$units`.
     *
     * Contoh pemanggilan:
     * `GET /register`
     */
    public function showRegistrationForm(): View
    {
        // mengurutkan master unit berdasarkan kode_unit agar daftar dropdown pada formulir registrasi tampil konsisten.
        $units = Unit::orderBy('kode_unit')->get();

        return view('auth.register', compact('units'));
    }

    /**
     * Memproses pendaftaran akun baru dalam status menunggu persetujuan Admin melalui RegisterUserAccountService.
     *
     * @param  Request  $request  Input formulir registrasi pegawai PNJ.
     * @return RedirectResponse Mengarahkan pengguna ke halaman login dengan pesan menunggu verifikasi Admin.
     *
     * Contoh pemanggilan:
     * `POST /register`
     */
    public function register(Request $request): RedirectResponse
    {
        $this->registerService->handle($request);

        return redirect()->route('login')->with(
            'success',
            'Pendaftaran akun berhasil diajukan! Akun Anda menunggu verifikasi dan persetujuan Administrator sebelum dapat digunakan.'
        );
    }

    /**
     * Memverifikasi kredensial multi-identitas dan RateLimiter melalui AuthenticateUserWithThrottleService.
     *
     * @param  Request  $request  Membaca input `login`, `password`, dan flag `remember`.
     * @return RedirectResponse Redirect ke halaman tujuan/dashboard bila lolos atau kembali dengan error spesifik.
     *
     * Contoh pemanggilan:
     * `POST /login`
     */
    public function login(Request $request): RedirectResponse
    {
        return $this->authService->login($request);
    }

    /**
     * Mengakhiri sesi pengguna yang sedang login dan meregenerasi CSRF token.
     *
     * @param  Request  $request  Request logout POST terproteksi CSRF dari pengguna aktif.
     * @return RedirectResponse Redirect ke halaman login dengan pesan konfirmasi keluar.
     *
     * Contoh pemanggilan:
     * `POST /logout`
     */
    public function logout(Request $request): RedirectResponse
    {
        return $this->authService->logout($request);
    }

    /**
     * Menampilkan formulir permintaan tautan pengaturan ulang kata sandi untuk pengunjung tamu.
     *
     * @return View Mengembalikan tampilan Blade `auth.forgot-password`.
     *
     * Contoh pemanggilan:
     * `GET /forgot-password`
     */
    public function showForgotPasswordForm(): View
    {
        return view('auth.forgot-password');
    }

    /**
     * Memproses permintaan tautan reset kata sandi untuk akun aktif terverifikasi.
     *
     * @param  Request  $request  Request berisi alamat email pemohon.
     * @return RedirectResponse|JsonResponse Redirect atau JSON status sesuai header `Accept`.
     *
     * Contoh pemanggilan:
     * `POST /forgot-password`
     */
    public function sendResetLinkEmail(Request $request): RedirectResponse|JsonResponse
    {
        return $this->passwordService->sendResetLink($request);
    }

    /**
     * Menampilkan formulir penetapan kata sandi baru berdasarkan token pemulihan dan email dari tautan email.
     *
     * @param  Request  $request  Membaca parameter query `email`.
     * @param  string  $token  Token reset kata sandi dari parameter rute.
     * @return View Mengembalikan tampilan Blade `auth.reset-password`.
     *
     * Contoh pemanggilan:
     * `GET /reset-password/{token}?email=nama@pnj.ac.id`
     */
    public function showResetPasswordForm(Request $request, string $token): View
    {
        return view('auth.reset-password', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
        ]);
    }

    /**
     * Memvalidasi token, memperbarui kata sandi akun, menghapus sesi lama, dan mencatat jejak audit.
     *
     * @param  Request  $request  Memvalidasi `token`, `email`, serta `password` terkonfirmasi.
     * @return RedirectResponse|JsonResponse Redirect ke login atau JSON hasil pengaturan ulang kata sandi.
     *
     * Contoh pemanggilan:
     * `POST /reset-password`
     */
    public function resetPassword(Request $request): RedirectResponse|JsonResponse
    {
        return $this->passwordService->resetPassword($request);
    }
}
