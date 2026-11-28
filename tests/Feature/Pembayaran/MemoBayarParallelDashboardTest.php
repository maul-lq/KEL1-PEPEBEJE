<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji visibilitas paralel antrean Memo Bayar pada dashboard Wadir II dan PPK (termasuk pasca alih tugas PPK dan jalur Belanja Langsung).
 */

use App\Models\MemoBayar;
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
 * Memastikan antrean Memo Bayar muncul paralel di dashboard Wadir II dan PPK penanggung jawab,
 * berpindah saat `reassign-ppk`, dan tetap tampil untuk paket Belanja Langsung via `id_user_ppk_awal`.
 */
it('shows memo bayar on wadir 2 and assigned or reassigned ppk dashboards in parallel across routings', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-0002',
        'perihal' => 'Pengadaan Server',
        'judul_pengadaan' => 'Pengadaan Server Kampus',
        'anggaran_diajukan' => 250000000,
        'estimasi_total_pagu' => 250000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-0002',
        'nama_paket' => 'Paket Pengadaan Server',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'nilai_hps' => 250000000,
        'nominal_harga_perkiraan' => 250000000,
        'alokasi_pagu_paket' => 250000000,
        'status_paket' => 'kontrak_aktif',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $pembayaran = Pembayaran::create([
        'nomor_pembayaran' => 'BYR-2026-0002',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'lunas',
        'nominal_pengajuan' => 250000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'reviu_memo',
    ]);

    MemoBayar::create([
        'id_user' => $wadir->id_user,
        'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_WADIR_2,
        'status_memo' => MemoBayar::STATUS_DIAJUKAN,
    ]);

    MemoBayar::create([
        'id_user' => $ppk->id_user,
        'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_PPK,
        'status_memo' => MemoBayar::STATUS_DIAJUKAN,
    ]);

    $this->actingAs($wadir)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('BYR-2026-0002')
        ->assertSee('Memo Bayar Wadir II');

    $this->actingAs($ppk)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('BYR-2026-0002')
        ->assertSee('Memo Bayar PPK');

    // memindahkan kepemilikan memo bayar tertunda ke PPK pengganti saat alih tugas.
    $this->actingAs($ppbj)
        ->post(route('paket.reassign-ppk'), [
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $ppk2->id_user,
            'alasan_pengalihan' => 'Penyesuaian penanggung jawab kontrak.',
        ])
        ->assertRedirect(route('paket.index'));

    $this->actingAs($ppk)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertDontSee('BYR-2026-0002');

    $this->actingAs($ppk2)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('BYR-2026-0002');

    $permohonanLangsung = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-2026-BL01',
        'perihal' => 'Belanja ATK Jurusan',
        'judul_pengadaan' => 'Belanja ATK Jurusan',
        'anggaran_diajukan' => 25000000,
        'estimasi_total_pagu' => 25000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paketLangsung = PaketPengadaan::create([
        'nomor_paket' => 'PKT-2026-BL01',
        'nama_paket' => 'Paket Belanja ATK',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'nilai_hps' => 25000000,
        'nominal_harga_perkiraan' => 25000000,
        'alokasi_pagu_paket' => 25000000,
        'status_paket' => PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
        'nomor_surat' => $permohonanLangsung->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => null,
    ]);

    $bayarLangsung = Pembayaran::create([
        'nomor_pembayaran' => 'BYR-2026-BL01',
        'nomor_paket' => $paketLangsung->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'lunas',
        'nominal_pengajuan' => 25000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'reviu_memo',
    ]);

    MemoBayar::create([
        'id_user' => $ppk->id_user,
        'nomor_pembayaran' => $bayarLangsung->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_PPK,
        'status_memo' => MemoBayar::STATUS_MENUNGGU,
    ]);

    $this->actingAs($ppk)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('BYR-2026-BL01');
});
