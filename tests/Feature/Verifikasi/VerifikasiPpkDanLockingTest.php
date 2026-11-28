<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji isolasi 4 akun PPK awal, pencatatan audit log persetujuan paralel Wadir II & PPK, serta penguncian tahap setelah selesai.
 */

use App\Models\AnggaranMAK;
use App\Models\NotifikasiUser;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan PPK yang tidak ditunjuk sebagai `id_user_ppk_awal` ditolak 403 baik melalui HTML maupun JSON.
 */
it('returns 403 forbidden in html and json when unassigned ppk attempts initial approval', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-TIK-2026-016',
        'uraian_mak' => 'Belanja Server Virtualisasi',
        'sumber_dana' => 'BOPTN',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 250000000,
        'sisa_pagu_mak' => 110000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '016/PL4.TIK/PPBJ/2026',
        'perihal' => 'Pengadaan Server Virtualisasi',
        'judul_pengadaan' => 'Pengadaan Server Virtualisasi',
        'anggaran_diajukan' => 140000000,
        'estimasi_total_pagu' => 140000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => 'MAK-TIK-2026-016',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $this->actingAs($ppk2)
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertForbidden()
        ->assertSee('Anda tidak berhak memproses persetujuan awal untuk usulan yang ditugaskan ke akun PPK lain.');

    $this->actingAs($ppk2)
        ->postJson(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertForbidden()
        ->assertJson([
            'message' => 'Akses Ditolak: Anda tidak berhak memproses persetujuan awal untuk usulan yang ditugaskan ke akun PPK lain.',
        ]);

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK);
});

/**
 * Memastikan persetujuan Wadir II mencatat log `WADIR2_SETUJU_USULAN` lalu setelah PPK awal juga
 * menyetujui, usulan naik ke status `disetujui` dan muncul di antrean PPBJ.
 */
