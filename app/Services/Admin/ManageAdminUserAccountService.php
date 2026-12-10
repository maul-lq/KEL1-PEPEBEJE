<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pembuatan, pembaruan, dan penghapusan akun pengguna oleh Admin termasuk guard 1 akun PP aktif, force logout cache, serta notifikasi status akun.
 */

namespace App\Services\Admin;

use App\Models\AuditLog;
use App\Models\NotifikasiUser;
use App\Models\Reminder;
use App\Models\Role;
use App\Models\User;
use App\Notifications\AccountStatusNotification;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Layanan Pengelolaan Mutasi Akun Pengguna (Administrator)
 *
 * Mengenkapsulasi validasi CRUD user, aturan pembatasan tepat 1 akun Pejabat Pengadaan (PP) aktif,
 * larangan menonaktifkan atau menghapus akun admin sendiri, penandaan force-logout pada Cache, dan notifikasi email status akun.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Model `User` terbarukan atau hasil penghapusan akun beserta pesan status.
 *
 * Contoh pemanggilan:
 * `$user = app(ManageAdminUserAccountService::class)->createUser($request);`
 */
class ManageAdminUserAccountService
{
    /**
     * Memvalidasi dan membuat akun pengguna baru sambil menjaga batas maksimal 1 akun PP aktif.
     *
     * @param  Request  $request  Request POST pembuatan akun pengguna baru oleh Admin.
     * @return User Model pengguna yang baru tersimpan beserta relasi `unit` dan `roleEntity`.
     *
     * @throws ValidationException Jika mencoba mengaktifkan lebih dari satu akun Pejabat Pengadaan (PP).
     *
     * Contoh pemanggilan:
     * `$user = $service->createUser($request);`
     */
    public function createUser(Request $request): User
    {
        // menurunkan username otomatis dari prefix email jika admin mengosongkan kolom username pada modal cepat.
        if (! $request->filled('username') && $request->filled('email')) {
            $request->merge([
                'username' => explode('@', $request->email)[0],
            ]);
        }

        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', 'unique:users,nip'],
            'username' => ['required', 'string', 'max:50', 'unique:users,username'],
            'email' => ['required', 'email', 'max:100', 'unique:users,email'],
            'nama' => ['required', 'string', 'max:150'],
            'password' => ['required', 'string', 'min:6'],
            'jabatan' => ['required', 'string', 'max:100'],
            'id_role' => ['required_without:role', 'nullable', 'exists:roles,id'],
            'role' => ['required_without:id_role', 'nullable', 'string', 'exists:roles,nama_role'],
            'status_aktif' => ['nullable', 'boolean'],
            'status_registrasi' => ['nullable', 'string', 'in:menunggu_persetujuan,disetujui,ditolak'],
            'no_hp' => ['required', 'string', 'max:20'],
            'kode_unit' => ['required', 'string', 'exists:units,kode_unit'],
        ]);

        // membaca boolean eksplisit dari input (termasuk hidden '0' saat checkbox dilepas) dan hanya memakai default aktif jika field sama sekali tidak dikirim.
        $validated['status_aktif'] = $request->exists('status_aktif')
            ? $request->boolean('status_aktif')
            : true;

        if (empty($validated['status_registrasi'])) {
            $validated['status_registrasi'] = $validated['status_aktif']
                ? User::STATUS_REGISTRASI_DISETUJUI
                : User::STATUS_REGISTRASI_MENUNGGU;
        }

        $roleRecord = ! empty($validated['id_role'])
            ? Role::findOrFail($validated['id_role'])
            : Role::where('nama_role', $validated['role'])->firstOrFail();

        $validated['id_role'] = $roleRecord->id;
        unset($validated['role']);

        // menegakkan aturan FR 2.1 bahwa institusi hanya mengizinkan tepat 1 akun Pejabat Pengadaan (PP) berstatus aktif.
        if ($roleRecord->nama_role === User::ROLE_PP && $validated['status_aktif']) {
            $existingPP = User::withRole(User::ROLE_PP)->where('status_aktif', true)->exists();
            if ($existingPP) {
                throw ValidationException::withMessages([
                    'id_role' => 'Batasan sistem: Hanya diizinkan 1 akun Pejabat Pengadaan (PP) aktif di institusi.',
                ]);
            }
        }

        $validated['name'] = $validated['nama'];

        $user = User::create($validated);

        if (class_exists(AuditLog::class) && Auth::check()) {
            AuditLog::catat(
                Auth::id(),
                'CREATE',
                'users',
                (string) $user->id_user,
                null,
                json_encode(['nama' => $user->nama, 'username' => $user->username, 'id_role' => $user->id_role, 'role' => $roleRecord->nama_role]),
                "Admin membuat akun pengguna baru: {$user->nama} ({$user->username})"
            );
        }

        return $user->load('unit', 'roleEntity');
    }

    /**
     * Memperbarui atribut, peran, dan status aktif akun serta mencabut sesi bila akun dinonaktifkan.
     *
     * @param  Request  $request  Request PUT pembaruan data pengguna oleh Admin.
     * @param  User  $user  Akun pengguna sasaran pembaruan.
     * @return User Model pengguna terbarui beserta relasi `unit` dan `roleEntity`.
     *
     * @throws ValidationException Jika melanggar self-deactivation, akun belum disetujui, atau batas 1 akun PP aktif.
     *
     * Contoh pemanggilan:
     * `$user = $service->updateUser($request, $user);`
     */
    public function updateUser(Request $request, User $user): User
    {
        $validated = $request->validate([
            'nip' => ['required', 'string', 'max:30', Rule::unique('users', 'nip')->ignore($user->id_user, 'id_user')],
            'username' => ['required', 'string', 'max:50', Rule::unique('users', 'username')->ignore($user->id_user, 'id_user')],
            'email' => ['required', 'email', 'max:100', Rule::unique('users', 'email')->ignore($user->id_user, 'id_user')],
            'nama' => ['required', 'string', 'max:150'],
            'password' => ['nullable', 'string', 'min:6'],
            'jabatan' => ['required', 'string', 'max:100'],
            'id_role' => ['required_without:role', 'nullable', 'exists:roles,id'],
            'role' => ['required_without:id_role', 'nullable', 'string', 'exists:roles,nama_role'],
            'status_aktif' => ['nullable', 'boolean'],
            'status_registrasi' => ['nullable', 'string', 'in:menunggu_persetujuan,disetujui,ditolak'],
            'no_hp' => ['required', 'string', 'max:20'],
            'kode_unit' => ['required', 'string', 'exists:units,kode_unit'],
        ]);

        $wasActive = (bool) $user->status_aktif;

        // mengecek keberadaan kunci input agar pelepasan checkbox via hidden '0' terbaca false tanpa mengganggu pembaruan parsial API.
        $validated['status_aktif'] = $request->exists('status_aktif')
            ? $request->boolean('status_aktif')
            : $wasActive;

        // mencegah Administrator menonaktifkan akunnya sendiri yang sedang aktif login agar akses pengelolaan tidak terkunci.
        if ($user->id_user === Auth::id() && ! $validated['status_aktif']) {
            throw ValidationException::withMessages([
                'status_aktif' => 'Anda tidak dapat menonaktifkan akun Anda sendiri yang sedang digunakan untuk masuk.',
            ]);
        }

        $effectiveRegistrationStatus = $validated['status_registrasi'] ?? $user->status_registrasi;

        // mewajibkan pendaftaran disetujui lebih dulu supaya aktivasi akun baru tetap melalui menu Persetujuan Registrasi dan penetapan peran.
        if ($validated['status_aktif'] && $effectiveRegistrationStatus !== User::STATUS_REGISTRASI_DISETUJUI) {
            throw ValidationException::withMessages([
                'status_aktif' => 'Akun yang belum disetujui atau ditolak hanya dapat diaktifkan melalui menu Persetujuan Registrasi.',
            ]);
        }

        $roleRecord = ! empty($validated['id_role'])
            ? Role::findOrFail($validated['id_role'])
            : Role::where('nama_role', $validated['role'])->firstOrFail();

        $validated['id_role'] = $roleRecord->id;
        unset($validated['role']);

        if ($roleRecord->nama_role === User::ROLE_PP && $validated['status_aktif']) {
            $existingPP = User::withRole(User::ROLE_PP)
                ->where('status_aktif', true)
                ->where('id_user', '!=', $user->id_user)
                ->exists();
            if ($existingPP) {
                throw ValidationException::withMessages([
                    'id_role' => 'Batasan sistem: Hanya diizinkan 1 akun Pejabat Pengadaan (PP) aktif di institusi.',
                ]);
            }
        }

        // menghapus key password saat kolom dikosongkan agar admin bisa mengedit data profil tanpa mereset kata sandi pengguna.
        if (empty($validated['password'])) {
            unset($validated['password']);
        }

        $validated['name'] = $validated['nama'];

        $user->update($validated);

        $isNowActive = (bool) $user->status_aktif;

        // merotasi remember_token dan menandai cache sesi agar pengguna aktif yang dinonaktifkan/ditolak Admin langsung diputus ke halaman Login beserta pesannya.
        if (! $isNowActive || $user->status_registrasi !== User::STATUS_REGISTRASI_DISETUJUI) {
            $user->forceFill(['remember_token' => Str::random(60)])->save();

            $reason = match ($user->status_registrasi) {
                User::STATUS_REGISTRASI_DITOLAK => 'Pendaftaran akun Anda ditolak oleh Administrator.'
                    .($user->alasan_penolakan ? " Alasan: {$user->alasan_penolakan}" : ''),
                User::STATUS_REGISTRASI_MENUNGGU => 'Pendaftaran akun Anda sedang menunggu verifikasi dan persetujuan dari Administrator.',
                default => 'Akun Anda telah dinonaktifkan oleh Administrator.',
            };

            Cache::put("force_logout_user_{$user->id_user}", $reason, now()->addHours(24));
        } else {
            Cache::forget("force_logout_user_{$user->id_user}");
        }

        // mengirim pemberitahuan ke kotak masuk aplikasi dan email resmi setiap kali status_aktif berubah (nonaktif atau aktif kembali).
        if ($wasActive !== $isNowActive) {
            $this->notifyAccountStatusChange($user, $isNowActive);
        }

        if (class_exists(AuditLog::class) && Auth::check()) {
            AuditLog::catat(
                Auth::id(),
                'UPDATE',
                'users',
                (string) $user->id_user,
                null,
                json_encode(['nama' => $user->nama, 'id_role' => $user->id_role, 'role' => $roleRecord->nama_role, 'status_aktif' => $user->status_aktif]),
                "Admin memperbarui data pengguna: {$user->nama} ({$user->username})"
            );
        }

        return $user->load('unit', 'roleEntity');
    }

    /**
     * Menghapus akun target dan mencatatnya ke AuditLog setelah memastikan bukan akun administrator sendiri.
     *
     * @param  User  $user  Akun pengguna yang dihapus.
     * @return string Nama lengkap akun yang telah dihapus untuk menyusun pesan konfirmasi.
     *
     * Contoh pemanggilan:
     * `$deletedName = $service->deleteUser($user);`
     */
    public function deleteUser(User $user): string
    {
        $userName = $user->nama;
        $userUsername = $user->username;
        $userId = (string) $user->id_user;

        $user->delete();

        if (class_exists(AuditLog::class) && Auth::check()) {
            AuditLog::catat(
                Auth::id(),
                'DELETE',
                'users',
                $userId,
                json_encode(['nama' => $userName, 'username' => $userUsername]),
                null,
                "Admin menghapus akun pengguna: {$userName} ({$userUsername})"
            );
        }

        return $userName;
    }

    /**
     * Mencatat notifikasi di aplikasi dan mengirim email pemberitahuan saat status aktif pengguna diubah Admin.
     *
     * @param  User  $user  Model pengguna sasaran perubahan status.
     * @param  bool  $isActive  Flag status baru (`true` diaktifkan kembali, `false` dinonaktifkan).
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->notifyAccountStatusChange($user, false);`
     */
    protected function notifyAccountStatusChange(User $user, bool $isActive): void
    {
        $judul = $isActive
            ? 'Akun Anda Diaktifkan Kembali oleh Administrator'
            : 'Akun Anda Dinonaktifkan oleh Administrator';

        $pesan = $isActive
            ? 'Akun SIM-PBJ Anda telah diaktifkan kembali oleh Administrator. Anda sekarang dapat masuk kembali ke sistem.'
            : 'Akun SIM-PBJ Anda telah dinonaktifkan oleh Administrator. Selama dinonaktifkan, Anda tidak dapat masuk ke sistem.';

        try {
            $reminder = Reminder::create([
                'nomor_paket' => null,
                'tipe_reminder' => Reminder::TIPE_AKUN,
                'waktu_trigger' => now(),
                'is_recurring' => false,
                'is_active' => false,
                'last_triggered_at' => now(),
                'judul_alert' => $judul,
                'pesan_alert' => $pesan,
            ]);

            // menyimpan riwayat notifikasi tanpa memicu observer agar tidak mengirim email format pengingat paket ganda.
            NotifikasiUser::createQuietly([
                'id_user' => $user->id_user,
                'id_reminder' => $reminder->id_reminder,
                'is_read' => false,
                'is_dismissed' => false,
            ]);
        } catch (\Throwable $e) {
            Log::warning("Gagal mencatat notifikasi perubahan status akun {$user->username}: {$e->getMessage()}");
        }

        if (empty($user->email) || ! filter_var($user->email, FILTER_VALIDATE_EMAIL)) {
            return;
        }

        try {
            // mengirim email status akun secara langsung tanpa memedulikan opt-out pengingat pengadaan agar informasi akses akun selalu diterima pemiliknya.
            $user->notify(new AccountStatusNotification($isActive));
        } catch (\Throwable $e) {
            // menahan kegagalan SMTP agar pembaruan status keaktifan akun di database tidak ikut batal.
            Log::warning("Gagal mengirim email perubahan status akun ke {$user->email}: {$e->getMessage()}", [
                'user_id' => $user->id_user,
                'status_aktif' => $isActive,
            ]);
        }
    }
}
