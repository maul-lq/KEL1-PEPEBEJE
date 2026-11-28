<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji validasi batas maksimum ukuran foto profil 2048 KB pada halaman `/profil` beserta kemunculan peringatan dan pembukaan ulang modal.
 */

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan unggahan foto profil melebihi 2048 KB ditolak dengan pesan validasi baku
 * baik dari modal Edit Profil maupun unggah langsung dari kartu profil.
 */
it('displays validation warning on /profil when uploaded foto_profil exceeds 2048 kb', function (): void {
    Storage::fake('public');

    $user = User::where('username', 'user_pengaju')->firstOrFail();
    $oversizedImage = UploadedFile::fake()->image('gambar_besar.jpg')->size(3584);

    $responseFromModal = $this->actingAs($user)
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'from_edit_modal' => '1',
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => $oversizedImage,
        ]);

    $responseFromModal->assertRedirect(route('profile.index'))
        ->assertSessionHasErrors([
            'foto_profil' => 'The foto profil field must not be greater than 2048 kilobytes.',
        ]);

    expect($user->fresh()->foto_profil)->toBeNull();

    $this->actingAs($user)
        ->followingRedirects()
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'from_edit_modal' => '1',
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => UploadedFile::fake()->image('gambar_besar.jpg')->size(3584),
        ])
        ->assertOk()
        ->assertSee('The foto profil field must not be greater than 2048 kilobytes.')
        ->assertSee('data-edit-modal-open="1"', false);

    $this->actingAs($user)
        ->followingRedirects()
        ->from(route('profile.index'))
        ->put(route('profile.update'), [
            'nama' => $user->nama,
            'email' => $user->email,
            'foto_profil' => UploadedFile::fake()->image('gambar_besar.jpg')->size(3584),
        ])
        ->assertOk()
        ->assertSee('The foto profil field must not be greater than 2048 kilobytes.')
        ->assertSee('data-edit-modal-open="0"', false);
});
