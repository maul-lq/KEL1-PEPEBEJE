<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji skenario masuk multi-identitas, ingat saya, validasi gagal, guard status akun, logout, dan session timeout 15 menit (AUTH-01-TP s.d. AUTH-10-TA, AUTH-15-TP, AUTH-16-TW).
 */

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;

beforeEach(function () {
    RateLimiter::clear('user_pengaju|127.0.0.1');
});

/**
 * Menguji login menggunakan username resmi agar pengguna diarahkan ke dashboard dengan pesan sapaan.
 *
 * Parameter    : Kredensial username aktif `user_pengaju` dan kata sandi valid.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-01-TP`
 */
test('AUTH-01-TP: login berhasil menggunakan username', function () {
    $user = makeSimPbjUser('user', ['username' => 'user_pengaju', 'nama' => 'Dr. Ir. Maulana Pengaju, M.T.']);

    $response = $this->post(route('login'), [
        'login' => 'user_pengaju',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('dashboard'))
        ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, 'Selamat datang kembali'));
    $this->assertAuthenticatedAs($user);
});

/**
 * Menguji login menggunakan NIP 18 digit sebagai identitas resmi pegawai PNJ.
 *
 * Parameter    : NIP terdaftar `198501012010011001` dan kata sandi valid.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-02-TP`
 */
