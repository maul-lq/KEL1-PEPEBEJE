<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pemetaan tahap 1-8 siklus pengadaan dan penyaringan server-side pada halaman pelacakan permohonan.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan surat permohonan yang baru memperoleh alokasi MAK tetap berada pada tahap 2
 * hingga Wadir II dan PPK menyetujui, lalu maju mengikuti progres paket dan pembayaran.
 */
it('keeps permohonan at stage 2 while waiting wadir and ppk approval even after mak is allocated', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-2026-001',
        'uraian_mak' => 'Belanja Operasional Lab',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 500000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-0001',
        'perihal' => 'Pengadaan Komputer Lab',
        'judul_pengadaan' => 'Pengadaan Komputer Lab',
        'anggaran_diajukan' => 120000000,
        'estimasi_total_pagu' => 120000000,
        'status' => 'menunggu_acc_wadir_ppk',
        'status_permohonan' => 'menunggu_acc_wadir_ppk',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'kode_mak' => 'MAK-2026-001',
        'mak_locked' => true,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => 'MAK-2026-001',
        'nominal_alokasi' => 120000000,
        'tanggal_alokasi' => now(),
    ]);

    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(2);

    $this->actingAs($pengaju)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertOk()
        ->assertSee('Tahap 2 dari 8');

    $permohonan->update([
        'status' => 'disetujui',
        'status_permohonan' => 'disetujui',
    ]);

    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(3);

    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-0001',
        'nama_paket' => 'Paket Komputer Lab',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 120000000,
        'nominal_harga_perkiraan' => 120000000,
        'alokasi_pagu_paket' => 120000000,
        'status_paket' => 'menunggu_reviu_pp',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(4);

    $paket->update(['status_paket' => 'disetujui_ppk_siap_belanja_pp']);
    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(5);

    $pembayaran = Pembayaran::create([
        'nomor_pembayaran' => 'BYR-2026-0001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'termin_1',
        'nominal_pengajuan' => 120000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'spp_terbit',
    ]);

    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(7);

    $pembayaran->update(['status_pembayaran' => 'lunas']);
    expect($permohonan->fresh()->hitungTahapSiklus())->toBe(8);
});

/**
 * Memastikan pencarian q/keyword serta filter status, jenis/type, dan tanggal berjalan
 * di sisi server beserta persistensi parameter query pada paginasi.
 */
it('filters permohonan server-side across q, keyword, status, jenis, type, tanggal, and preserves query on pagination', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    for ($i = 1; $i <= 16; $i++) {
        PermohonanPengadaan::create([
            'nomor_surat' => sprintf('FLT-GEN-%03d', $i),
            'perihal' => "Pengadaan Meja Kursi Batch {$i}",
            'judul_pengadaan' => "Pengadaan Meja Kursi Batch {$i}",
            'jenis_pengadaan_split' => 'jasa',
            'anggaran_diajukan' => 10000000,
            'estimasi_total_pagu' => 10000000,
            'status' => 'disetujui',
            'status_permohonan' => 'disetujui',
            'status_anggaran' => 'tersedia',
            'tanggal_pengajuan' => '2026-04-01 08:00:00',
            'kode_unit' => $pengaju->kode_unit,
            'id_user' => $pengaju->id_user,
        ]);
    }

    PermohonanPengadaan::create([
        'nomor_surat' => 'FLT-TARGET-017',
        'perihal' => 'Pengadaan Server Rack Lab Komputasi',
        'judul_pengadaan' => 'Pengadaan Server Rack Lab Komputasi',
        'tujuan_pengadaan_ringkas' => 'Beli perangkat jaringan dan rak server baru',
        'jenis_pengadaan_split' => 'barang',
        'anggaran_diajukan' => 125000000,
        'estimasi_total_pagu' => 125000000,
        'status' => 'diajukan',
        'status_permohonan' => 'diajukan',
        'status_anggaran' => 'pending',
        'tanggal_pengajuan' => '2026-03-15 10:30:00',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    AnggaranMAK::create([
        'kode_mak' => 'MAK-FLT-01',
        'uraian_mak' => 'Belanja Infrastruktur Jaringan',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 200000000,
        'sisa_pagu_mak' => 105000000,
        'is_locked' => false,
    ]);

    PermohonanPengadaan::create([
        'nomor_surat' => 'FLT-PROSES-018',
        'perihal' => 'Pengadaan Switch Core Lab',
        'judul_pengadaan' => 'Pengadaan Switch Core Lab',
        'tujuan_pengadaan_ringkas' => 'Pengadaan perangkat jaringan gedung kuliah',
        'jenis_pengadaan_split' => 'barang',
        'anggaran_diajukan' => 95000000,
        'estimasi_total_pagu' => 95000000,
        'status' => 'menunggu_acc_wadir_ppk',
        'status_permohonan' => 'menunggu_acc_wadir_ppk',
        'status_anggaran' => 'tersedia',
        'kode_mak' => 'MAK-FLT-01',
        'tanggal_pengajuan' => '2026-03-16 09:00:00',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    // memastikan pencarian q dan keyword case-insensitive tetap menemukan data meski berada di halaman paginasi berikutnya.
    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['q' => 'server rack']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['q' => 'beli']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['keyword' => 'SERVER RACK']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['status' => 'diajukan']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-PROSES-018')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['status' => 'reviu_paralel']))
        ->assertOk()
        ->assertSee('FLT-PROSES-018')
        ->assertDontSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['jenis' => 'barang']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['type' => 'barang']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['tanggal' => '2026-03-15']))
        ->assertOk()
        ->assertSee('FLT-TARGET-017')
        ->assertDontSee('FLT-GEN-001');

    $this->actingAs($pengaju)
        ->get(route('permohonan.index', ['status' => 'disetujui']))
        ->assertOk()
        ->assertSee('status=disetujui');
});
