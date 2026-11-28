<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani permintaan tautan reset kata sandi berbasis RateLimiter serta pembaruan kata sandi dan pencabutan sesi lama.
 */

namespace App\Services\Auth;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Layanan Pemulihan & Reset Kata Sandi Pengguna
 *
 * Memproses pengiriman tautan reset password (dengan pemeriksaan status registrasi dan bersih-bersih token bila SMTP gagal)
 * serta memvalidasi token untuk merotasi password, remember_token, dan menghapus seluruh sesi database lama.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : `RedirectResponse|JsonResponse` sesuai header `Accept` klien.
 *
 * Contoh pemanggilan:
 * `return app(PasswordRecoveryResetService::class)->sendResetLink($request);`
 */
class PasswordRecoveryResetService
{
    /**
     * Mengirim tautan reset kata sandi untuk akun aktif terverifikasi dan mengembalikan status informatif untuk akun non-aktif.
     *
     * @param  Request  $request  Request yang memuat input `email`.
     * @return RedirectResponse|JsonResponse Respons JSON atau redirect ke formulir lupa kata sandi.
     *
     * Contoh pemanggilan:
     * `return $recoveryService->sendResetLink($request);`
     */
    public function sendResetLink(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'email' => ['required', 'email', 'max:100'],
        ], [
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.max' => 'Alamat email maksimal 100 karakter.',
        ]);

        // membatasi permintaan hanya per IP agar banjir permintaan beruntun tertahan sebelum menyentuh basis data dan SMTP.
        $ipThrottleKey = 'forgot-password-ip|'.$request->ip();
        if (RateLimiter::tooManyAttempts($ipThrottleKey, 10)) {
            $seconds = RateLimiter::availableIn($ipThrottleKey);
            $throttleMessage = "Terlalu banyak permintaan pengaturan ulang kata sandi. Silakan coba kembali dalam {$seconds} detik.";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $throttleMessage], 429);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $throttleMessage]);
        }
        RateLimiter::hit($ipThrottleKey, 60);

        $normalizedEmail = Str::lower(trim((string) $validated['email']));
        $neutralStatus = 'Jika alamat email terdaftar dan aktif, tautan pengaturan ulang kata sandi telah dikirimkan.';

        $targetUser = User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first();
        if (! $targetUser) {
            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => $neutralStatus]);
            }

            return back()->with('status', $neutralStatus);
        }

        // memberi tahu pendaftar secara terbuka jika akunnya memang belum disetujui, ditolak, atau dinonaktifkan sehingga tidak menunggu email yang tidak pernah dikirim.
        if ($targetUser->status_registrasi === User::STATUS_REGISTRASI_MENUNGGU) {
            $pendingMessage = 'Pendaftaran akun Anda masih menunggu verifikasi dan persetujuan dari Administrator. Fitur lupa kata sandi dapat digunakan setelah akun disetujui.';

            if ($request->expectsJson()) {
                return response()->json(['status' => 'warning', 'message' => $pendingMessage], 403);
            }

            return back()
                ->withInput($request->only('email'))
                ->with('warning', $pendingMessage);
        }

        if ($targetUser->status_registrasi === User::STATUS_REGISTRASI_DITOLAK) {
            $alasan = $targetUser->alasan_penolakan ? " Alasan: {$targetUser->alasan_penolakan}" : '';
            $rejectedMessage = "Pendaftaran akun Anda ditolak oleh Administrator.{$alasan}";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $rejectedMessage], 403);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $rejectedMessage]);
        }

        if (! $targetUser->status_aktif) {
            $disabledMessage = 'Akun Anda sedang dinonaktifkan oleh Administrator. Silakan hubungi Administrator untuk mengaktifkan kembali akun Anda.';

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $disabledMessage], 403);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $disabledMessage]);
        }

        try {
            $brokerStatus = Password::broker()->sendResetLink([
                fn (Builder $query) => $query
                    ->where('id_user', $targetUser->id_user)
                    ->where('status_aktif', true)
                    ->where('status_registrasi', User::STATUS_REGISTRASI_DISETUJUI),
            ]);
        } catch (\Throwable $e) {
            // menghapus token baru jika pengiriman SMTP gagal agar pengguna tidak langsung terkena jeda throttle 60 detik saat mencoba ulang.
            if (Schema::hasTable('password_reset_tokens')) {
                DB::table('password_reset_tokens')
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->delete();
            }

            Log::warning('Gagal mengirim email pengaturan ulang kata sandi.', [
                'exception' => $e::class,
                'message' => $e->getMessage(),
            ]);

            $serviceError = 'Layanan pengiriman email sedang mengalami kendala. Silakan coba kembali beberapa saat lagi atau hubungi Administrator.';

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $serviceError], 503);
            }

            return back()
                ->withInput($request->only('email'))
                ->with('error', $serviceError);
        }

        $responseMessage = $brokerStatus === Password::RESET_THROTTLED
            ? 'Permintaan pengaturan ulang kata sandi baru saja diproses. Silakan periksa kotak masuk email Anda atau coba kembali dalam 1 menit.'
            : 'Tautan pengaturan ulang kata sandi telah dikirim ke email Anda. Silakan periksa kotak masuk atau folder spam.';

        if ($request->expectsJson()) {
            return response()->json(['status' => 'success', 'message' => $responseMessage]);
        }

        return back()->with('status', $responseMessage);
    }

    /**
     * Memvalidasi token pemulihan, memperbarui password, menghapus sesi lama, membersihkan throttle login, dan mencatat log audit.
     *
     * @param  Request  $request  Request yang memuat `token`, `email`, `password`, dan `password_confirmation`.
     * @return RedirectResponse|JsonResponse Redirect ke login saat sukses atau pesan error seragam saat gagal.
     *
     * Contoh pemanggilan:
     * `return $recoveryService->resetPassword($request);`
     */
    public function resetPassword(Request $request): RedirectResponse|JsonResponse
    {
        $validated = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:100'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'token.required' => 'Token pengaturan ulang kata sandi tidak ditemukan.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'password.required' => 'Kata sandi baru wajib diisi.',
            'password.min' => 'Kata sandi baru minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
        ]);

        $normalizedEmail = Str::lower(trim((string) $validated['email']));
        $resetThrottleKey = 'reset-password|'.$normalizedEmail.'|'.$request->ip();

        // membatasi percobaan validasi token per kombinasi email dan IP untuk menangkal tebakan berulang.
        if (RateLimiter::tooManyAttempts($resetThrottleKey, 5)) {
            $seconds = RateLimiter::availableIn($resetThrottleKey);
            $throttleMessage = "Terlalu banyak percobaan pengaturan ulang kata sandi. Silakan coba kembali dalam {$seconds} detik.";

            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'message' => $throttleMessage], 429);
            }

            return back()
                ->withInput($request->only('email'))
                ->withErrors(['email' => $throttleMessage]);
        }

        $status = Password::broker()->reset(
            [
                'token' => $validated['token'],
                'password' => $validated['password'],
                fn (Builder $query) => $query
                    ->whereRaw('LOWER(email) = ?', [$normalizedEmail])
                    ->where('status_aktif', true)
                    ->where('status_registrasi', User::STATUS_REGISTRASI_DISETUJUI),
            ],
            function (User $user, string $password) use ($request): void {
                // memperbarui sandi (otomatis ter-hash oleh cast model User) sekaligus merotasi remember_token agar sesi ingat lama tidak berlaku lagi.
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                ])->save();

                // menghapus seluruh sesi database lama milik pengguna setelah reset kata sandi berhasil.
                if (config('session.driver') === 'database' && Schema::hasTable(config('session.table', 'sessions'))) {
                    DB::table(config('session.table', 'sessions'))
                        ->where('user_id', $user->id_user)
                        ->delete();
                }

                // membersihkan batas gagal login pada seluruh identitas akun untuk IP pemohon agar pengguna langsung bisa masuk dengan sandi baru.
                foreach (array_filter([$user->username, $user->email, $user->nip]) as $identity) {
                    $loginThrottleKey = Str::transliterate(Str::lower((string) $identity).'|'.$request->ip());
                    RateLimiter::clear($loginThrottleKey);
                }

                AuditLog::catat(
                    $user->id_user,
                    'RESET_PASSWORD',
                    'users',
                    (string) $user->id_user,
                    null,
                    null,
                    "Pengguna mengatur ulang kata sandi melalui tautan email pemulihan ({$user->username})"
                );

                event(new PasswordReset($user));
            }
        );

        if ($status === Password::PASSWORD_RESET) {
            RateLimiter::clear($resetThrottleKey);
            $successMessage = 'Kata sandi berhasil diperbarui. Silakan masuk menggunakan kata sandi baru Anda.';

            if ($request->expectsJson()) {
                return response()->json(['status' => 'success', 'message' => $successMessage]);
            }

            return redirect()->route('login')->with('success', $successMessage);
        }

        RateLimiter::hit($resetThrottleKey, 60);
        $invalidMessage = 'Tautan pengaturan ulang kata sandi tidak valid atau sudah kedaluwarsa. Silakan ajukan permintaan baru.';

        if ($request->expectsJson()) {
            return response()->json(['status' => 'error', 'message' => $invalidMessage], 422);
        }

        // memakai satu pesan error yang sama untuk token tidak valid, kedaluwarsa, maupun akun tidak ditemukan agar status email tidak bocor.
        return back()
            ->withInput($request->only('email'))
            ->withErrors(['email' => $invalidMessage]);
    }
}
