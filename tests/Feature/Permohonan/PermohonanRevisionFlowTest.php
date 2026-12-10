<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : memverifikasi proteksi IDOR pada detail/PDF/revisi permohonan serta pewarisan MAK dan status verifikasi saat pengajuan revisi.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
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
 * Memastikan pemegang izin `permohonan.view_own` ditolak (403) saat mengakses detail, PDF,
 * maupun endpoint revisi milik pengguna lain, sementara peran tanpa izin permohonan ikut diblokir.
 */
it('prevents idor on permohonan detail, pdf download, and revision for view_own users while blocking unpermitted roles', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $pengajuLain = User::factory()->withRole(User::ROLE_USER)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $wadir = User::factory()->withRole(User::ROLE_WADIR_2)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $perlengkapan = User::factory()->withRole(User::ROLE_PERLENGKAPAN)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $keuangan = User::factory()->withRole(User::ROLE_KEUANGAN)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    $ownSurat = PermohonanPengadaan::create([
        'nomor_surat' => 'PNJ/001/OWN/2026',
        'perihal' => 'Pengadaan Printer Lab Milik Sendiri',
        'judul_pengadaan' => 'Pengadaan Printer Lab Milik Sendiri',
        'anggaran_diajukan' => 25000000,
        'estimasi_total_pagu' => 25000000,
        'status' => 'perlu_revisi',
        'status_permohonan' => 'perlu_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $otherSurat = PermohonanPengadaan::create([
        'nomor_surat' => 'B/123/BOM/BOOM',
        'perihal' => 'Pengadaan Alat Ukur Unit Lain',
        'judul_pengadaan' => 'Pengadaan Alat Ukur Unit Lain',
        'anggaran_diajukan' => 40000000,
        'estimasi_total_pagu' => 40000000,
        'status' => 'perlu_revisi',
        'status_permohonan' => 'perlu_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengajuLain->kode_unit,
        'id_user' => $pengajuLain->id_user,
    ]);

    $this->actingAs($pengaju)
        ->get(route('permohonan.index'))
        ->assertOk()
        ->assertSee('PNJ/001/OWN/2026')
        ->assertDontSee('B/123/BOM/BOOM');

    $this->actingAs($pengaju)
        ->get(route('permohonan.show', $ownSurat->nomor_surat))
        ->assertOk()
        ->assertSee('Pengadaan Printer Lab Milik Sendiri');

    $this->actingAs($pengaju)
        ->get('/permohonan/'.rawurlencode($otherSurat->nomor_surat))
        ->assertStatus(403);

    $this->actingAs($pengaju)
        ->get(route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $ownSurat->nomor_surat]))
        ->assertOk();

    $this->actingAs($pengaju)
        ->get(route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $otherSurat->nomor_surat]))
        ->assertStatus(403);

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $otherSurat->nomor_surat,
            'perihal' => 'Percobaan Ubah Surat Orang Lain',
            'anggaran_diajukan' => 35000000,
        ])
        ->assertStatus(403);

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $ownSurat->nomor_surat,
            'perihal' => 'Pengadaan Printer Lab Revisi 1',
            'anggaran_diajukan' => 24000000,
        ])
        ->assertRedirect(route('permohonan.index'));

    expect($ownSurat->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIAJUKAN);

    // memastikan peran pemegang permohonan.view_all tetap bisa meninjau detail, sementara unit lain ditolak 403.
    $this->actingAs($wadir)
        ->get(route('permohonan.show', $otherSurat->nomor_surat))
        ->assertOk();

    foreach ([$perlengkapan, $keuangan] as $roleTanpaAkses) {
        $this->actingAs($roleTanpaAkses)
            ->get(route('permohonan.index'))
            ->assertStatus(403);

        $this->actingAs($roleTanpaAkses)
            ->get(route('permohonan.show', $otherSurat->nomor_surat))
            ->assertStatus(403);
    }
});

/**
 * Memastikan revisi dengan nomor surat baru memindahkan alokasi MAK tanpa pemotongan ganda,
 * menjaga baris `verifikasi_paralel.id_user` non-null, mereset seluruh persetujuan paralel saat nominal berubah (naik maupun turun),
 * serta tetap mewariskan persetujuan PPK ketika nominal revisi tidak berubah.
 */
