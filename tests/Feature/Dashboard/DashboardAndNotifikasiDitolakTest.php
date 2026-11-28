<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : memastikan berkas berstatus ditolak permanen tidak muncul di daftar Perlu Tindakan dashboard dan notifikasi, sementara berkas perlu revisi tetap tampil.
 */

use App\Models\AnggaranMAK;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan surat berstatus `ditolak` permanen dari Wadir II tetap tercatat di Aktivitas Terbaru
 * dan tab Semua notifikasi, namun dikeluarkan dari panel dan tab Perlu Tindakan.
 */
it('excludes permanently rejected ditolak submissions from dashboard and notification perlu tindakan lists while keeping perlu_revisi', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $wadir2 = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => '521211.DASH.2026',
        'uraian_mak' => 'Belanja Peralatan Laboratorium',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 90000000,
        'sisa_pagu_mak' => 60000000,
        'is_locked' => false,
    ]);

    $suratDitolak = PermohonanPengadaan::create([
        'nomor_surat' => 's',
        'perihal' => 'Usulan Proyektor Aula Lama',
        'judul_pengadaan' => 'Usulan Proyektor Aula Lama',
        'anggaran_diajukan' => 30000000,
        'estimasi_total_pagu' => 30000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => $mak->kode_mak,
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $this->actingAs($wadir2)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $suratDitolak->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => 'Usulan belum menjadi prioritas strategis semester ini.',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'));

    $dashboardEmptyAction = $this->actingAs($pengaju)->get(route('dashboard'));
    $dashboardEmptyAction->assertOk()
        ->assertSee('Tidak ada pengajuan yang memerlukan tindakan Anda')
        ->assertDontSee('Pengajuan ditolak')
        ->assertSee('Form ditolak')
        ->assertSee('Usulan Proyektor Aula Lama');

    expect($dashboardEmptyAction->viewData('stats')['menunggu_tindakan'])->toBe(0)
        ->and($dashboardEmptyAction->viewData('roleData')['perlu_tindakan'])->toHaveCount(0);

    $semuaNotifResp = $this->actingAs($pengaju)
        ->get(route('notifikasi.index', ['tab' => 'semua']));
    $semuaNotifResp->assertOk()
        ->assertSee('Usulan Pengadaan Ditolak Wadir 2: s');
    expect($semuaNotifResp->viewData('tabCounts')['semua'])->toBe(1)
        ->and($semuaNotifResp->viewData('notifikasiList'))->toHaveCount(1);

    $perluTindakanNotifResp = $this->actingAs($pengaju)
        ->get(route('notifikasi.index', ['tab' => 'perlu_tindakan']));
    $perluTindakanNotifResp->assertOk()
        ->assertSee('Tidak Ada Notifikasi');
    expect($perluTindakanNotifResp->viewData('tabCounts')['perlu_tindakan'])->toBe(0)
        ->and($perluTindakanNotifResp->viewData('notifikasiList'))->toHaveCount(0);

    PermohonanPengadaan::create([
        'nomor_surat' => '021/PL4.TIK/2026',
        'perihal' => 'Pengadaan Kamera Dokumentasi Lab',
        'judul_pengadaan' => 'Pengadaan Kamera Dokumentasi Lab',
        'anggaran_diajukan' => 12000000,
        'estimasi_total_pagu' => 12000000,
        'status' => 'perlu_revisi',
        'status_permohonan' => 'perlu_revisi',
        'alasan_revisi' => 'Lampirkan rincian spesifikasi lensa.',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $dashboardWithRevisi = $this->actingAs($pengaju)->get(route('dashboard'));
    $dashboardWithRevisi->assertOk()
        ->assertSee('Pengadaan Kamera Dokumentasi Lab')
        ->assertSee('Pengajuan memerlukan revisi')
        ->assertDontSee('Pengajuan ditolak');

    expect($dashboardWithRevisi->viewData('stats')['menunggu_tindakan'])->toBe(1)
        ->and($dashboardWithRevisi->viewData('roleData')['perlu_tindakan'])->toHaveCount(1);
});
