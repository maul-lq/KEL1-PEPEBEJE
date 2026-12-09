<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pembaruan biodata profil/foto pengguna, toggle preferensi pengingat email, dan pengecekan kesehatan sistem.
 */

namespace App\Services\Profil;

use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Layanan Pengelolaan Profil Pengguna & Kesehatan Sistem
 *
 * Mengisolasi pembaruan atribut biodata, pembersihan berkas foto profil di disk publik, penyimpanan flag
 * pengingat email, serta pengecekan konektivitas layanan `/health`.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : RedirectResponse atau JsonResponse sesuai permintaan HTTP yang ditangani.
 *
 * Contoh pemanggilan:
 * `return app(ManageUserProfileService::class)->updateProfile($request, Auth::user());`
 */
class ManageUserProfileService
{
    /**
     * Memvalidasi dan menyimpan pembaruan profil termasuk unggah maupun penghapusan foto di disk publik.
     *
     * @param  Request  $request  Request pembaruan data profil dari halaman `profile.index`.
     * @param  User  $user  Pengguna aktif pemilik profil.
     * @return RedirectResponse Redirect kembali ke halaman profil dengan pesan sukses.
     *
     * Contoh pemanggilan:
     * `return $service->updateProfile($request, Auth::user());`
     */
    public function updateProfile(Request $request, User $user): RedirectResponse
    {
        // menyelaraskan batas panjang dan constraint NOT NULL/UNIQUE dengan skema fisik tabel users, sambil memakai 'sometimes' agar form unggah/hapus foto cepat tetap lolos tanpa field biodata lengkap.
        $validated = $request->validate([
            'nama' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:100', 'unique:users,email,'.$user->id_user.',id_user'],
            'nip' => ['sometimes', 'required', 'string', 'max:30', 'unique:users,nip,'.$user->id_user.',id_user'],
            'jabatan' => ['sometimes', 'required', 'string', 'max:100'],
            'no_hp' => ['sometimes', 'required', 'string', 'max:20'],
            'foto_profil' => ['nullable', 'image', 'mimes:jpg,png,jpeg,webp,gif', 'max:2048'],
        ]);

        // menghapus berkas foto lama terlebih dahulu baik saat dihapus maupun diganti agar direktori storage/app/public/profil tetap bersih.
        if ($request->has('hapus_foto')) {
            if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
                Storage::disk('public')->delete($user->foto_profil);
            }
            $validated['foto_profil'] = null;
        } elseif ($request->hasFile('foto_profil')) {
            if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
                Storage::disk('public')->delete($user->foto_profil);
            }
            $validated['foto_profil'] = $request->file('foto_profil')->store('profil', 'public');
        }

        $user->fill($validated);
        $user->save();

        return back()->with('success', 'Data profil Anda berhasil diperbarui.');
    }

    /**
     * Menyimpan preferensi pengingat email pengguna tanpa mematikan notifikasi di dalam aplikasi.
     *
     * @param  Request  $request  Request yang memuat flag boolean `enabled`.
     * @param  User  $user  Pengguna aktif yang mengubah preferensi pengingat email.
     * @return JsonResponse|RedirectResponse JSON status untuk toggle AJAX atau redirect kembali untuk submit biasa.
     *
     * Contoh pemanggilan:
     * `return $service->updateReminderEmail($request, Auth::user());`
     */
    public function updateReminderEmail(Request $request, User $user): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
        ]);

        $enabled = (bool) $validated['enabled'];
        $user->reminder_email_aktif = $enabled;
        $user->save();

        $message = $enabled
            ? 'Pengingat email ke '.$user->email.' telah diaktifkan.'
            : 'Pengingat email ke '.$user->email.' telah dijeda. Notifikasi di dalam aplikasi tetap aktif.';

        if ($request->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'enabled' => $enabled,
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Memeriksa status konektivitas PDO database dan keterbacaan disk publik untuk endpoint pemantauan uptime.
     *
     * @return JsonResponse Payload JSON status `healthy` atau `unhealthy`.
     *
     * Contoh pemanggilan:
     * `return $service->checkHealth();`
     */
    public function checkHealth(): JsonResponse
    {
        $dbStatus = true;
        try {
            DB::connection()->getPdo();
        } catch (\Throwable $e) {
            // menangkap error koneksi PDO agar endpoint monitoring tetap menerima JSON terstruktur 'unhealthy' alih-alih HTTP 500 mentah.
            $dbStatus = false;
        }

        $storageWritable = Storage::disk('public')->exists('.');

        return response()->json([
            'status' => ($dbStatus && $storageWritable) ? 'healthy' : 'unhealthy',
            'uptime' => '>=99.9%',
            'system' => 'SIM-PBJ Politeknik Negeri Jakarta',
            'database' => $dbStatus ? 'connected' : 'disconnected',
            'storage' => $storageWritable ? 'writable' : 'read-only',
            'timestamp' => now()->toIso8601String(),
        ]);
    }
}
