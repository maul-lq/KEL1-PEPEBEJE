<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji rute alur usulan langsung ke Perencanaan, status baca-saja Staf Bidang 2, serta pemisahan izin persetujuan awal PPK dan reviu dokumen paket.
 */

use App\Models\AnggaranMAK;
use App\Models\Permission;
use App\Models\PermohonanPengadaan;
use App\Models\Role;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan usulan baru masuk langsung ke Bagian Perencanaan, Staf Bidang 2 hanya melihat
 * data tanpa form verifikasi/penerusan, dan Wadir 2 + PPK awal memutuskan secara paralel.
 */
it('routes submitted proposals directly to perencanaan and keeps staff_bidang_2 strictly read only', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $staffB2 = User::where('username', 'staff_b2')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-2026-ALUR',
        'uraian_mak' => 'Belanja Peralatan Lab',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 300000000,
        'sisa_pagu_mak' => 300000000,
        'is_locked' => false,
    ]);

    expect(Route::has('verifikasi.bidang-2.teruskan'))->toBeFalse();

    $this->actingAs($pengaju)
        ->post(route('permohonan.store'), [
            'nomor_surat' => 'SRT-ALUR-001',
            'perihal' => 'Pengadaan Switch Jaringan',
            'tujuan_pengadaan_ringkas' => 'Kebutuhan jaringan gedung kuliah',
            'anggaran_diajukan' => 80000000,
            'kode_unit' => $pengaju->kode_unit,
        ])
        ->assertRedirect(route('permohonan.index'));

    $permohonan = PermohonanPengadaan::where('nomor_surat', 'SRT-ALUR-001')->firstOrFail();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIAJUKAN)
        ->and($permohonan->hitungTahapSiklus())->toBe(1)
        ->and(VerifikasiParalel::where('nomor_surat', 'SRT-ALUR-001')->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)->exists())->toBeTrue()
        ->and(VerifikasiParalel::where('nomor_surat', 'SRT-ALUR-001')->where('role_verifikator', VerifikasiParalel::ROLE_STAFF_BIDANG_2)->exists())->toBeFalse();

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['status' => 'diajukan']))
        ->assertOk()
        ->assertSee('SRT-ALUR-001')
        ->assertSee('Diajukan');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['status' => 'reviu_paralel']))
        ->assertOk()
        ->assertDontSee('SRT-ALUR-001');

    // memverifikasi sifat baca-saja Staf Bidang 2 di seluruh tampilan agar tidak ada celah meneruskan atau mengunggah memo.
    $this->actingAs($staffB2)
        ->get(route('verifikasi.bidang-2'))
        ->assertOk()
        ->assertSee('SRT-ALUR-001')
        ->assertDontSee('Form Verifikasi Staf Bidang 2')
        ->assertDontSee('Unggah Dokumen Fisik Memo Cek Anggaran')
        ->assertDontSee('verifikasi/bidang-2/teruskan');

    $this->actingAs($staffB2)
        ->get(route('permohonan.index'))
        ->assertOk()
        ->assertDontSee('Form Verifikasi Staf Bidang 2')
        ->assertDontSee('Proses Telaah');

    $this->actingAs($staffB2)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertOk()
        ->assertDontSee('Form Verifikasi Staf Bidang 2')
        ->assertDontSee('verifikasi/bidang-2/teruskan');

    $this->actingAs($wadir)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('error');

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => 'MAK-2026-ALUR',
            'nominal_alokasi' => 80000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'));

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK)
        ->and((int) $permohonan->fresh()->id_user_ppk_awal)->toBe((int) $ppk->id_user);

    $this->actingAs($wadir)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'));

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK);

    $this->actingAs($ppk)
        ->from(route('verifikasi.ppk'))
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertRedirect(route('verifikasi.ppk'));

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI);
});

/**
 * Memastikan izin `verifikasi.ppk_approve` terpisah ketat dari `reviu.ppk` serta izin duplikat `lihat_pp` sudah dihapus.
 */
it('separates initial ppk approval permission from packet document review and merges duplicate lihat_pp', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    expect(Permission::where('nama_permission', 'lihat_pp')->exists())->toBeFalse()
        ->and(Permission::where('nama_permission', 'pp.monitoring_aktivitas')->exists())->toBeTrue();

    $verifPpkPerm = Permission::where('nama_permission', 'verifikasi.ppk_approve')->firstOrFail();
    $reviuPpkPerm = Permission::where('nama_permission', 'reviu.ppk')->firstOrFail();

    expect($verifPpkPerm->kategori_modul)->toBe('Verifikasi')
        ->and($reviuPpkPerm->kategori_modul)->toBe('Pengadaan');

    $roleAwalOnly = Role::create([
        'nama_role' => 'ppk_awal_custom',
        'label' => 'Penyetuju Usulan Awal PPK',
    ]);
    $roleAwalOnly->permissions()->attach($verifPpkPerm->id);

    $userAwalOnly = User::factory()->withRole($roleAwalOnly->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $this->actingAs($userAwalOnly)
        ->get(route('verifikasi.ppk'))
        ->assertOk();

    $this->actingAs($userAwalOnly)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertStatus(403);

    $roleDokumenOnly = Role::create([
        'nama_role' => 'ppk_dokumen_custom',
        'label' => 'Penyetuju Dokumen Paket PPK',
    ]);
    $roleDokumenOnly->permissions()->attach($reviuPpkPerm->id);

    $userDokumenOnly = User::factory()->withRole($roleDokumenOnly->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $this->actingAs($userDokumenOnly)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertOk();

    $this->actingAs($userDokumenOnly)
        ->get(route('verifikasi.ppk'))
        ->assertStatus(403);
});