test('AUTH-02-TP: login berhasil menggunakan NIP 18 digit', function () {
    $user = makeSimPbjUser('user', ['nip' => '198501012010011001']);

    $response = $this->post(route('login'), [
        'login' => '198501012010011001',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

/**
 * Menguji login menggunakan alamat email dinas PNJ (case-insensitive).
 *
 * Parameter    : Email terdaftar `pengaju@pnj.ac.id` dan kata sandi valid.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-03-TP`
 */
test('AUTH-03-TP: login berhasil menggunakan email dinas PNJ', function () {
    $user = makeSimPbjUser('user', ['email' => 'pengaju@pnj.ac.id']);

    $response = $this->post(route('login'), [
        'login' => 'pengaju@pnj.ac.id',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

/**
 * Menguji pembuatan cookie ingat saya (remember_token) ketika kotak centang Remember Me aktif.
 *
 * Parameter    : Username `ppbj`, kata sandi valid, dan flag `remember = 1`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-04-TP`
 */
test('AUTH-04-TP: fitur ingat saya membuat cookie remember saat login', function () {
    $user = makeSimPbjUser('ppbj', ['username' => 'ppbj']);

    $response = $this->post(route('login'), [
        'login' => 'ppbj',
        'password' => 'password123',
        'remember' => '1',
    ]);

    // memeriksa nama cookie recaller bawaan guard web untuk memastikan sesi ingat tersimpan di sisi browser.
    $response->assertRedirect(route('dashboard'))
        ->assertCookie(Auth::guard('web')->getRecallerName());
    $this->assertAuthenticatedAs($user);
});

/**
 * Menguji penolakan login ketika kata sandi tidak sesuai tanpa membuat sesi.
 *
 * Parameter    : Username valid dan kata sandi salah.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-05-TF`
 */
test('AUTH-05-TF: login gagal menggunakan password salah', function () {
    makeSimPbjUser('user', ['username' => 'user_pengaju']);

    $response = $this->from(route('login'))->post(route('login'), [
        'login' => 'user_pengaju',
        'password' => 'SalahPassword123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'login' => 'Kombinasi Username/NIP/Email dan password tidak sesuai.',
        ]);
    $this->assertGuest();
});

/**
 * Menguji penolakan login memakai identitas tak terdaftar dengan pesan seragam agar keberadaan akun tidak bocor.
 *
 * Parameter    : Username fiktif `akun_palsu_99`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-06-TF`
 */
test('AUTH-06-TF: login gagal menggunakan identitas tidak terdaftar', function () {
    $response = $this->from(route('login'))->post(route('login'), [
        'login' => 'akun_palsu_99',
        'password' => 'password123',
    ]);

    // mewajibkan pesan identik dengan kesalahan password guna mencegah enumerasi akun oleh pihak luar.
    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'login' => 'Kombinasi Username/NIP/Email dan password tidak sesuai.',
        ]);
    $this->assertGuest();
});

/**
 * Menguji validasi field wajib kosong pada formulir login.
 *
 * Parameter    : Field `login` dan `password` dikosongkan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-07-TB`
 */
test('AUTH-07-TB: validasi field wajib kosong pada formulir login', function () {
    $response = $this->from(route('login'))->post(route('login'), [
        'login' => '',
        'password' => '',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors(['login', 'password']);
    $this->assertGuest();
});

/**
 * Menguji penolakan login bagi akun yang masih menunggu persetujuan Administrator.
 *
 * Parameter    : Akun berstatus `menunggu_persetujuan` dan `status_aktif = false`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-08-TA`
 */
test('AUTH-08-TA: otorisasi login menolak akun menunggu persetujuan admin', function () {
    makeSimPbjUser('user', [
        'username' => 'arie_pending',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    $response = $this->from(route('login'))->post(route('login'), [
        'login' => 'arie_pending',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHas('warning', 'Pendaftaran akun Anda sedang menunggu verifikasi dan persetujuan dari Administrator.');
    $this->assertGuest();
});

/**
 * Menguji penolakan login akun yang telah ditolak Administrator beserta tampilan alasannya.
 *
 * Parameter    : Akun berstatus `ditolak` dengan teks alasan penolakan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-09-TA`
 */
test('AUTH-09-TA: otorisasi login menolak akun yang ditolak admin', function () {
    makeSimPbjUser('user', [
        'username' => 'pendaftar_ditolak',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_DITOLAK,
        'alasan_penolakan' => 'NIP tidak cocok dengan arsip kepegawaian.',
    ]);

    $response = $this->from(route('login'))->post(route('login'), [
        'login' => 'pendaftar_ditolak',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'login' => 'Pendaftaran akun Anda ditolak oleh Administrator. Alasan: NIP tidak cocok dengan arsip kepegawaian.',
        ]);
    $this->assertGuest();
});

/**
 * Menguji penolakan login akun yang telah disetujui namun sedang dinonaktifkan Admin.
 *
 * Parameter    : Akun berstatus `disetujui` dengan `status_aktif = false`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-10-TA`
 */
test('AUTH-10-TA: otorisasi login menolak akun yang dinonaktifkan', function () {
    makeSimPbjUser('user', [
        'username' => 'user_nonaktif',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_DISETUJUI,
    ]);

    $response = $this->from(route('login'))->post(route('login'), [
        'login' => 'user_nonaktif',
        'password' => 'password123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHasErrors([
            'login' => 'Akun Anda sedang dinonaktifkan oleh Administrator.',
        ]);
    $this->assertGuest();
});

/**
 * Menguji proses keluar sistem dan memastikan sesi terhapus sehingga halaman privat tidak bisa dibuka kembali.
 *
 * Parameter    : Aksi POST `/logout` dari pengguna terautentikasi.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-15-TP`
 */
test('AUTH-15-TP: logout menghancurkan sesi dan memblokir akses halaman privat', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->post(route('logout'))
        ->assertRedirect(route('login'))
        ->assertSessionHas('success', 'Anda telah berhasil keluar (logout).');

    $this->assertGuest();
    $this->get(route('permohonan.index'))->assertRedirect(route('login'));
});

/**
 * Menguji pemutusan sesi otomatis setelah tidak ada aktivitas melebihi 15 menit (900 detik).
 *
 * Parameter    : Session `last_activity` dimundurkan 901 detik sebelum mengakses `/permohonan`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-16-TW`
 */
test('AUTH-16-TW: sesi berakhir otomatis akibat inaktivitas melebihi 15 menit', function () {
    $user = makeSimPbjUser('user');

    // memundurkan last_activity ke 901 detik lalu untuk mensimulasikan jeda idle melampaui session.idle_timeout (15 menit).
    $response = $this->actingAs($user)
        ->withSession([
            'last_activity' => time() - 901,
            'verified_active_user_id' => $user->id_user,
        ])
        ->get(route('permohonan.index'));

    $response->assertRedirect(route('login'))
        ->assertSessionHas('warning', fn (string $msg): bool => str_contains($msg, 'Sesi Anda telah berakhir karena tidak ada aktivitas selama 15 menit'));
    $this->assertGuest();
});
