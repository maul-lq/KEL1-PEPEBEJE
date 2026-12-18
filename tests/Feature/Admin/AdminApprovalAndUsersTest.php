<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji antrean persetujuan registrasi, ACC/tolak pendaftar, batas 1 akun PP aktif, halaman manajemen pengguna, dan pembuatan akun langsung Admin (ADMIN-01-TP s.d. ADMIN-08-TF).
 */

use App\Models\Role;
use App\Models\User;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;

/**
 * Menguji tampilan antrean pendaftar akun baru menunggu persetujuan Admin.
 *
 * Parameter    : Akun admin dan 1 pendaftar berstatus `menunggu_persetujuan`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-01-TP`
 */
test('ADMIN-01-TP: admin melihat daftar pendaftar menunggu persetujuan', function () {
    $admin = makeSimPbjUser('admin');
    $pending = makeSimPbjUser('user', [
        'nama' => 'Ahmad Pendaftar Baru',
        'nip' => '199101012022011011',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    $this->actingAs($admin)
        ->get(route('admin.persetujuan-registrasi.index'))
        ->assertOk()
        ->assertSee($pending->nama)
        ->assertSee($pending->nip)
        ->assertSee('Setujui')
        ->assertSee('Tolak');
});

/**
 * Menguji persetujuan pendaftar akun baru sekaligus penetapan peran definitif oleh Admin.
 *
 * Parameter    : Pendaftar baru disetujui dengan peran `staff_bidang_2`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-02-TP`
 */
test('ADMIN-02-TP: admin menyetujui pendaftar dan menetapkan role definitif', function () {
    Mail::fake();
    $admin = makeSimPbjUser('admin');
    $pending = makeSimPbjUser('user', [
        'nama' => 'Ahmad Staff, S.E.',
        'username' => 'ahmad_staff_acc',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);
    $staffRole = Role::where('nama_role', 'staff_bidang_2')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.persetujuan-registrasi.acc', $pending), [
            'id_role' => $staffRole->id,
        ])
        ->assertRedirect(route('admin.persetujuan-registrasi.index'))
        ->assertSessionHas('success');

    $pending->refresh();
    expect($pending->status_registrasi)->toBe(User::STATUS_REGISTRASI_DISETUJUI)
        ->and($pending->status_aktif)->toBeTrue()
        ->and($pending->id_role)->toBe($staffRole->id)
        ->and($pending->id_admin_approval)->toBe($admin->id_user);
});

/**
 * Menguji pembatasan institusi FR 2.1 agar tidak ada lebih dari 1 akun PP aktif saat ACC registrasi.
 *
 * Parameter    : Sudah tersedia 1 akun PP aktif, lalu pendaftar baru dicoba ACC sebagai PP.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-03-TF`
 */
test('ADMIN-03-TF: admin ditolak menyetujui akun PP kedua saat PP aktif sudah ada', function () {
    $admin = makeSimPbjUser('admin');
    makeSimPbjUser('pp', ['username' => 'pp_existing']);
    $pending = makeSimPbjUser('user', [
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);
    $ppRole = Role::where('nama_role', 'pp')->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.persetujuan-registrasi.index'))
        ->post(route('admin.persetujuan-registrasi.acc', $pending), [
            'id_role' => $ppRole->id,
        ])
        ->assertRedirect(route('admin.persetujuan-registrasi.index'))
        ->assertSessionHasErrors([
            'id_role' => 'Batasan institusi: Hanya diizinkan 1 akun Pejabat Pengadaan (PP) aktif di institusi.',
        ]);

    expect($pending->fresh()->status_registrasi)->toBe(User::STATUS_REGISTRASI_MENUNGGU);
});

/**
 * Menguji penolakan pendaftaran akun baru oleh Admin beserta penyimpanan alasan.
 *
 * Parameter    : Pendaftar baru ditolak dengan catatan alasan resmi.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-04-TP`
 */
test('ADMIN-04-TP: admin menolak pendaftaran pengguna baru dengan catatan alasan', function () {
    Mail::fake();
    $admin = makeSimPbjUser('admin');
    $pending = makeSimPbjUser('user', [
        'username' => 'akun_asing',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    $this->actingAs($admin)
        ->post(route('admin.persetujuan-registrasi.tolak', $pending), [
            'alasan_penolakan' => 'NIP tidak terdaftar pada data kepegawaian resmi PNJ.',
        ])
        ->assertRedirect(route('admin.persetujuan-registrasi.index'))
        ->assertSessionHas('success');

    $pending->refresh();
    expect($pending->status_registrasi)->toBe(User::STATUS_REGISTRASI_DITOLAK)
        ->and($pending->status_aktif)->toBeFalse()
        ->and($pending->alasan_penolakan)->toBe('NIP tidak terdaftar pada data kepegawaian resmi PNJ.');
});

/**
 * Menguji kewajiban mengisi alasan saat Admin menolak pendaftaran akun baru.
 *
 * Parameter    : `alasan_penolakan` dikosongkan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-05-TF`
 */
test('ADMIN-05-TF: admin ditolak menolak pendaftar tanpa alasan penolakan', function () {
    $admin = makeSimPbjUser('admin');
    $pending = makeSimPbjUser('user', [
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    $this->actingAs($admin)
        ->from(route('admin.persetujuan-registrasi.index'))
        ->post(route('admin.persetujuan-registrasi.tolak', $pending), [
            'alasan_penolakan' => '',
        ])
        ->assertRedirect(route('admin.persetujuan-registrasi.index'))
        ->assertSessionHasErrors([
            'alasan_penolakan' => 'Catatan alasan penolakan pendaftaran wajib diisi oleh Administrator.',
        ]);
});

/**
 * Menguji halaman master manajemen pengguna memuat tabel, statistik, dan filter.
 *
 * Parameter    : Akun admin aktif dan beberapa pengguna lintas peran.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-06-TP`
 */
test('ADMIN-06-TP: menampilkan halaman master manajemen pengguna', function () {
    $admin = makeSimPbjUser('admin');
    $target = makeSimPbjUser('ppbj', ['nama' => 'Koordinator PPBJ Uji']);

    $this->actingAs($admin)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertSee($target->nama)
        ->assertSee('Total');
});

/**
 * Menguji pembuatan akun pengguna baru langsung aktif oleh Admin dan pencatatan AuditLog.
 *
 * Parameter    : Payload lengkap akun baru `rahmat_staff` dengan peran `staff_bidang_2`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-07-TP`
 */
test('ADMIN-07-TP: admin membuat akun pengguna baru langsung aktif', function () {
    $admin = makeSimPbjUser('admin');
    $role = Role::where('nama_role', 'staff_bidang_2')->firstOrFail();

    $this->actingAs($admin)
        ->post(route('admin.users.store'), [
            'nip' => '198909092015011003',
            'nama' => 'Rahmat Staff Baru, S.T.',
            'username' => 'rahmat_staff',
            'email' => 'rahmat@pnj.ac.id',
            'password' => 'password123',
            'jabatan' => 'Staff Bidang II',
            'id_role' => $role->id,
            'kode_unit' => 'B2',
            'no_hp' => '081233445599',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHas('success');

    $created = User::where('username', 'rahmat_staff')->firstOrFail();
    expect($created->status_aktif)->toBeTrue()
        ->and($created->status_registrasi)->toBe(User::STATUS_REGISTRASI_DISETUJUI)
        ->and(Hash::check('password123', $created->password))->toBeTrue();

    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'CREATE',
        'nama_entitas' => 'users',
        'id_entitas' => (string) $created->id_user,
    ]);
});

/**
 * Menguji penolakan pembuatan akun baru oleh Admin jika NIP/username/email duplikat.
 *
 * Parameter    : NIP milik akun Admin aktif.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=ADMIN-08-TF`
 */
test('ADMIN-08-TF: pembuatan akun baru gagal karena NIP duplikat', function () {
    $admin = makeSimPbjUser('admin', ['nip' => '198000002005011000']);
    $role = Role::where('nama_role', 'user')->firstOrFail();

    $this->actingAs($admin)
        ->from(route('admin.users.index'))
        ->post(route('admin.users.store'), [
            'nip' => '198000002005011000',
            'nama' => 'Duplikat NIP',
            'username' => 'duplikat_nip_user',
            'email' => 'duplikat@pnj.ac.id',
            'password' => 'password123',
            'jabatan' => 'Dosen',
            'id_role' => $role->id,
            'kode_unit' => 'TIK',
            'no_hp' => '081200000011',
        ])
        ->assertRedirect(route('admin.users.index'))
        ->assertSessionHasErrors(['nip']);
});
