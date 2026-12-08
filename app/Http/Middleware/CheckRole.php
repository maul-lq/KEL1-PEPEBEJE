<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis middleware CheckRole ini untuk menegakkan otorisasi berbasis RBAC permission dan memverifikasi status persetujuan serta keaktifan akun pada setiap request terproteksi.
 */

namespace App\Http\Middleware;

use App\Models\Permission;
use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware Otorisasi Hak Akses RBAC (CheckRole)
 *
 * merancang middleware ini untuk menegakkan izin RBAC permission murni pada setiap rute `role:...`
 * sekaligus menolak akun yang belum disetujui admin atau berstatus nonaktif.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance middleware yang diproses oleh router Laravel.
 *
 * Contoh pemanggilan:
 * `Route::post('/kontrak-spk', ...)->middleware('role:spk.create');`
 */
class CheckRole
{
    /**
     * memvalidasi status autentikasi, status persetujuan admin, dan izin RBAC sebelum meneruskan request ke controller.
     *
     * @param  Request  $request  membaca objek request HTTP masuk untuk mendeteksi pengguna aktif dan apakah klien meminta JSON.
     * @param  Closure(Request): (Response)  $next  meneruskan eksekusi ke pipeline berikutnya hanya jika seluruh pemeriksaan akses lolos.
     * @param  string  ...$roles  menerima satu atau lebih slug permission RBAC yang diizinkan mengakses rute.
     * @return Response mengembalikan respons controller, atau 401/403/redirect login jika otorisasi gagal.
     *
     * Contoh pemanggilan:
     * `$middleware->handle($request, $next, 'spk.create', 'reviu.pp');`
     */
    public function handle(Request $request, Closure $next, string ...$roles): Response
    {
        $user = $request->user();
        // mengekstrak pengecekan user null terlebih dahulu karena klien JSON perlu menerima HTTP 401, bukan halaman login HTML.
        if (! $user) {
            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Halaman ini tidak dapat diakses karena Anda belum masuk ke sistem.',
                ], 401);
            }

            return redirect()->route('login');
        }

        // memblokir akun yang belum disetujui admin atau dinonaktifkan dengan 403 agar sesi lama/OAuth tidak bisa menembus modul operasional.
        if ($user->status_registrasi !== User::STATUS_REGISTRASI_DISETUJUI || ! $user->status_aktif) {
            $inactiveMessage = 'Halaman ini tidak dapat diakses karena akun Anda berstatus nonaktif atau belum disetujui oleh Administrator.';

            if ($request->expectsJson()) {
                return response()->json([
                    'status' => 'error',
                    'message' => $inactiveMessage,
                ], 403);
            }

            abort(403, $inactiveMessage);
        }

        if (! empty($roles)) {
            $isAuthorized = false;

            foreach ($roles as $requiredPermission) {
                // memeriksa langsung slug permission RBAC agar seluruh rute terproteksi berjalan murni berbasis hak akses dinamis.
                if ($user->hasPermission($requiredPermission)) {
                    $isAuthorized = true;
                    break;
                }
            }

            // menolak permintaan dengan 403 Forbidden serta menyebut otorisasi atau peran yang dibutuhkan dalam Bahasa Indonesia standar.
            if (! $isAuthorized) {
                $requiredLabels = $this->resolveRequiredAuthorizationLabels($roles);
                $deniedMessage = "Halaman ini tidak dapat diakses karena Anda tidak memiliki otorisasi {$requiredLabels}.";

                if ($request->expectsJson()) {
                    return response()->json([
                        'status' => 'error',
                        'message' => $deniedMessage,
                    ], 403);
                }

                abort(403, $deniedMessage);
            }
        }

        return $next($request);
    }

    /**
     * menerjemahkan daftar slug izin RBAC menjadi rangkaian label Bahasa Indonesia yang mudah dibaca pada pesan 403.
     *
     * @param  array<int, string>  $requiredEntries  daftar slug permission dari parameter middleware `role:...`.
     * @return string frasa gabungan label otorisasi yang dibutuhkan (dipisahkan dengan "atau").
     *
     * Contoh pemanggilan:
     * `$label = $this->resolveRequiredAuthorizationLabels(['spk.create', 'reviu.pp']);`
     */
    protected function resolveRequiredAuthorizationLabels(array $requiredEntries): string
    {
        $cleanEntries = array_values(array_unique(array_filter(array_map('trim', $requiredEntries))));
        if ($cleanEntries === []) {
            return 'yang sesuai';
        }

        $permissionLabels = [];

        try {
            $permissionLabels = Permission::whereIn('nama_permission', $cleanEntries)
                ->pluck('label', 'nama_permission')
                ->all();
        } catch (\Throwable) {
            // mengabaikan gangguan query label RBAC agar fallback pemformatan slug tetap menghasilkan pesan 403 yang rapi.
        }

        $resolved = [];
        foreach ($cleanEntries as $entry) {
            $label = $permissionLabels[$entry]
                ?? str_replace(['.', '_'], ' ', $entry);
            $resolved[] = trim((string) $label);
        }

        $uniqueLabels = array_values(array_unique(array_filter($resolved)));
        $count = count($uniqueLabels);

        if ($count === 0) {
            return 'yang sesuai';
        }

        if ($count === 1) {
            return $uniqueLabels[0];
        }

        if ($count === 2) {
            return $uniqueLabels[0].' atau '.$uniqueLabels[1];
        }

        $last = array_pop($uniqueLabels);

        return implode(', ', $uniqueLabels).', atau '.$last;
    }
}
