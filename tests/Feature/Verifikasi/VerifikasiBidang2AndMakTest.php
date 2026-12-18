<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji akses baca-saja Staf Bidang II sesuai aturan terbaru serta seluruh pengelolaan pos anggaran MAK oleh Bagian Perencanaan termasuk daftar, validasi, kunci/buka kunci, alokasi, tahan anggaran, dan split MAK (VERIF-01-TP s.d. VERIF-10-TP).
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji akses halaman pemantauan Staf Bidang II bersifat baca-saja sesuai .ai/rules/pbj-domain-workflow.md (selisih terhadap Excel v0.1.1 dicatat di dokumen revisi).
 *
 * Parameter    : Akun `staff_bidang_2` membuka GET `/verifikasi/bidang-2`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-01-TP`
 */
test('VERIF-01-TP: staf bidang II memantau berkas usulan secara baca-saja tanpa form kirim memo', function () {
    $pengusul = makeSimPbjUser('user');
    $staffB2 = makeSimPbjUser('staff_bidang_2');
    makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => '010/PL4.TIK/PPBJ/2026',
        'judul_pengadaan' => 'Pengadaan Laptop Bidang II',
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
    ]);

    // memastikan halaman pantauan Bidang II tampil tanpa formulir penerusan ataupun unggah memo sesuai otoritas baca-saja.
    $this->actingAs($staffB2)
        ->get(route('verifikasi.bidang-2'))
        ->assertOk()
        ->assertSee('Pengadaan Laptop Bidang II')
        ->assertDontSee('Kirim Memo Cek MAK');
});

/**
 * Menguji pendaftaran rekening pos anggaran MAK DIPA baru oleh Bagian Perencanaan.
 *
 * Parameter    : Kode MAK baru, uraian, pagu Rp450 juta, sumber dana PNBP, tahun 2026.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-02-TP`
 */
test('VERIF-02-TP: bagian perencanaan mendaftarkan rekening MAK baru', function () {
    $perencanaan = makeSimPbjUser('perencanaan');

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak.store'), [
            'kode_mak' => '521211.TIK.2026',
            'uraian_mak' => 'Belanja Modal Peralatan Komputer Lab TIK',
            'pagu_anggaran' => 450_000_000,
            'sumber_dana' => 'PNBP',
            'tahun_anggaran' => 2026,
        ])
        ->assertRedirect();

    $mak = AnggaranMAK::findOrFail('521211.TIK.2026');
    expect((float) $mak->sisa_pagu_mak)->toBe(450_000_000.0)
        ->and($mak->is_locked)->toBeFalse();

    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'PENETAPAN_MAK_WEB',
        'nama_entitas' => 'anggaran_mak',
        'id_entitas' => '521211.TIK.2026',
    ]);
});

/**
 * Menguji penolakan pendaftaran MAK jika kode MAK sudah terdaftar.
 *
 * Parameter    : Kode MAK duplikat `521211.TIK.2026`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-03-TF`
 */
test('VERIF-03-TF: pendaftaran MAK gagal karena kode MAK duplikat', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjMak($perencanaan, ['kode_mak' => '521211.TIK.2026']);

    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak.store'), [
            'kode_mak' => '521211.TIK.2026',
            'uraian_mak' => 'Duplikat MAK',
            'pagu_anggaran' => 100_000_000,
            'sumber_dana' => 'APBN',
            'tahun_anggaran' => 2026,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHasErrors(['kode_mak']);
});

/**
 * Menguji validasi tahun anggaran MAK harus tepat 4 digit.
 *
 * Parameter    : `tahun_anggaran = 26`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-04-TB`
 */
test('VERIF-04-TB: pendaftaran MAK gagal dengan tahun anggaran bukan 4 digit', function () {
    $perencanaan = makeSimPbjUser('perencanaan');

    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak.store'), [
            'kode_mak' => '521299.TIK.26',
            'uraian_mak' => 'Uji Tahun Invalid',
            'pagu_anggaran' => 100_000_000,
            'sumber_dana' => 'APBN',
            'tahun_anggaran' => 26,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHasErrors(['tahun_anggaran']);
});

/**
 * Menguji penguncian pos anggaran MAK oleh Bagian Perencanaan.
 *
 * Parameter    : POST lock menuju MAK aktif `521211.TIK.2026`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-05-TP`
 */
test('VERIF-05-TP: bagian perencanaan mengunci pos anggaran MAK', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    $mak = makeSimPbjMak($perencanaan, ['kode_mak' => '521211.TIK.2026']);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak.lock', ['anggaran_mak' => $mak->kode_mak]))
        ->assertRedirect();

    $mak->refresh();
    expect($mak->is_locked)->toBeTrue()
        ->and($mak->tanggal_kunci)->not->toBeNull();
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'KUNCI_MAK_PERENCANAAN',
        'id_entitas' => $mak->kode_mak,
    ]);
});

/**
 * Menguji pembukaan kunci pos anggaran MAK oleh Bagian Perencanaan.
 *
 * Parameter    : POST unlock menuju MAK berstatus terkunci.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-06-TP`
 */
