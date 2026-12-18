<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji monitoring PP, alur reviu PP dan persetujuan PPK, penerbitan dokumen perikatan SPK/Kontrak, validasi PDF/HPS/duplikasi, pencarian kontrak, serta otorisasi 403 rute kontrak (KONT-01-TP s.d. KONT-11-TA).
 */

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Reminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji halaman monitoring aktivitas Pejabat Pengadaan (PP) bagi pemegang izin `pp.monitoring_aktivitas`.
 *
 * Parameter    : Akun PPBJ membuka GET `/monitor-pp`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-01-TP`
 */
test('KONT-01-TP: membuka halaman monitoring aktivitas pejabat pengadaan', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $pp = makeSimPbjUser('pp');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'id_user_pp' => $pp->id_user,
        'nama_paket' => 'Paket Monitor PP Uji',
    ]);

    $this->actingAs($ppbj)
        ->get(route('monitor-pp.index'))
        ->assertOk()
        ->assertSee('Paket Monitor PP Uji');
});

/**
 * Menguji persetujuan hasil reviu dokumen oleh Pejabat Pengadaan (PP) menuju antrean ACC PPK.
 *
 * Parameter    : `status_reviu = terverifikasi_pp` pada paket jalur PP.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-02-TP`
 */
test('KONT-02-TP: PP menyetujui hasil review dokumen pengadaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $pp = makeSimPbjUser('pp');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'id_user_pp' => $pp->id_user,
        'status_paket' => PaketPengadaan::STATUS_REVIU_DOKUMEN,
    ]);

    $this->actingAs($pp)
        ->post(route('kontrak.reviu'), [
            'nomor_paket' => $paket->nomor_paket,
            'status_reviu' => 'terverifikasi_pp',
            'catatan_perbaikan' => 'Dokumen teknis lengkap dan harga wajar.',
        ])
        ->assertRedirect();

    expect($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK);
});

/**
 * Menguji pengembalian dokumen oleh PP untuk perbaikan dengan catatan alasan wajib.
 *
 * Parameter    : `status_reviu = perlu_perbaikan` disertai catatan garansi.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-03-TP`
 */
test('KONT-03-TP: PP mengembalikan dokumen untuk perbaikan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $pp = makeSimPbjUser('pp');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'id_user_pp' => $pp->id_user,
        'status_paket' => PaketPengadaan::STATUS_REVIU_DOKUMEN,
    ]);

    $this->actingAs($pp)
        ->post(route('kontrak.reviu'), [
            'nomor_paket' => $paket->nomor_paket,
            'status_reviu' => 'perlu_perbaikan',
            'catatan_perbaikan' => 'Spesifikasi teknis server belum menyertakan garansi purnajual resmi.',
        ])
        ->assertRedirect();

    expect($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_PERLU_PERBAIKAN);
});

/**
 * Menguji persetujuan dokumen pengadaan oleh PPK pasca reviu PP sehingga siap unggah SPK.
 *
 * Parameter    : `status_reviu = disetujui` oleh PPK penanggung jawab.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-04-TP`
 */
test('KONT-04-TP: PPK menyetujui dokumen pengadaan pasca review PP', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
    ]);

    $this->actingAs($ppk)
        ->post(route('kontrak.reviu'), [
            'nomor_paket' => $paket->nomor_paket,
            'status_reviu' => 'disetujui',
            'catatan_perbaikan' => 'Dokumen pengadaan dan HPS negosiasi PP disetujui.',
        ])
        ->assertRedirect();

    // pada jalur 50-200jt PP tetap mengeksekusi belanja atau status berpindah sesuai alur PPK.
    expect(in_array($paket->fresh()->status_paket, [
        PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
        PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ], true))->toBeTrue();
});

/**
 * Menguji penolakan dokumen pengadaan oleh PPK dengan catatan perbaikan mengembalikan paket ke PPBJ.
 *
 * Parameter    : `status_reviu = perlu_perbaikan` oleh PPK penanggung jawab.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-05-TF`
 */
test('KONT-05-TF: PPK menolak dokumen pengadaan dengan catatan perbaikan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
    ]);

    $this->actingAs($ppk)
        ->post(route('kontrak.reviu'), [
            'nomor_paket' => $paket->nomor_paket,
            'status_reviu' => 'perlu_perbaikan',
            'catatan_perbaikan' => 'HPS hasil negosiasi melebihi alokasi plafon kas triwulan ini.',
        ])
        ->assertRedirect();

    expect($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_PERLU_PERBAIKAN);
});

/**
 * Menguji unggah dokumen perikatan SPK oleh PPBJ sekaligus pembentukan jadwal pengingat pengiriman.
 *
 * Parameter    : Paket `siap_upload_dokumen_ppbj` senilai HPS Rp115 juta dikontrakkan Rp112 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-06-TP`
 */