it('allows pengaju with permohonan.revisi to revise nomor_surat after wadir 2 revision and resets parallel approvals when nominal changes', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::factory()->withRole(User::ROLE_PERENCANAAN)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $wadir = User::factory()->withRole(User::ROLE_WADIR_2)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-REV-001',
        'uraian_mak' => 'Belanja Lab Komputasi',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 325000000,
        'is_locked' => false,
    ]);

    $induk = PermohonanPengadaan::create([
        'nomor_surat' => 'B/PA-REV/001',
        'perihal' => 'Pengadaan Perangkat Lab',
        'judul_pengadaan' => 'Pengadaan Perangkat Lab',
        'tujuan_pengadaan_ringkas' => 'Membeli Laptop',
        'anggaran_diajukan' => 175000000,
        'estimasi_total_pagu' => 175000000,
        'status' => 'perlu_revisi',
        'status_permohonan' => 'perlu_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'kode_mak' => 'MAK-REV-001',
        'id_user_ppk_awal' => $ppk->id_user,
        'nomor_memo_ketersediaan_mak' => 'MEMO-PRC/MAK/2026/609',
        'catatan_memo_ketersediaan_mak' => 'Tersedia',
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $induk->nomor_surat,
        'kode_mak' => 'MAK-REV-001',
        'nominal_alokasi' => 175000000,
        'tanggal_alokasi' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $perencanaan->id_user,
        'nomor_surat' => $induk->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'tanggal_keputusan' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $wadir->id_user,
        'nomor_surat' => $induk->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_REVISI,
        'catatan_alasan' => 'Sesuaikan nomor dan nominal',
        'tanggal_keputusan' => now(),
    ]);

    // mensimulasikan persetujuan PPK sebelumnya yang harus direset ke menunggu begitu nominal revisi berubah.
    VerifikasiParalel::create([
        'id_user' => $ppk->id_user,
        'nomor_surat' => $induk->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PPK,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'nomor_memo' => 'MEMO-PPK/2026/01',
        'tanggal_keputusan' => now(),
    ]);

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => 'B/PA-REV/001',
            'nomor_surat_baru' => '010/PL4.TIK/PPBJ/2026',
            'perihal' => 'Beli Peralatan Lab Revisi',
            'tujuan_pengadaan_ringkas' => 'Membeli Laptop Baru',
            'anggaran_diajukan' => 430000000,
            'keterangan_revisi' => 'Pembaruan nomor pengajuan dan anggaran',
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    $revisiBaru = PermohonanPengadaan::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')->firstOrFail();

    expect($induk->fresh()->status_permohonan)->toBe('digantikan_oleh_revisi')
        ->and($induk->fresh()->kode_mak)->toBeNull()
        ->and($revisiBaru->status_permohonan)->toBe(PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN)
        ->and($revisiBaru->nomor_surat_revisi)->toBe('B/PA-REV/001')
        ->and((int) $revisiBaru->revisi_ke)->toBe(1)
        ->and((float) AnggaranMAK::findOrFail('MAK-REV-001')->sisa_pagu_mak)->toBe(70000000.0)
        ->and(AlokasiMAK::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')->where('nominal_alokasi', 430000000)->exists())->toBeTrue();

    $vpPerencanaanBaru = VerifikasiParalel::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')
        ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
        ->firstOrFail();
    $vpWadirBaru = VerifikasiParalel::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')
        ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
        ->firstOrFail();
    $vpPpkBaru = VerifikasiParalel::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')
        ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
        ->firstOrFail();

    // memastikan seluruh verifikasi paralel (Perencanaan, Wadir II, dan PPK) kembali menunggu karena nominal naik dari 175jt ke 430jt.
    expect((int) $vpPerencanaanBaru->id_user)->toBe((int) $perencanaan->id_user)
        ->and($vpPerencanaanBaru->status_keputusan)->toBe(VerifikasiParalel::STATUS_MENUNGGU)
        ->and((int) $vpWadirBaru->id_user)->toBe((int) $wadir->id_user)
        ->and($vpWadirBaru->status_keputusan)->toBe(VerifikasiParalel::STATUS_MENUNGGU)
        ->and($vpWadirBaru->catatan_alasan)->toBeNull()
        ->and((int) $vpPpkBaru->id_user)->toBe((int) $ppk->id_user)
        ->and($vpPpkBaru->status_keputusan)->toBe(VerifikasiParalel::STATUS_MENUNGGU)
        ->and($vpPpkBaru->nomor_memo)->toBeNull();
});

