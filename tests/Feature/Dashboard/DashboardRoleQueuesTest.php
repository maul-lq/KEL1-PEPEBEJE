<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji kelengkapan daftar antrean operasional pada dashboard PPBJ, PP, Keuangan, dan PPK (termasuk Belanja Langsung serta izin baca-saja).
 */

use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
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
 * Memastikan dashboard PPBJ, PP, dan Keuangan menampilkan antrean yang menjadi wewenangnya saat status cocok.
 */
it('displays all actionable queues on ppbj, pp, and keuangan dashboards when statuses match', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();

    $permohonanSiapPaket = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-0003',
        'perihal' => 'Usulan Siap Paket',
        'judul_pengadaan' => 'Usulan Siap Paket Test',
        'anggaran_diajukan' => 45000000,
        'estimasi_total_pagu' => 45000000,
        'status' => 'disetujui',
        'status_permohonan' => 'disetujui',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $permohonanPaket = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-0004',
        'perihal' => 'Usulan Paket Berjalan',
        'judul_pengadaan' => 'Usulan Paket Berjalan',
        'anggaran_diajukan' => 90000000,
        'estimasi_total_pagu' => 90000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-KTR',
        'nama_paket' => 'Paket Upload Kontrak PPBJ',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 100000000,
        'nominal_harga_perkiraan' => 100000000,
        'alokasi_pagu_paket' => 100000000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $permohonanPaket->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $paketSpp = PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-SPP',
        'nama_paket' => 'Paket Siap Terbit SPP',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 80000000,
        'nominal_harga_perkiraan' => 80000000,
        'alokasi_pagu_paket' => 80000000,
        'status_paket' => 'kontrak_aktif',
        'nomor_surat' => $permohonanPaket->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    Pembayaran::create([
        'nomor_pembayaran' => 'BYR-2026-SPP',
        'nomor_paket' => $paketSpp->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'lunas',
        'nominal_pengajuan' => 80000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'memo_disetujui',
    ]);

    $paketKeu = PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-KEU',
        'nama_paket' => 'Paket Siap Pencairan Keuangan',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 75000000,
        'nominal_harga_perkiraan' => 75000000,
        'alokasi_pagu_paket' => 75000000,
        'status_paket' => 'kontrak_aktif',
        'nomor_surat' => $permohonanPaket->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    Pembayaran::create([
        'nomor_pembayaran' => 'BYR-2026-KEU',
        'nomor_paket' => $paketKeu->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'lunas',
        'nominal_pengajuan' => 75000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'spp_terbit',
    ]);

    PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-PP',
        'nama_paket' => 'Paket Menunggu Reviu PP',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => 95000000,
        'nominal_harga_perkiraan' => 95000000,
        'alokasi_pagu_paket' => 95000000,
        'status_paket' => 'menunggu_reviu_pp',
        'nomor_surat' => $permohonanPaket->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppbj)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee($permohonanSiapPaket->judul_pengadaan)
        ->assertSee('Paket Upload Kontrak PPBJ')
        ->assertSee('Paket Siap Terbit SPP')
        ->assertSee('Terbitkan SPP');

    $this->actingAs($pp)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Paket Menunggu Reviu PP');

    $this->actingAs($keuangan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Paket Siap Pencairan Keuangan');
});

/**
 * Memastikan peran kustom dengan izin baca (`anggaran.mak_view`) tidak melihat daftar item tindakan mutasi di dashboard.
 */
it('strictly hides action items when a custom role only has view permissions without execute permissions', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-MAK1',
        'perihal' => 'Usulan Menunggu MAK',
        'judul_pengadaan' => 'Usulan Menunggu MAK View Only Check',
        'anggaran_diajukan' => 30000000,
        'estimasi_total_pagu' => 30000000,
        'status' => 'cek_mak_perencanaan',
        'status_permohonan' => 'cek_mak_perencanaan',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $viewOnlyRole = Role::create([
        'nama_role' => 'viewer_anggaran',
        'label' => 'Viewer Anggaran',
    ]);

    $makViewPerm = Permission::where('nama_permission', 'anggaran.mak_view')->firstOrFail();
    $viewOnlyRole->permissions()->attach($makViewPerm->id);

    $viewerUser = User::create([
        'nip' => '199001012020121001',
        'nama' => 'Viewer Anggaran',
        'username' => 'viewer_mak',
        'email' => 'viewer_mak@polban.ac.id',
        'password' => bcrypt('password'),
        'id_role' => $viewOnlyRole->id_role,
        'kode_unit' => $pengaju->kode_unit,
        'jabatan' => 'Staf Anggaran',
        'no_hp' => '081234567890',
        'status_aktif' => true,
    ]);

    $this->actingAs($viewerUser)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('Usulan Menunggu MAK View Only Check');
});

/**
 * Memastikan seluruh paket menunggu persetujuan dokumen PPK (termasuk Belanja Langsung)
 * masuk ke daftar tindakan pada dashboard PPK dan halaman `/reviu-pengadaan/ppk`.
 */
it('shows all pending ppk document approvals including belanja langsung in dashboard perlu tindakan', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'DSH-PPK-BL-001',
        'perihal' => 'Pengadaan Mouse Lab Komputer',
        'judul_pengadaan' => 'Pengadaan Mouse Lab Komputer',
        'anggaran_diajukan' => 25000000,
        'estimasi_total_pagu' => 25000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    PaketPengadaan::create([
        'nomor_paket' => 'PKT-DSH-BL-001',
        'nama_paket' => 'Paket Belanja Langsung Mouse Lab',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 25000000,
        'nominal_harga_perkiraan' => 25000000,
        'alokasi_pagu_paket' => 25000000,
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppk)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertOk()
        ->assertSee('Paket Belanja Langsung Mouse Lab');

    $this->actingAs($ppk)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Paket Belanja Langsung Mouse Lab')
        ->assertViewHas('stats', fn (array $stats): bool => ($stats['antrean_dokumen_pengadaan'] ?? 0) >= 1);
});
