<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pembaruan dan penonaktifan akun, guard self-deletion, penghapusan pengguna lain, otorisasi 403 rute /admin/*, validasi slug role, serta proteksi role sistem (ADMIN-09-TP s.d. ADMIN-15-TG).
 */

use App\Models\Role;
use Illuminate\Support\Facades\Mail;

/**
 * Menguji pembaruan data profil dan peran pengguna oleh Admin beserta pencatatan AuditLog.
 *
 * Parameter    : Jabatan baru dan nomor HP baru untuk akun `user_pengaju`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-09-TP`
 */
test('ADMIN-09-TP: admin memperbarui data profil dan role pengguna', function () {
    $admin = makeSimPbjUser('admin');
    $target = makeSimPbjUser('user', ['username' => 'user_pengaju']);
    $role = Role::where('nama_role', 'user')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.users.update', $target), [
            'nip' => $target->nip,
            'username' => $target->username,
            'email' => $target->email,
            'nama' => $target->nama,
            'jabatan' => 'Kepala Laboratorium Komputer',
            'id_role' => $role->id,
            'kode_unit' => $target->kode_unit,
            'no_hp' => '081299990000',
            'status_aktif' => '1',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('users', [
        'id_user' => $target->id_user,
        'jabatan' => 'Kepala Laboratorium Komputer',
        'no_hp' => '081299990000',
    ]);

    // mencatat perubahan memakai kode aksi aktual layanan Admin ('UPDATE').
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'UPDATE',
        'nama_entitas' => 'users',
        'id_entitas' => (string) $target->id_user,
    ]);
});

/**
 * Menguji penonaktifan akun oleh Admin sehingga pemilik akun langsung ditolak login.
 *
 * Parameter    : `status_aktif = 0` dikirim untuk akun `staff_b2`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-10-TP`
 */
test('ADMIN-10-TP: admin menonaktifkan akun pengguna sehingga tidak dapat login', function () {
    Mail::fake();
    $admin = makeSimPbjUser('admin');
    $target = makeSimPbjUser('staff_bidang_2', ['username' => 'staff_b2']);
    $role = Role::where('nama_role', 'staff_bidang_2')->firstOrFail();

    $this->actingAs($admin)
        ->put(route('admin.users.update', $target), [
            'nip' => $target->nip,
            'username' => $target->username,
            'email' => $target->email,
            'nama' => $target->nama,
            'jabatan' => $target->jabatan,
            'id_role' => $role->id,
            'kode_unit' => $target->kode_unit,
            'no_hp' => $target->no_hp,
            'status_aktif' => '0',
        ])
        ->assertRedirect(route('admin.users.index'));

    expect($target->fresh()->status_aktif)->toBeFalse();

    $this->post(route('logout'));
    $this->from(route('login'))
        ->post(route('login'), [
            'login' => 'staff_b2',
            'password' => 'password123',
        ])
        ->assertSessionHasErrors([
            'login' => 'Akun Anda sedang dinonaktifkan oleh Administrator.',
        ]);
});

/**
 * Menguji proteksi larangan Admin menghapus akunnya sendiri yang sedang login.
 *
 * Parameter    : Permintaan DELETE menuju ID akun Admin sendiri.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-11-TG`
 */
test('ADMIN-11-TG: admin dicegah menghapus akun sendiri', function () {
    $admin = makeSimPbjUser('admin');

    $this->actingAs($admin)
        ->delete(route('admin.users.destroy', $admin))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('error', 'Aksi ditolak: Anda tidak dapat menghapus akun Anda sendiri.');

    $this->assertModelExists($admin);
});

/**
 * Menguji penghapusan akun pengguna lain oleh Admin beserta pencatatan AuditLog.
 *
 * Parameter    : Akun sasaran `akun_uji_coba`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-12-TP`
 */
test('ADMIN-12-TP: admin berhasil menghapus akun pengguna lain', function () {
    $admin = makeSimPbjUser('admin');
    $target = makeSimPbjUser('user', ['username' => 'akun_uji_coba']);
    $targetId = (string) $target->id_user;

    $this->actingAs($admin)
        ->delete(route('admin.users.destroy', $target))
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success');

    $this->assertModelMissing($target);
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'DELETE',
        'nama_entitas' => 'users',
        'id_entitas' => $targetId,
    ]);
});

/**
 * Menguji penolakan HTTP 403 bagi pengguna non-admin saat mengakses rute `/admin/*`.
 *
 * Parameter    : Akun pengusul biasa membuka `admin.users.index`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-13-TG`
 */
test('ADMIN-13-TG: pengguna non-admin ditolak mengakses rute administrasi dengan 403', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->get(route('admin.users.index'))
        ->assertForbidden();

    $this->actingAs($user)
        ->get(route('admin.roles.index'))
        ->assertForbidden();
});

/**
 * Menguji penolakan pembuatan peran kustom baru jika slug tidak sesuai format snake_case huruf kecil.
 *
 * Parameter    : Slug invalid `Auditor Baru!`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-14-TF`
 */
test('ADMIN-14-TF: pembuatan role baru gagal dengan slug tidak valid', function () {
    $admin = makeSimPbjUser('admin');

    $this->actingAs($admin)
        ->from(route('admin.roles.index'))
        ->post(route('admin.roles.store'), [
            'nama_role' => 'Auditor Baru!',
            'label' => 'Auditor Baru',
        ])
        ->assertRedirect(route('admin.roles.index'))
        ->assertSessionHasErrors([
            'nama_role' => 'Nama slug role hanya boleh menggunakan huruf kecil, angka, dan garis bawah (underscore).',
        ]);
});

/**
 * Menguji proteksi role sistem bawaan agar tidak dapat dihapus melalui DELETE `/admin/roles/{role}`.
 *
 * Parameter    : Role bawaan `ppbj` (`is_system = true`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-15-TG`
 */
test('ADMIN-15-TG: penghapusan role bawaan sistem ditolak permanen', function () {
    $admin = makeSimPbjUser('admin');
    $systemRole = Role::where('nama_role', 'ppbj')->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.roles.index'))
        ->delete(route('admin.roles.destroy', $systemRole))
        ->assertRedirect(route('admin.roles.index'))
        ->assertSessionHas('error', fn (string $msg): bool => str_contains($msg, 'proteksi peran sistem'));

    $this->assertModelExists($systemRole);
});