test('KONT-06-TP: PPBJ mengunggah dokumen perikatan SPK', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 115_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 115_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Solusi Cipta Teknologi',
            'tipe_dokumen' => 'spk',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261201/873',
            'nilai_kontrak' => 112_000_000,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(30)->toDateString(),
            'jadwal_pengiriman' => now()->addDays(14)->toDateString(),
            'file_spk' => fakePdfUpload('dokumen_spk_signed.pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHas('success');

    expect(KontrakSPK::find('SPK-PNJ/20261201/873'))->not->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_SPK_TERBIT)
        ->and(Reminder::where('nomor_paket', $paket->nomor_paket)
            ->where('tipe_reminder', Reminder::TIPE_PENGIRIMAN)
            ->exists())->toBeTrue();
});

/**
 * Menguji penolakan berkas SPK selain format PDF resmi.
 *
 * Parameter    : Berkas Word palsu `spk.docx`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-07-TV`
 */
test('KONT-07-TV: unggah SPK gagal karena dokumen bukan PDF', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 115_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 115_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);

    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Uji',
            'tipe_dokumen' => 'spk',
            'nomor_kontrak_spk' => 'SPK-NONPDF/2026',
            'nilai_kontrak' => 110_000_000,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'file_spk' => UploadedFile::fake()->create('spk.docx', 100, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors([
            'file_spk' => 'Berkas SPK/Kontrak harus berupa dokumen resmi berformat PDF.',
        ]);
});

/**
 * Menguji penolakan kontrak SPK apabila nilai kontrak melampaui nilai HPS paket.
 *
 * Parameter    : HPS Rp115 juta dengan `nilai_kontrak` Rp120 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-08-TB`
 */
test('KONT-08-TB: unggah SPK gagal karena nilai kontrak melebihi HPS', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 115_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 115_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);

    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Over HPS',
            'tipe_dokumen' => 'spk',
            'nomor_kontrak_spk' => 'SPK-OVER/2026',
            'nilai_kontrak' => 120_000_000,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'file_spk' => fakePdfUpload('spk.pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors('nilai_kontrak');

    expect(session('errors')->first('nilai_kontrak'))->toContain('tidak boleh melebihi');
});

/**
 * Menguji penolakan nomor SPK duplikat.
 *
 * Parameter    : `nomor_kontrak_spk` sudah terdaftar sebelumnya.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-09-TF`
 */
test('KONT-09-TF: unggah SPK gagal karena nomor SPK duplikat', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 115_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 115_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);
    makeSimPbjKontrak($paket, $ppbj, ['nomor_spk' => 'SPK-PNJ/20261201/873']);

    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Duplikat',
            'tipe_dokumen' => 'spk',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261201/873',
            'nilai_kontrak' => 110_000_000,
            'tanggal_mulai' => now()->toDateString(),
            'tanggal_selesai' => now()->addDays(20)->toDateString(),
            'file_spk' => fakePdfUpload('spk.pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors(['nomor_kontrak_spk']);
});

/**
 * Menguji pencarian dan pemfilteran direktori dokumen kontrak SPK.
 *
 * Parameter    : Kata kunci `Solusi` menyaring kontrak dengan vendor terkait.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-10-TP`
 */
test('KONT-10-TP: pencarian dan filter direktori kontrak SPK', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx1 = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $vendor1 = makeSimPbjVendor('PT Solusi Cipta');
    $paket1 = makeSimPbjPaket($ctx1['permohonan'], $ppbj, $ppk, ['id_vendor' => $vendor1->id, 'status_paket' => 'spk_terbit']);
    makeSimPbjKontrak($paket1, $ppbj, ['nomor_spk' => 'SPK-SOLUSI/2026']);

    $ctx2 = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 90_000_000);
    $vendor2 = makeSimPbjVendor('CV Karya Nusantara');
    $paket2 = makeSimPbjPaket($ctx2['permohonan'], $ppbj, $ppk, ['id_vendor' => $vendor2->id, 'status_paket' => 'spk_terbit']);
    makeSimPbjKontrak($paket2, $ppbj, ['nomor_spk' => 'SPK-KARYA/2026']);

    $this->actingAs($ppbj)
        ->get(route('kontrak.index', ['search' => 'Solusi']))
        ->assertOk()
        ->assertSee('SPK-SOLUSI/2026')
        ->assertDontSee('SPK-KARYA/2026');
});

/**
 * Menguji penolakan HTTP 403 bagi pengguna biasa saat membuka rute kontrak SPK.
 *
 * Parameter    : Akun pengusul (`user`) membuka GET `/kontrak-spk`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=KONT-11-TA`
 */
test('KONT-11-TA: pengguna tanpa hak akses ditolak 403 membuka kontrak SPK', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->get(route('kontrak.index'))
        ->assertForbidden();
});