/**
 * Memastikan revisi pasca-MAK dengan nominal tetap mewarisi persetujuan PPK lama,
 * sedangkan revisi yang menurunkan nominal mereset persetujuan paralel dan mengembalikan selisih ke MAK.
 */
it('preserves prior parallel approvals when revision nominal is unchanged and resets them when nominal decreases', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::factory()->withRole(User::ROLE_PERENCANAAN)->create(['kode_unit' => $pengaju->kode_unit]);
    $wadir = User::factory()->withRole(User::ROLE_WADIR_2)->create(['kode_unit' => $pengaju->kode_unit]);
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-REV-002',
        'uraian_mak' => 'Belanja Lab Jaringan',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 300000000,
        'sisa_pagu_mak' => 200000000,
        'is_locked' => false,
    ]);

    $surat = PermohonanPengadaan::create([
        'nomor_surat' => 'B/PA-REV/002',
        'judul_pengadaan' => 'Pengadaan Switch Lab',
        'estimasi_total_pagu' => 100000000,
        'status_permohonan' => 'perlu_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'kode_mak' => 'MAK-REV-002',
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $surat->nomor_surat,
        'kode_mak' => 'MAK-REV-002',
        'nominal_alokasi' => 100000000,
        'tanggal_alokasi' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $perencanaan->id_user,
        'nomor_surat' => $surat->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'tanggal_keputusan' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $wadir->id_user,
        'nomor_surat' => $surat->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_REVISI,
        'tanggal_keputusan' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $ppk->id_user,
        'nomor_surat' => $surat->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PPK,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'nomor_memo' => 'MEMO-PPK/KEEP/01',
        'tanggal_keputusan' => now(),
    ]);

    // 1. Revisi dengan nominal tetap Rp 100 juta: persetujuan PPK tetap diwarisi, saldo MAK tetap Rp 200 juta.
    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $surat->nomor_surat,
            'perihal' => 'Pengadaan Switch Lab (Perbaikan KAK)',
            'anggaran_diajukan' => 100000000,
            'keterangan_revisi' => 'Perbaikan dokumen KAK tanpa perubahan nominal',
        ])
        ->assertRedirect(route('permohonan.index'));

    $vpPpkTetap = VerifikasiParalel::where('nomor_surat', $surat->nomor_surat)
        ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
        ->firstOrFail();

    expect($vpPpkTetap->status_keputusan)->toBe(VerifikasiParalel::STATUS_DISETUJUI)
        ->and($vpPpkTetap->nomor_memo)->toBe('MEMO-PPK/KEEP/01')
        ->and((float) AnggaranMAK::findOrFail('MAK-REV-002')->sisa_pagu_mak)->toBe(200000000.0);

    // 2. Revisi lanjutan dengan nominal turun menjadi Rp 80 juta: persetujuan PPK direset & Rp 20 juta kembali ke MAK.
    $surat->refresh()->update(['status_permohonan' => 'perlu_revisi']);

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $surat->nomor_surat,
            'perihal' => 'Pengadaan Switch Lab (Penurunan Nominal)',
            'anggaran_diajukan' => 80000000,
            'keterangan_revisi' => 'Penurunan anggaran menjadi 80 juta',
        ])
        ->assertRedirect(route('permohonan.index'));

    $vpPpkTurun = VerifikasiParalel::where('nomor_surat', $surat->nomor_surat)
        ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
        ->firstOrFail();

    expect($vpPpkTurun->status_keputusan)->toBe(VerifikasiParalel::STATUS_MENUNGGU)
        ->and($vpPpkTurun->nomor_memo)->toBeNull()
        ->and((float) AnggaranMAK::findOrFail('MAK-REV-002')->sisa_pagu_mak)->toBe(220000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $surat->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(80000000.0);
});
