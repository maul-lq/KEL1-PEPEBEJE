<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pembaruan kata sandi aman, penautan/pemutusan akun Google OAuth, serta penghapusan akun mandiri (PROF-09-TP s.d. PROF-17-TP).
 */

use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Laravel\Socialite\Contracts\Provider;
use Laravel\Socialite\Contracts\User as SocialiteUserContract;
use Laravel\Socialite\Facades\Socialite;

/**
 * Menguji penggantian password profil berhasil dan menyimpan hash baru.
 *
 * Parameter    : Password lama cocok, password baru 17 karakter, dan konfirmasi identik.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-09-TP`
 */
test('PROF-09-TP: ubah password akun berhasil dengan data valid', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.password.update'), [
            'old_password' => 'password123',
            'new_password' => 'PasswordBaru2026!',
            'confirm_password' => 'PasswordBaru2026!',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('success', 'Password berhasil diubah!');

    expect(Hash::check('PasswordBaru2026!', $user->fresh()->password))->toBeTrue();
});

/**
 * Menguji penolakan ganti password ketika kata sandi lama tidak cocok.
 *
 * Parameter    : `old_password` salah.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-10-TF`
 */
test('PROF-10-TF: ubah password gagal karena password lama salah', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.password.update'), [
            'old_password' => 'passwordSalahTotal',
            'new_password' => 'PasswordBaru2026!',
            'confirm_password' => 'PasswordBaru2026!',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('error', 'Password lama yang Anda masukkan salah.');
});

/**
 * Menguji batas minimal 8 karakter pada perubahan kata sandi profil.
 *
 * Parameter    : `new_password` sepanjang 7 karakter (`Pass123`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-11-TB`
 */
test('PROF-11-TB: ubah password gagal karena kurang dari 8 karakter', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.password.update'), [
            'old_password' => 'password123',
            'new_password' => 'Pass123',
            'confirm_password' => 'Pass123',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors([
            'new_password' => 'Password baru minimal harus 8 karakter.',
        ]);
});

/**
 * Menguji aturan kata sandi baru wajib berbeda dari kata sandi lama.
 *
 * Parameter    : `new_password` sama persis dengan `old_password`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-12-TF`
 */
test('PROF-12-TF: ubah password gagal karena sama dengan password lama', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.password.update'), [
            'old_password' => 'password123',
            'new_password' => 'password123',
            'confirm_password' => 'password123',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors([
            'new_password' => 'Password baru harus berbeda dari password lama.',
        ]);
});

/**
 * Menguji penolakan perubahan password saat konfirmasi tidak cocok.
 *
 * Parameter    : `new_password` berbeda dengan `confirm_password`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-13-TF`
 */
test('PROF-13-TF: ubah password gagal karena konfirmasi password tidak cocok', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.password.update'), [
            'old_password' => 'password123',
            'new_password' => 'PasswordBaru2026!',
            'confirm_password' => 'BedaKonfirmasi2026!',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors([
            'confirm_password' => 'Konfirmasi password tidak cocok dengan password baru.',
        ]);
});

/**
 * Menguji penautan akun Google OAuth ke profil pengguna aktif.
 *
 * Parameter    : Callback `profile.google.callback` dengan mock Socialite Google.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-14-TP`
 */
test('PROF-14-TP: tautkan akun Google OAuth pada halaman profil', function () {
    $user = makeSimPbjUser('user');

    $socialUser = Mockery::mock(SocialiteUserContract::class);
    $socialUser->shouldReceive('getId')->andReturn('google-link-777');
    $socialUser->shouldReceive('getEmail')->andReturn('user.dinas@gmail.com');
    $socialUser->shouldReceive('getAvatar')->andReturn('https://example.com/photo.jpg');

    $provider = Mockery::mock(Provider::class);
    $provider->shouldReceive('redirectUrl')->with(route('profile.google.callback'))->andReturnSelf();
    $provider->shouldReceive('user')->andReturn($socialUser);

    Socialite::shouldReceive('driver')->with('google')->andReturn($provider);

    $this->actingAs($user)
        ->get(route('profile.google.callback'))
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('success');

    $user->refresh();
    expect($user->google_id)->toBe('google-link-777')
        ->and($user->google_email)->toBe('user.dinas@gmail.com')
        ->and($user->google_linked_at)->not->toBeNull();
});

/**
 * Menguji pemutusan tautan akun Google OAuth dari profil pengguna.
 *
 * Parameter    : Permintaan POST ke `profile.google.unlink` untuk akun yang sedang tertaut.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-15-TP`
 */
test('PROF-15-TP: putuskan tautan akun Google OAuth', function () {
    $user = makeSimPbjUser('user', [
        'google_id' => 'google-link-888',
        'google_email' => 'user.dinas@gmail.com',
        'google_linked_at' => now(),
    ]);

    $this->actingAs($user)
        ->post(route('profile.google.unlink'))
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('success', fn (string $msg): bool => str_contains($msg, 'Tautan akun Google berhasil diputuskan'));

    $user->refresh();
    expect($user->google_id)->toBeNull()
        ->and($user->google_email)->toBeNull();
});

/**
 * Menguji kegagalan penghapusan akun mandiri apabila password konfirmasi keliru.
 *
 * Parameter    : `password_konfirmasi` salah.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-16-TF`
 */
test('PROF-16-TF: hapus akun mandiri gagal jika password konfirmasi salah', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->delete(route('profile.destroy'), [
            'password_konfirmasi' => 'passwordSalah',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('error', 'Password konfirmasi salah. Akun gagal dihapus.');

    $this->assertModelExists($user);
});

/**
 * Menguji penghapusan akun mandiri lengkap dengan penghapusan foto profil dan logout sesi.
 *
 * Parameter    : `password_konfirmasi` benar (`password123`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-17-TP`
 */
test('PROF-17-TP: hapus akun mandiri berhasil dengan password konfirmasi benar', function () {
    Storage::fake('public');
    $path = 'profil/hapus-akun.png';
    Storage::disk('public')->put($path, 'data-foto');

    $user = makeSimPbjUser('user', ['foto_profil' => $path]);

    $this->actingAs($user)
        ->delete(route('profile.destroy'), [
            'password_konfirmasi' => 'password123',
        ])
        ->assertRedirect(route('login'))
        ->assertSessionHas('status', 'Akun Anda telah berhasil dihapus.');

    $this->assertModelMissing($user);
    Storage::disk('public')->assertMissing($path);
    $this->assertGuest();
});
