<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji registrasi pegawai baru, validasi duplikasi/password, login Google OAuth tertaut dan belum tertaut, serta halaman lupa kata sandi (AUTH-11-TP s.d. AUTH-14-TB, AUTH-17-TA s.d. AUTH-19-TP).
 */

use App\Models\NotifikasiUser;
use App\Models\User;
use Illuminate\Support\Facades\Mail;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;

/**
 * Menguji pendaftaran akun pegawai baru yang tersimpan dalam status menunggu verifikasi dan mengirim notifikasi ke Admin.
 *
 * Parameter    : Payload registrasi lengkap dengan unit kerja valid `TIK`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-11-TP`
 */
test('AUTH-11-TP: pendaftaran akun pegawai baru valid menunggu persetujuan admin', function () {
    Mail::fake();
    $admin = makeSimPbjUser('admin');

    $response = $this->post(route('register'), [
        'nip' => '199512122020121005',
        'username' => 'admin_baru',
        'email' => 'adminbaru@pnj.ac.id',
        'nama' => 'Budi Santoso, M.T.',
        'jabatan' => 'Admin TIK',
        'kode_unit' => 'TIK',
        'no_hp' => '081233445566',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('login'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('users', [
        'nip' => '199512122020121005',
        'username' => 'admin_baru',
        'email' => 'adminbaru@pnj.ac.id',
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    // memastikan Administrator menerima notifikasi in-app atas pendaftar baru.
    expect(NotifikasiUser::where('id_user', $admin->id_user)->exists())->toBeTrue();
});

/**
 * Menguji penolakan registrasi ketika NIP, username, atau email sudah terdaftar di sistem.
 *
 * Parameter    : NIP dan email duplikat dari akun aktif yang sudah ada.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-12-TF`
 */
test('AUTH-12-TF: registrasi gagal karena NIP atau email sudah digunakan', function () {
    makeSimPbjUser('user', [
        'nip' => '198501012010011001',
        'username' => 'user_pengaju',
        'email' => 'pengaju@pnj.ac.id',
    ]);

    $response = $this->from(route('register'))->post(route('register'), [
        'nip' => '198501012010011001',
        'username' => 'user_pengaju',
        'email' => 'pengaju@pnj.ac.id',
        'nama' => 'Duplikat Pengaju',
        'jabatan' => 'Dosen',
        'kode_unit' => 'TIK',
        'no_hp' => '081233445566',
        'password' => 'password123',
        'password_confirmation' => 'password123',
    ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors(['nip', 'username', 'email']);
});

/**
 * Menguji penolakan registrasi jika konfirmasi kata sandi tidak cocok.
 *
 * Parameter    : `password` dan `password_confirmation` berbeda.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-13-TF`
 */
test('AUTH-13-TF: registrasi gagal karena konfirmasi password tidak sesuai', function () {
    seedSimPbjRbac();

    $response = $this->from(route('register'))->post(route('register'), [
        'nip' => '199501012020011099',
        'username' => 'user_beda_pass',
        'email' => 'bedapass@pnj.ac.id',
        'nama' => 'Penguji Beda Password',
        'jabatan' => 'Staff',
        'kode_unit' => 'TIK',
        'no_hp' => '081233445500',
        'password' => 'password123',
        'password_confirmation' => 'passwordBeda',
    ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors(['password']);
});

/**
 * Menguji batas minimal 6 karakter pada kata sandi registrasi akun baru.
 *
 * Parameter    : Kata sandi sepanjang 5 karakter (`12345`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-14-TB`
 */
test('AUTH-14-TB: registrasi gagal karena panjang password kurang dari 6 karakter', function () {
    seedSimPbjRbac();

    $response = $this->from(route('register'))->post(route('register'), [
        'nip' => '199501012020011098',
        'username' => 'user_pendek',
        'email' => 'pendek@pnj.ac.id',
        'nama' => 'Penguji Pendek',
        'jabatan' => 'Staff',
        'kode_unit' => 'TIK',
        'no_hp' => '081233445501',
        'password' => '12345',
        'password_confirmation' => '12345',
    ]);

    $response->assertRedirect(route('register'))
        ->assertSessionHasErrors(['password']);
});

/**
 * Menguji login melalui callback Google OAuth untuk akun lokal yang `google_id`-nya sudah ditautkan.
 *
 * Parameter    : Mock driver Socialite Google yang mengembalikan identitas tertaut.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-17-TA`
 */
test('AUTH-17-TA: login Google OAuth berhasil untuk akun yang sudah ditautkan', function () {
    $user = makeSimPbjUser('user', [
        'google_id' => 'google-123456',
        'google_email' => 'user_tertaut@gmail.com',
        'google_linked_at' => now(),
    ]);

    $socialUser = Mockery::mock(SocialiteUserContract::class);
    $socialUser->shouldReceive('getId')->andReturn('google-123456');
    $socialUser->shouldReceive('getEmail')->andReturn('user_tertaut@gmail.com');
    $socialUser->shouldReceive('getAvatar')->andReturn('https://example.com/avatar.png');

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('redirectUrl')->with(route('auth.google.callback'))->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $response = $this->get(route('auth.google.callback'));

    $response->assertRedirect(route('dashboard'));
    $this->assertAuthenticatedAs($user);
});

/**
 * Menguji penolakan login Google OAuth apabila akun Google belum pernah ditautkan (anti auto-provisioning).
 *
 * Parameter    : Mock driver Socialite Google yang mengembalikan `google_id` asing.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-18-TA`
 */
test('AUTH-18-TA: login Google OAuth ditolak jika akun belum ditautkan', function () {
    seedSimPbjRbac();

    $socialUser = Mockery::mock(SocialiteUserContract::class);
    $socialUser->shouldReceive('getId')->andReturn('google-asing-999');
    $socialUser->shouldReceive('getEmail')->andReturn('orang_luar@gmail.com');
    $socialUser->shouldReceive('getAvatar')->andReturn(null);

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('redirectUrl')->with(route('auth.google.callback'))->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $response = $this->get(route('auth.google.callback'));

    // mencegah auto-registrasi tanpa persetujuan NIP dan penetapan role oleh Admin.
    $response->assertRedirect(route('login'))
        ->assertSessionHas('error', fn (string $msg): bool => str_contains($msg, 'belum ditautkan ke akun SIM-PBJ'));
    $this->assertGuest();
});

/**
 * Menguji layanan lupa kata sandi sesuai implementasi aktual PasswordRecoveryResetService (selisih terhadap teks lama Excel v0.1.1 dicatat di dokumen revisi).
 *
 * Parameter    : Kunjungan GET ke `forgot-password` dan POST email akun aktif.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AUTH-19-TP`
 */
test('AUTH-19-TP: layanan lupa password membuka formulir dan memproses permintaan reset', function () {
    Mail::fake();
    $user = makeSimPbjUser('user', ['email' => 'pengaju.reset@pnj.ac.id']);

    $this->get(route('password.request'))
        ->assertOk()
        ->assertSee('Lupa');

    $this->from(route('password.request'))
        ->post(route('password.email'), ['email' => $user->email])
        ->assertRedirect(route('password.request'))
        ->assertSessionHas('status', fn (string $msg): bool => str_contains($msg, 'Tautan pengaturan ulang kata sandi telah dikirim'));
});
