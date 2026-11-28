<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : memverifikasi isolasi statistik dashboard per izin RBAC serta proteksi middleware pada rute paket, laporan, dan dokumen PDF.
 */

use App\Models\PaketPengadaan;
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
 * Memastikan perhitungan statistik dashboard tidak mencampur data antar pengguna tanpa izin global
 * serta memblokir akses endpoint paket, laporan, dan PDF tanpa izin yang sah.
 */
it('protects paket, laporan, and pdf endpoints by rbac middleware and scopes dashboard statistics cleanly', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $pengajuLain = User::factory()->withRole(User::ROLE_USER)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $wadir = User::factory()->withRole(User::ROLE_WADIR_2)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::factory()->withRole(User::ROLE_PPK)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $perlengkapan = User::factory()->withRole(User::ROLE_PERLENGKAPAN)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $ownSurat = PermohonanPengadaan::create([
        'nomor_surat' => 'STAT-OWN-001',
        'perihal' => 'Pengadaan Own',
        'judul_pengadaan' => 'Pengadaan Own',
        'anggaran_diajukan' => 15000000,
        'estimasi_total_pagu' => 15000000,
        'status' => 'disetujui',
        'status_permohonan' => 'disetujui',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    PermohonanPengadaan::create([
        'nomor_surat' => 'STAT-ARCHIVED-001',
        'perihal' => 'Arsip Lama',
        'judul_pengadaan' => 'Arsip Lama',
        'anggaran_diajukan' => 10000000,
        'estimasi_total_pagu' => 10000000,
        'status' => 'digantikan_oleh_revisi',
        'status_permohonan' => 'digantikan_oleh_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $otherSurat = PermohonanPengadaan::create([
        'nomor_surat' => 'STAT-OTHER-002',
        'perihal' => 'Pengadaan Other',
        'judul_pengadaan' => 'Pengadaan Other',
        'anggaran_diajukan' => 250000000,
        'estimasi_total_pagu' => 250000000,
        'status' => 'disetujui',
        'status_permohonan' => 'disetujui',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengajuLain->kode_unit,
        'id_user' => $pengajuLain->id_user,
    ]);

    $paket1 = PaketPengadaan::create([
        'nomor_paket' => 'PKT-RBAC-001',
        'nama_paket' => 'Paket PPK 1',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 100000000,
        'nominal_harga_perkiraan' => 100000000,
        'alokasi_pagu_paket' => 100000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'status_paket' => 'terdaftar',
        'nomor_surat' => $ownSurat->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk1->id_user,
    ]);

    $paket2 = PaketPengadaan::create([
        'nomor_paket' => 'PKT-RBAC-002',
        'nama_paket' => 'Paket PPK 2',
        'jenis_pengadaan' => 'jasa',
        'nilai_hps' => 250000000,
        'nominal_harga_perkiraan' => 250000000,
        'alokasi_pagu_paket' => 250000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'status_paket' => 'terdaftar',
        'nomor_surat' => $otherSurat->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk2->id_user,
    ]);

    $expectedOwnPermohonan = PermohonanPengadaan::where('status_permohonan', '!=', 'digantikan_oleh_revisi')
        ->where('id_user', $pengaju->id_user)
        ->count();
    $expectedAllPermohonan = PermohonanPengadaan::where('status_permohonan', '!=', 'digantikan_oleh_revisi')
        ->count();
    $expectedOwnPaket = PaketPengadaan::whereHas('permohonan', fn ($q) => $q->where('id_user', $pengaju->id_user))->count();
    $expectedAllPaket = PaketPengadaan::count();
    $expectedPpk1Paket = PaketPengadaan::where('id_user_ppk', $ppk1->id_user)->count();

    expect($expectedOwnPermohonan)->toBeGreaterThanOrEqual(1)
        ->and($expectedAllPermohonan)->toBeGreaterThan($expectedOwnPermohonan)
        ->and($expectedOwnPaket)->toBeLessThan($expectedAllPaket);

    $this->actingAs($pengaju)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_permohonan'] === $expectedOwnPermohonan && $stats['total_paket'] === $expectedOwnPaket);

    $this->actingAs($perlengkapan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_permohonan'] === 0 && $stats['total_paket'] === 0);

    $this->actingAs($wadir)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_permohonan'] === $expectedAllPermohonan);

    $this->actingAs($ppbj)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_permohonan'] === $expectedAllPermohonan && $stats['total_paket'] === $expectedAllPaket);

    $this->actingAs($ppk1)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_paket'] === $expectedPpk1Paket);

    $this->actingAs($perlengkapan)
        ->get(route('paket.index'))
        ->assertStatus(403);

    $this->actingAs($pengaju)
        ->get(route('paket.index'))
        ->assertStatus(403);

    $this->actingAs($pengaju)
        ->get(route('paket.show', $paket1->nomor_paket))
        ->assertOk();

    $this->actingAs($pengaju)
        ->get(route('paket.show', $paket2->nomor_paket))
        ->assertStatus(403);

    $this->actingAs($ppbj)
        ->get(route('paket.index'))
        ->assertOk();

    $roleTanpaLaporan = Role::create([
        'nama_role' => 'tanpa_laporan',
        'label' => 'Tanpa Laporan',
    ]);
    $userTanpaLaporan = User::factory()->withRole($roleTanpaLaporan->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $this->actingAs($userTanpaLaporan)
        ->get(route('laporan.index'))
        ->assertStatus(403);

    $this->actingAs($perlengkapan)
        ->get(route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $ownSurat->nomor_surat]))
        ->assertStatus(403);

    $this->actingAs($ppbj)
        ->get(route('dokumen.pdf', ['jenis' => 'tidak_dikenal', 'id' => $paket1->nomor_paket]))
        ->assertStatus(404);
});
