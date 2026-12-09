<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis controller ProfileController ini untuk menangani penggantian kata sandi aman serta penghapusan akun dengan verifikasi password.
 */

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;

/**
 * Controller Pengaturan Profil & Keamanan Akun (ProfileController)
 *
 * memusatkan fitur sensitif akun (ubah password dan hapus akun permanen) di controller ini
 * agar validasi konfirmasi sandi serta pembersihan foto profil di storage tertangani secara konsisten.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance controller yang melayani rute `profile.password.update` dan `profile.destroy`.
 *
 * Contoh pemanggilan:
 * `Route::put('/profil/password', [ProfileController::class, 'updatePassword'])->name('profile.password.update');`
 */
class ProfileController extends Controller
{
    /**
     * memverifikasi kata sandi lama dan menggantinya dengan kata sandi baru minimal 8 karakter yang berbeda dari sebelumnya.
     *
     * @param  Request  $request  memvalidasi `old_password`, `new_password`, dan `confirm_password`.
     * @return RedirectResponse mengembalikan redirect kembali dengan flag `password_modal_error` jika sandi lama keliru.
     *
     * Contoh pemanggilan:
     * `PUT /profil/password`
     */
    public function updatePassword(Request $request): RedirectResponse
    {
        $request->validate([
            'old_password' => 'required|string',
            'new_password' => 'required|string|min:8|different:old_password',
            'confirm_password' => 'required|same:new_password',
        ], [
            'old_password.required' => 'Password lama wajib diisi.',
            'new_password.required' => 'Password baru wajib diisi.',
            'new_password.min' => 'Password baru minimal harus 8 karakter.',
            'new_password.different' => 'Password baru harus berbeda dari password lama.',
            'confirm_password.required' => 'Konfirmasi password baru wajib diisi.',
            'confirm_password.same' => 'Konfirmasi password tidak cocok dengan password baru.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        // menyertakan flag sesi password_modal_error supaya Alpine.js langsung membuka kembali modal Ubah Password saat kembali ke halaman profil.
        if (! Hash::check($request->old_password, $user->password)) {
            return back()->with('error', 'Password lama yang Anda masukkan salah.')->with('password_modal_error', true);
        }

        $user->password = Hash::make($request->new_password);
        $user->save();

        return back()->with('success', 'Password berhasil diubah!');
    }

    /**
     * menghapus akun pengguna secara permanen setelah memvalidasi ulang kata sandi konfirmasi dan membersihkan sesi aktif.
     *
     * @param  Request  $request  mewajibkan `password_konfirmasi` untuk mencegah penghapusan akun akibat sesi yang ditinggal terbuka.
     * @return RedirectResponse mengarahkan ke halaman login setelah logout dan invalidate sesi, atau kembali dengan `delete_modal_error`.
     *
     * Contoh pemanggilan:
     * `DELETE /profil/hapus-akun`
     */
    public function destroyAccount(Request $request): RedirectResponse
    {
        $request->validate([
            'password_konfirmasi' => 'required|string',
        ], [
            'password_konfirmasi.required' => 'Password wajib diisi untuk konfirmasi penghapusan akun.',
        ]);

        /** @var User $user */
        $user = Auth::user();

        // menyertakan flag delete_modal_error agar modal konfirmasi hapus akun tetap terbuka dan menampilkan pesan kesalahan.
        if (! Hash::check($request->password_konfirmasi, $user->password)) {
            return back()->with('error', 'Password konfirmasi salah. Akun gagal dihapus.')->with('delete_modal_error', true);
        }

        if ($user->foto_profil && Storage::disk('public')->exists($user->foto_profil)) {
            Storage::disk('public')->delete($user->foto_profil);
        }

        // mengeluarkan sesi terlebih dahulu sebelum menghapus record user supaya token/cookie sesi tidak lagi terikat ke ID yang sudah lenyap.
        Auth::logout();
        $user->delete();

        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect()->route('login')->with('status', 'Akun Anda telah berhasil dihapus.');
    }
}