test('VERIF-06-TP: bagian perencanaan membuka kunci pos anggaran MAK', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    $mak = makeSimPbjMak($perencanaan, ['kode_mak' => '521211.TIK.2026', 'is_locked' => true, 'tanggal_kunci' => now()]);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak.unlock', ['anggaran_mak' => $mak->kode_mak]))
        ->assertRedirect();

    expect($mak->fresh()->is_locked)->toBeFalse();
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'BUKA_KUNCI_MAK_PERENCANAAN',
        'id_entitas' => $mak->kode_mak,
    ]);
});

/**
 * Menguji alokasi pos anggaran MAK, penunjukan akun PPK awal, pemotongan saldo, dan penerbitan memo ketersediaan.
 *
 * Parameter    : Nominal Rp450 juta pada MAK bersaldo Rp500 juta dengan unggahan PDF memo.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-07-TP`
 */
test('VERIF-07-TP: perencanaan alokasikan MAK, tunjuk PPK, dan terbitkan memo', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $mak = makeSimPbjMak($perencanaan, ['kode_mak' => '521211.TIK.2026', 'pagu_anggaran' => 500_000_000]);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'ALLOC-01/TIK/2026',
        'estimasi_total_pagu' => 450_000_000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
    ]);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $mak->kode_mak,
            'nominal_alokasi' => 450_000_000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk->id_user,
            'nomor_memo_ketersediaan_mak' => 'MEMO-PRC/MAK/2026/001',
            'file_memo_ketersediaan_mak' => fakePdfUpload('memo-mak.pdf'),
        ])
        ->assertRedirect();

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(50_000_000.0)
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK)
        ->and(AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->exists())->toBeTrue();
});

/**
 * Menguji penolakan alokasi MAK ketika nominal melebihi sisa pagu MAK yang tersedia.
 *
 * Parameter    : Nominal Rp250 juta pada MAK bersisa Rp100 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-08-TF`
 */
test('VERIF-08-TF: alokasi MAK gagal karena nominal melebihi sisa pagu', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $ppk = makeSimPbjUser('ppk');
    $mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 100_000_000, 'sisa_pagu_mak' => 100_000_000]);
    $permohonan = makeSimPbjPermohonan($pengusul, ['estimasi_total_pagu' => 250_000_000, 'status_permohonan' => 'diajukan']);

    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $mak->kode_mak,
            'nominal_alokasi' => 250_000_000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('error', fn (string $msg): bool => str_contains($msg, 'Nominal alokasi melebihi sisa pos anggaran'));

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(100_000_000.0);
});

/**
 * Menguji penahanan usulan (hold) oleh Bagian Perencanaan saat anggaran belum tersedia.
 *
 * Parameter    : `keputusan_anggaran = tahan` disertai catatan alasan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-09-TP`
 */
test('VERIF-09-TP: perencanaan menahan usulan karena anggaran belum siap', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $mak = makeSimPbjMak($perencanaan);
    $permohonan = makeSimPbjPermohonan($pengusul, ['status_permohonan' => 'diajukan']);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $mak->kode_mak,
            'nominal_alokasi' => 50_000_000,
            'keputusan_anggaran' => 'tahan',
            'catatan_anggaran' => 'Pos anggaran DIPA untuk laboratorium belum turun revisinya.',
        ])
        ->assertRedirect();

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_PENDING_ANGGARAN)
        ->and($permohonan->status_anggaran)->toBe('hold');
});

/**
 * Menguji pemecahan (split) usulan permohonan 100% di Bagian Perencanaan menjadi dua berkas turunan.
 *
 * Parameter    : Induk Rp20 juta dipecah menjadi dua pecahan masing-masing Rp10 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-10-TP`
 */
test('VERIF-10-TP: pemecahan split permohonan per pos MAK oleh perencanaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $mak1 = makeSimPbjMak($perencanaan, ['kode_mak' => 'MAK-SPLIT-1']);
    $mak2 = makeSimPbjMak($perencanaan, ['kode_mak' => 'MAK-SPLIT-2']);
    $induk = makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'INDUK-SPLIT/2026',
        'estimasi_total_pagu' => 20_000_000,
        'status_permohonan' => 'diajukan',
    ]);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.split'), [
            'nomor_surat_induk' => $induk->nomor_surat,
            'alasan_pemecahan' => 'Dibagi menjadi dua pos anggaran berbeda.',
            'items' => [
                [
                    'nomor_surat_pecahan' => 'INDUK-SPLIT/2026.1',
                    'judul_pengadaan' => 'Pecahan Belanja Bahan',
                    'kode_mak' => $mak1->kode_mak,
                    'estimasi_pagu_pecahan' => 10_000_000,
                ],
                [
                    'nomor_surat_pecahan' => 'INDUK-SPLIT/2026.2',
                    'judul_pengadaan' => 'Pecahan Belanja Modal',
                    'kode_mak' => $mak2->kode_mak,
                    'estimasi_pagu_pecahan' => 10_000_000,
                ],
            ],
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('success');

    expect($induk->fresh()->status_permohonan)->toBe('dipecah_mak')
        ->and(PermohonanPengadaan::where('nomor_surat_induk_split', $induk->nomor_surat)->count())->toBe(2)
        ->and(VerifikasiParalel::where('nomor_surat', 'INDUK-SPLIT/2026.1')->exists())->toBeTrue();
});
