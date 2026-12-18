<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji tampilan biodata profil, pembaruan data dasar, validasi email, serta unggah dan hapus foto profil (PROF-01-TP s.d. PROF-08-TP).
 */

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji halaman profil menampilkan informasi utama pengguna yang sedang login.
 *
 * Parameter    : Akun pengusul aktif dengan NIP, email, jabatan, no HP, dan unit kerja.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-01-TP`
 */
test('PROF-01-TP: menampilkan informasi profil pengguna login', function () {
    $user = makeSimPbjUser('user', [
        'nama' => 'Dr. Ir. Maulana Pengaju, M.T.',
        'nip' => '198501012010011001',
        'email' => 'pengaju@pnj.ac.id',
        'no_hp' => '081234567890',
        'jabatan' => 'Ketua Jurusan TIK',
    ]);

    $this->actingAs($user)
        ->get(route('profile.index'))
        ->assertOk()
        ->assertSee('Dr. Ir. Maulana Pengaju, M.T.')
        ->assertSee('198501012010011001')
        ->assertSee('pengaju@pnj.ac.id')
        ->assertSee('081234567890')
        ->assertSee('Ketua Jurusan TIK')
        ->assertSee('Google');
});

/**
 * Menguji pembaruan data biodata dasar profil pengguna.
 *
 * Parameter    : Nama baru, nomor HP baru, jabatan baru, dan email milik pengguna sendiri.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-02-TP`
 */
test('PROF-02-TP: perbarui data profil dasar berhasil tersimpan', function () {
    $user = makeSimPbjUser('user', ['email' => 'pengaju@pnj.ac.id']);

    $response = $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => 'Maulana Pengaju Update, M.T.',
            'email' => 'pengaju@pnj.ac.id',
            'no_hp' => '081299887766',
            'jabatan' => 'Ketua Jurusan TIK Periode 2026',
        ]);

    $response->assertRedirect(route('profile.index'))
        ->assertSessionHas('success', 'Data profil Anda berhasil diperbarui.');

    $this->assertDatabaseHas('users', [
        'id_user' => $user->id_user,
        'nama' => 'Maulana Pengaju Update, M.T.',
        'no_hp' => '081299887766',
        'jabatan' => 'Ketua Jurusan TIK Periode 2026',
    ]);
});

/**
 * Menguji penolakan pembaruan email dengan format yang tidak sah.
 *
 * Parameter    : Alamat email `emailbukanformat`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-03-TF`
 */
test('PROF-03-TF: perbarui email dengan format tidak valid ditolak', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => 'emailbukanformat',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors(['email']);
});

/**
 * Menguji penolakan pembaruan email apabila alamat sudah dimiliki akun lain.
 *
 * Parameter    : Email milik akun Administrator (`admin@pnj.ac.id`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-04-TF`
 */
test('PROF-04-TF: perbarui email menggunakan email pengguna lain ditolak', function () {
    makeSimPbjUser('admin', ['email' => 'admin@pnj.ac.id']);
    $user = makeSimPbjUser('user', ['email' => 'pengaju@pnj.ac.id']);

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => 'admin@pnj.ac.id',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors(['email']);
});

/**
 * Menguji unggah foto profil berformat PNG di bawah batas 2 MB ke disk publik `profil/`.
 *
 * Parameter    : Berkas gambar PNG sintetis berukuran 309 KB.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-05-TP`
 */
test('PROF-05-TP: unggah foto profil valid tersimpan di disk public', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');
    $file = UploadedFile::fake()->image('maulana.png', 300, 300)->size(309);

    $response = $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => $file,
        ]);

    $response->assertRedirect(route('profile.index'))
        ->assertSessionHas('success');

    $user->refresh();
    expect($user->foto_profil)->not->toBeNull()
        ->and(str_starts_with($user->foto_profil, 'profil/'))->toBeTrue();
    Storage::disk('public')->assertExists($user->foto_profil);
});

/**
 * Menguji penolakan unggah foto profil jika berkas yang dikirim berformat PDF.
 *
 * Parameter    : Berkas PDF palsu dikirim pada field `foto_profil`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-06-TF`
 */
test('PROF-06-TF: unggah foto profil format terlarang ditolak', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => fakePdfUpload('dokumen.pdf'),
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors(['foto_profil']);
});

/**
 * Menguji batas maksimal ukuran unggah foto profil sebesar 2048 KB.
 *
 * Parameter    : Berkas JPG sintetis berukuran 3584 KB (3,5 MB).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-07-TB`
 */
test('PROF-07-TB: unggah foto profil melebihi 2048 KB ditolak', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');
    $oversized = UploadedFile::fake()->image('gambar_besar.jpg', 800, 800)->size(3584);

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => $oversized,
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors(['foto_profil']);
});

/**
 * Menguji penghapusan foto profil fisik dari disk publik dan pengembalian nilai kolom menjadi null.
 *
 * Parameter    : Flag `hapus_foto = 1` saat pengguna sudah memiliki foto tersimpan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PROF-08-TP`
 */
test('PROF-08-TP: hapus foto profil menghapus berkas storage dan mereset kolom', function () {
    Storage::fake('public');
    $path = 'profil/avatar-lama.png';
    Storage::disk('public')->put($path, 'konten-gambar');

    $user = makeSimPbjUser('user', ['foto_profil' => $path]);

    $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => $user->email,
            'hapus_foto' => '1',
        ])
        ->assertRedirect(route('profile.index'))
        ->assertSessionHas('success');

    $user->refresh();
    expect($user->foto_profil)->toBeNull();
    Storage::disk('public')->assertMissing($path);
});
