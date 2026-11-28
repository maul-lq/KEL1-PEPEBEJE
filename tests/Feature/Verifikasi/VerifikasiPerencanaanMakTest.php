<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji validasi duplikat kode MAK pada Bagian Perencanaan serta penyembunyian form mutasi untuk peran kustom baca-saja.
 */

use App\Models\AnggaranMAK;
use App\Models\Permission;
use App\Models\PermohonanPengadaan;
use App\Models\Role;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan kode MAK duplikat ditolak dengan pesan error spesifik serta membuka ulang modal tambah MAK.
 */
it('rejects duplicate kode_mak on /verifikasi/perencanaan/mak/store and renders validation error with modal reopened', function (): void {
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => '521211.TIK.2026',
        'uraian_mak' => 'Belanja Bahan Operasional TIK',
        'sumber_dana' => 'BOPTN',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 200000000,
        'sisa_pagu_mak' => 200000000,
        'is_locked' => false,
    ]);

    $response = $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak.store'), [
            'from_tambah_mak_modal' => '1',
            'kode_mak' => '521211.TIK.2026',
            'sumber_dana' => 'PNBP',
            'uraian_mak' => 'Duplikat Pos Anggaran TIK',
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 150000000,
            'catatan_mak' => 'Uji duplikat kode MAK',
        ]);

    $response->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHasErrors([
            'kode_mak' => 'The kode mak has already been taken.',
        ]);

    expect(AnggaranMAK::where('kode_mak', '521211.TIK.2026')->count())->toBe(1);

    $this->actingAs($perencanaan)
        ->followingRedirects()
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak.store'), [
            'from_tambah_mak_modal' => '1',
            'kode_mak' => '521211.TIK.2026',
            'sumber_dana' => 'PNBP',
            'uraian_mak' => 'Duplikat Pos Anggaran TIK',
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 150000000,
            'catatan_mak' => 'Uji duplikat kode MAK',
        ])
        ->assertOk()
        ->assertSee('The kode mak has already been taken.')
        ->assertSee('Duplikat Pos Anggaran TIK')
        ->assertSee('id="modal-tambah-mak"', false)
        ->assertSee('data-show="1"', false);
});

/**
 * Memastikan form keputusan Wadir II dan form mutasi MAK Perencanaan disembunyikan bagi peran
 * kustom yang hanya memegang izin baca-saja tanpa izin eksekusi.
 */
it('hides decision and budget mutation forms when custom roles only hold view permissions', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => '521211.VIEW.2026',
        'uraian_mak' => 'Belanja Pemeliharaan Lab',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 100000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '018/PL4.TIK/PPBJ/2026',
        'perihal' => 'Pengadaan Modul Praktikum IoT',
        'judul_pengadaan' => 'Pengadaan Modul Praktikum IoT',
        'anggaran_diajukan' => 40000000,
        'estimasi_total_pagu' => 40000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => '521211.VIEW.2026',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $wadirViewRole = Role::create([
        'nama_role' => 'pemantau_wadir2',
        'label' => 'Pemantau Antrean Wadir II',
    ]);
    $wadirViewRole->permissions()->attach(
        Permission::where('nama_permission', 'verifikasi.wadir_2_view')->value('id')
    );
    $wadirViewer = User::factory()->withRole($wadirViewRole->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $this->actingAs($wadirViewer)
        ->get(route('verifikasi.wadir-2'))
        ->assertSee($permohonan->nomor_surat)
        ->assertSee('mode baca-saja')
        ->assertDontSee('Simpan Keputusan Eksekutif Wadir II');

    $this->actingAs($wadirViewer)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertForbidden();

    $makViewRole = Role::create([
        'nama_role' => 'pemantau_anggaran',
        'label' => 'Pemantau Pos Anggaran',
    ]);
    $makViewRole->permissions()->attach(
        Permission::where('nama_permission', 'anggaran.mak_view')->value('id')
    );
    $makViewer = User::factory()->withRole($makViewRole->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $this->actingAs($makViewer)
        ->get(route('verifikasi.perencanaan'))
        ->assertSee('521211.VIEW.2026')
        ->assertDontSee('+ Tambah Pos Anggaran')
        ->assertDontSee('Proses Pemecahan (Split) Berkas Permohonan')
        ->assertDontSee('Kunci Pos Anggaran');
});
