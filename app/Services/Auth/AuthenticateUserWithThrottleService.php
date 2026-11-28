<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani autentikasi multi-identitas (username/email/NIP), RateLimiter brute-force, verifikasi status akun, dan logout sesi.
 */

namespace App\Services\Auth;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

/**
 * Layanan Autentikasi Sesi & Proteksi Brute-Force
 *
 * Memproses pencocokan kredensial username/email/NIP case-insensitive pada PostgreSQL dan SQLite,
 * menegakkan pembatas percobaan login, memblokir akun pending/ditolak/nonaktif, dan membersihkan sesi saat keluar.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : `RedirectResponse` ke tujuan setelah login/logout atau kembali dengan pesan kesalahan/peringatan.
 *
 * Contoh pemanggilan:
 * `return app(AuthenticateUserWithThrottleService::class)->login($request);`
 */
class AuthenticateUserWithThrottleService
{
    /**
     * Memverifikasi kredensial multi-identitas dengan RateLimiter dan memeriksa status persetujuan akun.
     *
     * @param  Request  $request  Request login yang memuat `login`, `password`, dan opsional `remember`.
     * @return RedirectResponse Redirect ke dashboard bila berhasil atau kembali dengan pesan gagal.
     *
     * Contoh pemanggilan:
     * `return $authService->login($request);`
     */
    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'login' => ['required', 'string'],
            'password' => ['required', 'string'],
        ], [
            'login.required' => 'Email, username, atau NIP wajib diisi.',
            'password.required' => 'Password wajib diisi.',
        ]);

        $loginInput = $credentials['login'];
        // menggabungkan loginInput + IP sebagai kunci throttle agar satu IP tidak bisa menebak sandi satu akun maupun banyak akun berulang kali.
        $throttleKey = Str::transliterate(Str::lower($loginInput).'|'.$request->ip());

        if (RateLimiter::tooManyAttempts($throttleKey, 5)) {
            $seconds = RateLimiter::availableIn($throttleKey);

            return back()->withErrors([
                'login' => "Terlalu banyak percobaan login gagal. Silakan coba kembali dalam {$seconds} detik.",
            ])->onlyInput('login');
        }

        $normalizedLogin = Str::lower(trim((string) $loginInput));

        // mencocokkan username dan email tanpa memedulikan kapitalisasi huruf pada PostgreSQL yang peka huruf besar/kecil.
        $user = User::whereRaw('LOWER(username) = ?', [$normalizedLogin])
            ->orWhereRaw('LOWER(email) = ?', [$normalizedLogin])
            ->orWhere('nip', trim((string) $loginInput))
            ->first();

        if ($user && Hash::check($credentials['password'], $user->password)) {
            // memvalidasi status registrasi dan keaktifan sebelum membuat sesi agar akun tertunda/tertolak tidak bisa masuk.
            if ($user->status_registrasi === User::STATUS_REGISTRASI_MENUNGGU) {
                return back()->with(
                    'warning',
                    'Pendaftaran akun Anda sedang menunggu verifikasi dan persetujuan dari Administrator.'
                )->onlyInput('login');
            }

            if ($user->status_registrasi === User::STATUS_REGISTRASI_DITOLAK) {
                $alasan = $user->alasan_penolakan ? " Alasan: {$user->alasan_penolakan}" : '';

                return back()->withErrors([
                    'login' => "Pendaftaran akun Anda ditolak oleh Administrator.{$alasan}",
                ])->onlyInput('login');
            }

            if (! $user->status_aktif) {
                return back()->withErrors([
                    'login' => 'Akun Anda sedang dinonaktifkan oleh Administrator.',
                ])->onlyInput('login');
            }

            RateLimiter::clear($throttleKey);

            Auth::login($user, $request->filled('remember'));
            // meregenerasi ID sesi untuk menangkal Session Fixation serta mencatat timestamp awal timer idle timeout 15 menit.
            $request->session()->regenerate();
            $request->session()->put('last_activity', time());
            $request->session()->put('verified_active_user_id', $user->id_user);

            $user->loadMissing('roleEntity');
            $roleLabel = $user->roleEntity?->label ?? 'Pengguna';

            return redirect()->intended(route('dashboard'))->with(
                'success',
                "Selamat datang kembali, {$user->nama}! Masuk sebagai {$roleLabel}."
            );
        }

        // menambahkan hit kegagalan berdurasi 60 detik hanya jika password/identitas tidak cocok.
        RateLimiter::hit($throttleKey, 60);

        return back()->withErrors([
            'login' => 'Kombinasi Username/NIP/Email dan password tidak sesuai.',
        ])->onlyInput('login');
    }

    /**
     * Mengakhiri sesi aktif pengguna, menginvalidasi data sesi, dan meregenerasi token CSRF.
     *
     * @param  Request  $request  Request logout dari pengguna terautentikasi.
     * @return RedirectResponse Redirect ke halaman login dengan pesan konfirmasi keluar.
     *
     * Contoh pemanggilan:
     * `return $authService->logout($request);`
     */
    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('success', 'Anda telah berhasil keluar (logout).');
    }
}
