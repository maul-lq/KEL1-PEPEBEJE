<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Memverifikasi stabilitas test case VERIF-08-TF (alokasi melebihi sisa pagu), KONT-08-TB & KONT-09-TF (batas HPS & duplikasi nomor SPK), serta LAP-01-TP hingga LAP-05-TP (riwayat, laporan modular, filter bulan/unit, dan unduh PDF).
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
    Storage::fake('public');
});

/**
 * Memverifikasi VERIF-08-TF, KONT-08-TB, dan KONT-09-TF:
 * alokasi MAK melebihi sisa pagu ditolak tanpa mengubah saldo, kontrak melebihi HPS ditolak,
 * serta nomor SPK duplikat ditolak dengan pesan keunikan standar.
 */
it('enforces VERIF-08-TF mak ceiling and KONT-08-TB / KONT-09-TF contract hps cap and unique spk number', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-BOUND-01',
        'uraian_mak' => 'Belanja Uji Batas Pagu',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 100000000,
        'is_locked' => false,
    ]);

    $usulanOver = PermohonanPengadaan::create([
        'nomor_surat' => 'OVER/MAK/2026/001',
        'judul_pengadaan' => 'Usulan Uji Overbudget',
        'estimasi_total_pagu' => 250000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
        'status_anggaran' => 'pending',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    // VERIF-08-TF: nominal 250jt > sisa 100jt wajib ditolak dan saldo tetap utuh Rp 100 juta.
    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $usulanOver->nomor_surat,
            'kode_mak' => $mak->kode_mak,
            'nominal_alokasi' => 250000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('error');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(100000000.0)
        ->and(AlokasiMAK::where('nomor_surat', $usulanOver->nomor_surat)->exists())->toBeFalse();

    // menyiapkan dua paket siap terbit SPK (HPS 115jt) untuk menguji KONT-08-TB dan KONT-09-TF.
    $makKontrak = AnggaranMAK::create([
        'kode_mak' => 'MAK-KONT-01',
        'uraian_mak' => 'Belanja Kontrak Uji',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 270000000,
        'is_locked' => false,
    ]);

    foreach (['A', 'B'] as $suffix) {
        $surat = PermohonanPengadaan::create([
            'nomor_surat' => "KONT/BOUND/2026/{$suffix}",
            'judul_pengadaan' => "Usulan Kontrak {$suffix}",
            'estimasi_total_pagu' => 115000000,
            'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
            'status_anggaran' => 'tersedia',
            'tanggal_pengajuan' => now(),
            'kode_unit' => $pengaju->kode_unit,
            'id_user' => $pengaju->id_user,
            'id_user_ppk_awal' => $ppk->id_user,
            'kode_mak' => $makKontrak->kode_mak,
        ]);

        AlokasiMAK::create([
            'nomor_surat' => $surat->nomor_surat,
            'kode_mak' => $makKontrak->kode_mak,
            'nominal_alokasi' => 115000000,
            'tanggal_alokasi' => now(),
        ]);

        PaketPengadaan::create([
            'nomor_paket' => "PKT-KONT-BOUND-{$suffix}",
            'nama_paket' => "Paket Kontrak {$suffix}",
            'jenis_pengadaan' => 'barang',
            'jalur_routing' => PaketPengadaan::ROUTING_PP,
            'nilai_hps' => 115000000,
            'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            'nomor_surat' => $surat->nomor_surat,
            'tanggal_registrasi_paket' => now(),
            'id_user_ppbj' => $ppbj->id_user,
            'id_user_ppk' => $ppk->id_user,
        ]);
    }

    // KONT-08-TB: nilai kontrak 120jt > HPS 115jt wajib ditolak tanpa menyimpan kontrak.
    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => 'PKT-KONT-BOUND-A',
            'nama_vendor' => 'PT Uji Batas',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261201/873',
            'nilai_kontrak' => 120000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-30',
            'file_spk' => UploadedFile::fake()->create('spk_over.pdf', 80, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors('nilai_kontrak');

    expect(KontrakSPK::where('nomor_spk', 'SPK-PNJ/20261201/873')->exists())->toBeFalse();

    // Terbitkan SPK sah pada paket A (112jt <= 115jt -> efisiensi 3jt kembali ke MAK).
    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => 'PKT-KONT-BOUND-A',
            'nama_vendor' => 'PT Uji Batas',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261201/873',
            'nilai_kontrak' => 112000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-30',
            'file_spk' => UploadedFile::fake()->create('spk_ok.pdf', 80, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHas('success');

    expect((float) $makKontrak->fresh()->sisa_pagu_mak)->toBe(273000000.0);

    // KONT-09-TF: nomor SPK duplikat pada paket B wajib ditolak.
    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => 'PKT-KONT-BOUND-B',
            'nama_vendor' => 'PT Uji Duplikat',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261201/873',
            'nilai_kontrak' => 110000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-30',
            'file_spk' => UploadedFile::fake()->create('spk_dup.pdf', 80, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors('nomor_kontrak_spk');
});

/**
 * Memverifikasi LAP-01-TP hingga LAP-05-TP:
 * tab riwayat, tab laporan statistik lintas peran, filter bulan & unit kerja, serta ekspor PDF resmi.
 */
it('renders audit history, modular statistical reports, month and unit filters, and downloads pdf report (LAP-01-TP to LAP-05-TP)', function (): void {
    $admin = User::where('username', 'admin')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();

    // LAP-01-TP: Tab Riwayat Aktivitas Audit Log.
    $this->actingAs($admin)
        ->get(route('laporan.index', ['tab' => 'riwayat']))
        ->assertOk();

    // LAP-02-TP: Tab Laporan Statistik bagi Keuangan dan Perencanaan.
    foreach ([$keuangan, $perencanaan] as $actor) {
        $this->actingAs($actor)
            ->get(route('laporan.index', ['tab' => 'laporan']))
            ->assertOk();
    }

    // LAP-03-TP & LAP-04-TP: Filter Bulan Desember dan Filter Unit Kerja TIK via JSON & HTML.
    $this->actingAs($admin)
        ->getJson(route('laporan.index', [
            'tab' => 'laporan',
            'tahun' => 2026,
            'bulan' => 12,
            'unit' => 'TIK',
        ]))
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('modular.filters_applied.unit', 'TIK');

    // LAP-05-TP: Unduh PDF Ringkasan berjalan sukses dengan header application/pdf.
    $pdfResponse = $this->actingAs($admin)
        ->get(route('laporan.unduh.pdf', ['module' => 'semua', 'tahun' => 2026]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($pdfResponse->getContent())->toStartWith('%PDF');
});