it('records wadir 2 approval audit log and promotes permohonan to ppbj queue upon dual approval with ppk', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => '521211.ACC.2026',
        'uraian_mak' => 'Belanja Modal Peralatan TIK',
        'sumber_dana' => 'BOPTN',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 400000000,
        'sisa_pagu_mak' => 280000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '017/PL4.TIK/PPBJ/2026',
        'perihal' => 'Pengadaan Switch Core Kampus',
        'judul_pengadaan' => 'Pengadaan Switch Core Kampus',
        'anggaran_diajukan' => 120000000,
        'estimasi_total_pagu' => 120000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => '521211.ACC.2026',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    VerifikasiParalel::create([
        'id_user' => $wadir->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => 'disetujui',
        'tanggal_keputusan' => now(),
    ]);

    $this->actingAs($wadir)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-WDIR2/2026/017',
            'catatan_alasan' => 'Usulan kegiatan disetujui sesuai rencana kerja tahunan.',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('success');

    $verifWadir = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
        ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
        ->firstOrFail();

    expect($verifWadir->status_keputusan)->toBe('disetujui')
        ->and($verifWadir->nomor_memo)->toBe('MEMO-WDIR2/2026/017')
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK);

    $this->assertDatabaseHas('audit_log', [
        'id_user' => $wadir->id_user,
        'jenis_aksi' => 'WADIR2_SETUJU_USULAN',
        'nama_entitas' => 'permohonan_pengadaan',
        'id_entitas' => $permohonan->nomor_surat,
    ]);

    expect(
        NotifikasiUser::where('id_user', $ppk1->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Persetujuan Wadir 2 Dicatat: {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    $this->actingAs($ppk1)
        ->from(route('verifikasi.ppk'))
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-PPK/2026/017',
        ])
        ->assertRedirect(route('verifikasi.ppk'))
        ->assertSessionHas('success');

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI);

    $this->assertDatabaseHas('audit_log', [
        'id_user' => $ppk1->id_user,
        'jenis_aksi' => 'PERSETUJUAN_PENUH_AWAL_KE_PPBJ',
        'nama_entitas' => 'permohonan_pengadaan',
        'id_entitas' => $permohonan->nomor_surat,
        'nilai_baru' => 'disetujui',
    ]);

    expect(
        NotifikasiUser::where('id_user', $ppbj->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Paket Siap Didaftarkan Unit Pengadaan: {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    $this->actingAs($ppbj)
        ->get(route('paket.index'))
        ->assertSee($permohonan->nomor_surat);
});

/**
 * Memastikan alokasi MAK Perencanaan, putusan Wadir II, dan putusan awal PPK terkunci setelah
 * masing-masing tahap selesai serta terbuka kembali hanya ketika surat kembali lewat revisi.
 */
it('locks perencanaan mak allocation, wadir 2 decision, and ppk initial approval once each stage is completed', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $wadir2 = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();

    $makAwal = AnggaranMAK::create([
        'kode_mak' => '521211.LOCK1.2026',
        'uraian_mak' => 'Belanja Peralatan Jaringan',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 150000000,
        'sisa_pagu_mak' => 150000000,
        'is_locked' => false,
    ]);

    $makKedua = AnggaranMAK::create([
        'kode_mak' => '521211.LOCK2.2026',
        'uraian_mak' => 'Belanja Lisensi Perangkat Lunak',
        'sumber_dana' => 'BLU',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 100000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '010.LOCK/PL4.TIK/2026',
        'perihal' => 'Pengadaan Switch Core Lab Jaringan',
        'judul_pengadaan' => 'Pengadaan Switch Core Lab Jaringan',
        'anggaran_diajukan' => 45000000,
        'estimasi_total_pagu' => 45000000,
        'status' => PermohonanPengadaan::STATUS_DIAJUKAN,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
        'status_anggaran' => 'pending',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $makAwal->kode_mak,
            'nominal_alokasi' => 45000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk1->id_user,
            'catatan_anggaran' => 'Pagu tersedia dan sesuai rencana kerja.',
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('success');

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK)
        ->and($permohonan->canAllocateMakByPerencanaan())->toBeFalse()
        ->and($permohonan->canDecideByWadir2())->toBeTrue()
        ->and($permohonan->canDecideByPpkAwal($ppk1->id_user))->toBeTrue();

    $this->actingAs($perencanaan)
        ->get(route('verifikasi.perencanaan'))
        ->assertSee($permohonan->nomor_surat)
        ->assertDontSee('Ubah Pos')
        ->assertDontSee('Penyesuaian Pos Anggaran');

    $this->actingAs($perencanaan)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertSee('Pos Anggaran Sudah Ditetapkan')
        ->assertDontSee('Setujui & Terbitkan Memo Anggaran')
        ->assertDontSee('Cek & Pilih Pos Anggaran');

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $makKedua->kode_mak,
            'nominal_alokasi' => 45000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk2->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('error');

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.split'), [
            'nomor_surat_induk' => $permohonan->nomor_surat,
            'alasan_pemecahan' => 'Coba pecah setelah MAK dikunci',
            'items' => [
                [
                    'nomor_surat_pecahan' => '010.LOCK-A/PL4.TIK/2026',
                    'judul_pengadaan' => 'Pecahan A',
                    'kode_mak' => $makAwal->kode_mak,
                    'estimasi_pagu_pecahan' => 25000000,
                ],
                [
                    'nomor_surat_pecahan' => '010.LOCK-B/PL4.TIK/2026',
                    'judul_pengadaan' => 'Pecahan B',
                    'kode_mak' => $makKedua->kode_mak,
                    'estimasi_pagu_pecahan' => 20000000,
                ],
            ],
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('error');

    expect($permohonan->fresh()->kode_mak)->toBe($makAwal->kode_mak)
        ->and((float) $makAwal->fresh()->sisa_pagu_mak)->toBe(105000000.0)
        ->and((float) $makKedua->fresh()->sisa_pagu_mak)->toBe(100000000.0);

    $this->actingAs($wadir2)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'catatan_alasan' => 'Disetujui oleh Wadir II.',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('success');

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK)
        ->and($permohonan->canDecideByWadir2())->toBeFalse()
        ->and($permohonan->canDecideByPpkAwal($ppk1->id_user))->toBeTrue();

    $this->actingAs($wadir2)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertSee('Persetujuan Wakil Direktur II Telah Selesai')
        ->assertDontSee('Form Persetujuan Wadir 2');

    $this->actingAs($wadir2)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => 'Mencoba membatalkan persetujuan yang sudah tercatat.',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('error');

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK);

    $this->actingAs($ppk1)
        ->from(route('verifikasi.ppk'))
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'catatan_alasan' => 'Spesifikasi dan anggaran sesuai.',
        ])
        ->assertRedirect(route('verifikasi.ppk'))
        ->assertSessionHas('success');

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI)
        ->and($permohonan->canAllocateMakByPerencanaan())->toBeFalse()
        ->and($permohonan->canDecideByWadir2())->toBeFalse()
        ->and($permohonan->canDecideByPpkAwal($ppk1->id_user))->toBeFalse();

    $this->actingAs($ppk1)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertSee('Persetujuan Awal PPK Telah Selesai')
        ->assertDontSee('Setujui Usulan');

    $this->actingAs($ppk1)
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => 'Mencoba menolak setelah surat disetujui penuh.',
        ])
        ->assertRedirect(route('verifikasi.ppk'))
        ->assertSessionHas('error');

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI);

    $suratRevisi = PermohonanPengadaan::create([
        'nomor_surat' => '011.REV/PL4.TIK/2026',
        'perihal' => 'Pengadaan Router Gedung Kuliah',
        'judul_pengadaan' => 'Pengadaan Router Gedung Kuliah',
        'anggaran_diajukan' => 20000000,
        'estimasi_total_pagu' => 20000000,
        'status' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
        'status_permohonan' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
        'status_anggaran' => 'tersedia',
        'kode_mak' => $makAwal->kode_mak,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    expect($suratRevisi->canAllocateMakByPerencanaan())->toBeTrue();
});
