<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani normalisasi alias input, validasi, pembuatan akun menunggu persetujuan Admin, dan notifikasi registrasi baru.
 */

namespace App\Services\Auth;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Layanan Pendaftaran Akun Pegawai Baru
 *
 * Memvalidasi formulir registrasi mandiri tanpa mengizinkan pendaftar memilih peran sendiri, mengunci status akun
 * sebagai menunggu verifikasi Admin, lalu mengirim pemberitahuan aman ke Admin maupun pendaftar.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Model `User` baru yang tersimpan dalam status `menunggu_persetujuan`.
 *
 * Contoh pemanggilan:
 * `$newUser = app(RegisterUserAccountService::class)->handle($request);`
 */
class RegisterUserAccountService
{
    /**
     * Memvalidasi data registrasi, menyimpan akun berstatus menunggu persetujuan, dan mengirim notifikasi konfirmasi.
     *
     * @param  Request  $request  Request formulir registrasi pegawai PNJ.
     * @return User Instance pengguna baru yang berhasil dibuat.
     *
     * Contoh pemanggilan:
     * `$user = $registerService->handle($request);`
     */
    public function handle(Request $request): User
    {
        // menormalkan alias field form/test terdahulu ke nama kolom resmi sebelum validasi dijalankan.
        if ($request->filled('name') && ! $request->filled('nama')) {
            $request->merge(['nama' => $request->name]);
        }
        if ($request->filled('phone') && ! $request->filled('no_hp')) {
            $request->merge(['no_hp' => $request->phone]);
        }
        if ($request->filled('unit_kerja') && ! $request->filled('kode_unit')) {
            $unit = Unit::where('kode_unit', $request->unit_kerja)
                ->orWhere('nama_unit', 'like', "%{$request->unit_kerja}%")
                ->first();
            if ($unit) {
                $request->merge(['kode_unit' => $unit->kode_unit]);
            }
        }

        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', 'unique:users,nip'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username'],
            'email' => ['required', 'email', 'max:100', 'unique:users,email'],
            'nama' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:6', 'confirmed'],
            'jabatan' => ['required', 'string', 'max:100'],
            'kode_unit' => ['required', 'string', 'exists:units,kode_unit'],
            'no_hp' => ['required', 'string', 'max:20'],
        ], [
            'nip.required' => 'NIP wajib diisi.',
            'nip.unique' => 'NIP sudah terdaftar.',
            'nip.max' => 'NIP maksimal 30 karakter.',
            'username.required' => 'Username wajib diisi.',
            'username.unique' => 'Username sudah digunakan.',
            'username.max' => 'Username maksimal 50 karakter.',
            'email.required' => 'Alamat email wajib diisi.',
            'email.email' => 'Format alamat email tidak valid.',
            'email.unique' => 'Alamat email sudah terdaftar.',
            'email.max' => 'Alamat email maksimal 100 karakter.',
            'nama.required' => 'Nama lengkap wajib diisi.',
            'password.required' => 'Kata sandi wajib diisi.',
            'password.min' => 'Kata sandi minimal 6 karakter.',
            'password.confirmed' => 'Konfirmasi kata sandi tidak cocok.',
            'jabatan.required' => 'Jabatan wajib diisi.',
            'kode_unit.required' => 'Unit kerja wajib dipilih.',
            'kode_unit.exists' => 'Unit kerja yang dipilih tidak ditemukan.',
            'no_hp.required' => 'Nomor HP wajib diisi.',
        ]);

        // mengunci akun baru agar tidak aktif sampai Administrator memverifikasi dan menetapkan role definitif saat ACC.
        $validated['id_role'] = Role::where('nama_role', User::ROLE_USER)->value('id');
        $validated['status_aktif'] = false;
        $validated['status_registrasi'] = User::STATUS_REGISTRASI_MENUNGGU;

        $newUser = User::create($validated);

        $notificationService = app(PengadaanNotificationService::class);

        $this->notifySafely(
            fn () => $notificationService->kirimKePeran(
                'admin',
                "Pendaftar Akun Baru: {$newUser->nama}",
                "Pengguna baru {$newUser->nama} (NIP: {$newUser->nip}) telah mendaftar dan menunggu verifikasi serta penetapan peran (role) oleh Administrator.",
                'verifikasi'
            ),
            'Gagal mengirim notifikasi pendaftar baru ke admin'
        );

        $this->notifySafely(
            fn () => $notificationService->kirimKeUser(
                $newUser,
                'Pendaftaran Akun SIM-PBJ Diterima',
                "Pendaftaran akun SIM-PBJ Anda atas nama {$newUser->nama} (NIP: {$newUser->nip}) telah diterima dan sedang menunggu verifikasi serta persetujuan Administrator sebelum dapat digunakan.",
                'verifikasi'
            ),
            'Gagal mengirim konfirmasi pendaftaran akun ke pendaftar'
        );

        return $newUser;
    }

    /**
     * Mengeksekusi pengiriman notifikasi di dalam blok try/catch agar kendala mailer tidak menggagalkan penyimpanan pendaftaran.
     *
     * @param  callable  $callback  Pemanggilan layanan notifikasi.
     * @param  string  $logPrefix  Pesan awal log peringatan jika gagal.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->notifySafely(fn () => $svc->kirimKeUser(...), 'Gagal kirim konfirmasi');`
     */
    private function notifySafely(callable $callback, string $logPrefix): void
    {
        try {
            $callback();
        } catch (\Throwable $e) {
            // menelan kegagalan pengiriman email/notifikasi agar proses pendaftaran akun baru tetap selesai tersimpan.
            Log::warning("{$logPrefix}: {$e->getMessage()}");
        }
    }
}
