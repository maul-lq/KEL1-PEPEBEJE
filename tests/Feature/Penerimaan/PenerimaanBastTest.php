<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji antrean penerimaan barang Perlengkapan, BAST terima/tidak_sesuai/pending, unggahan foto jamak, validasi format/duplikasi/tanggal kosong, verifikasi tanda tangan HMAC-SHA256, serta penerusan status ke pembayaran (TERIMA-01-TP s.d. TERIMA-10-TW).
 */

use App\Models\DokumentasiPenerimaanBarang;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;
use App\Models\Reminder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji halaman antrean penerimaan menampilkan paket kontrak aktif dan belanja langsung selesai.
 *
 * Parameter    : Satu paket `spk_terbit` dan satu paket `belanja_langsung_selesai`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-01-TP`
 */
test('TERIMA-01-TP: menampilkan antrean kiriman barang yang siap diperiksa', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctxSpk = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paketSpk = makeSimPbjPaket($ctxSpk['permohonan'], $ppbj, $ppk, [
        'nomor_paket' => 'PKT-SPK-ANTREAN-01',
        'nama_paket' => 'Kiriman Kontrak SPK Aktif',
        'status_paket' => PaketPengadaan::STATUS_SPK_TERBIT,
    ]);
    makeSimPbjKontrak($paketSpk, $ppbj, ['nomor_spk' => 'SPK-ANTREAN-01']);

    $ctxBl = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 25_000_000);
    makeSimPbjPaket($ctxBl['permohonan'], $ppbj, $ppk, [
        'nomor_paket' => 'PKT-BL-ANTREAN-01',
        'nama_paket' => 'Kiriman Belanja Langsung Selesai',
        'status_paket' => PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
        'nomor_kwitansi_belanja' => 'KWT-ANTREAN-01',
    ]);

    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('SPK-ANTREAN-01')
        ->assertSee('PKT-BL-ANTREAN-01');
});

/**
 * Menguji pencatatan pemeriksaan fisik kondisi terima sekaligus pengesahan BAST PDF dan tanda tangan HMAC.
 *
 * Parameter    : `status_fisik = terima`, kategori `belanja_modal`, foto JPG, dan PDF `file_bast_signed`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-02-TP`
 */
test('TERIMA-02-TP: input pemeriksaan fisik terima dan terbitkan BAST', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/TIK/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_modal',
            'foto_barang' => [UploadedFile::fake()->image('box_laptop.jpg', 400, 400)],
            'file_bast_signed' => fakePdfUpload('bast-signed.pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $bast = PenerimaanBarang::where('nomor_bast', 'BAST/2026/TIK/001')->firstOrFail();
    expect($bast->ttd_digital_bast)->not->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_selesai')
        ->and(NotifikasiUser::where('id_user', $ppbj->id_user)->exists())->toBeTrue();
});

/**
 * Menguji pencatatan pemeriksaan fisik kondisi tidak_sesuai menahan paket tanpa BAST sah dan mengirim klaim ke PPBJ.
 *
 * Parameter    : `status_fisik = tidak_sesuai` disertai catatan kerusakan fisik.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-03-TP`
 */
test('TERIMA-03-TP: input pemeriksaan fisik kondisi tidak sesuai', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/CACAT/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'tidak_sesuai',
            'catatan_pemeriksaan' => '2 dari 30 unit laptop layar pecah akibat pengiriman ekspedisi.',
        ])
        ->assertRedirect(route('penerimaan.index'));

    $bast = PenerimaanBarang::where('nomor_bast', 'BAST/2026/CACAT/001')->firstOrFail();
    expect($bast->status_fisik)->toBe(PenerimaanBarang::STATUS_TIDAK_SESUAI)
        ->and($bast->ttd_digital_bast)->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_tidak_sesuai')
        ->and(NotifikasiUser::where('id_user', $ppbj->id_user)->exists())->toBeTrue();
});

/**
 * Menguji pencatatan pemeriksaan fisik kondisi pending mengaktifkan status `penerimaan_pending` dan reminder lanjutan.
 *
 * Parameter    : `status_fisik = pending` disertai catatan instalasi uji fungsi.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-04-TP`
 */
test('TERIMA-04-TP: input pemeriksaan fisik kondisi pending mengaktifkan reminder', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/PEND/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'pending',
            'catatan_pemeriksaan' => 'Menunggu proses instalasi software dan uji stabilitas beban server.',
        ])
        ->assertRedirect(route('penerimaan.index'));

    expect($paket->fresh()->status_paket)->toBe('penerimaan_pending')
        ->and(Reminder::where('nomor_paket', $paket->nomor_paket)->exists())->toBeTrue();
});

/**
 * Menguji unggahan jamak 3 foto dokumentasi pemeriksaan fisik barang.
 *
 * Parameter    : Tiga berkas JPG dikirim melalui `foto_barang[]`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-05-TP`
 */
test('TERIMA-05-TP: unggah multiple foto dokumentasi pemeriksaan fisik', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/FOTO/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'terima',
            'keterangan_foto' => 'Segel boks, tampak depan, dan nomor seri',
            'foto_barang' => [
                UploadedFile::fake()->image('foto1.jpg'),
                UploadedFile::fake()->image('foto2.jpg'),
                UploadedFile::fake()->image('foto3.jpg'),
            ],
            'file_bast_signed' => fakePdfUpload('bast-foto.pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'));

    $bast = PenerimaanBarang::where('nomor_bast', 'BAST/2026/FOTO/001')->firstOrFail();
    expect(DokumentasiPenerimaanBarang::where('id_penerimaan', $bast->id_penerimaan)->count())->toBe(3);
});

/**
 * Menguji penolakan foto pemeriksaan berformat `.zip`.
 *
 * Parameter    : Berkas palsu `dokumen.zip` pada `foto_barang[]`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-06-TF`
 */
test('TERIMA-06-TF: unggah foto pemeriksaan format tidak valid ditolak', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/ZIP/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'terima',
            'foto_barang' => [UploadedFile::fake()->create('dokumen.zip', 50, 'application/zip')],
            'file_bast_signed' => fakePdfUpload('bast.pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors(['foto_barang.0']);
});

/**
 * Menguji penolakan nomor BAST duplikat.
 *
 * Parameter    : `nomor_bast` sudah terdaftar (`BAST/2026/001`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-07-TF`
 */
test('TERIMA-07-TF: pembuatan BAST gagal karena nomor BAST duplikat', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);
    makeSimPbjBast($paket, $perlengkapan, ['nomor_bast' => 'BAST/2026/001']);

    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/001',
            'tanggal_terima' => now()->toDateString(),
            'status_fisik' => 'terima',
            'file_bast_signed' => fakePdfUpload('bast.pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors(['nomor_bast']);
});

/**
 * Menguji validasi wajib isi tanggal penerimaan saat membuat BAST.
 *
 * Parameter    : `tanggal_terima` dikosongkan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-08-TB`
 */
test('TERIMA-08-TB: pembuatan BAST gagal jika tanggal penerimaan kosong', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => PaketPengadaan::STATUS_SPK_TERBIT]);
    $spk = makeSimPbjKontrak($paket, $ppbj);

    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => $spk->nomor_spk,
            'nomor_bast' => 'BAST/2026/TGL/001',
            'tanggal_terima' => '',
            'status_fisik' => 'terima',
            'file_bast_signed' => fakePdfUpload('bast.pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors(['tanggal_terima']);
});

/**
 * Menguji validitas kriptografi token tanda tangan digital HMAC-SHA256 BAST dan tampilannya di halaman penerimaan.
 *
 * Parameter    : BAST berstatus `terima` milik petugas perlengkapan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-09-TP`
 */
test('TERIMA-09-TP: verifikasi pembentukan tanda tangan digital HMAC-SHA256 BAST', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'penerimaan_selesai']);
    $bast = makeSimPbjBast($paket, $perlengkapan, ['nomor_bast' => 'BAST/2026/HMAC/001']);

    // memastikan hash SHA-256 sepanjang 64 karakter hex cocok saat dihitung ulang dengan verifyTtdDigital().
    expect(strlen((string) $bast->ttd_digital_bast))->toBe(64)
        ->and($bast->verifyTtdDigital())->toBeTrue();

    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee($bast->ttd_digital_bast);
});

/**
 * Menguji paket yang sudah selesai BAST otomatis masuk antrean pengajuan pembayaran PPBJ.
 *
 * Parameter    : Paket `penerimaan_selesai` beserta BAST sah dilihat pada halaman `/pembayaran`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=TERIMA-10-TW`
 */
test('TERIMA-10-TW: paket penerimaan selesai otomatis muncul di antrean pembayaran', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nama_paket' => 'Paket Siap Tagih Pasca BAST',
        'status_paket' => 'penerimaan_selesai',
    ]);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 100_000_000]);
    makeSimPbjBast($paket, $perlengkapan);

    $this->actingAs($ppbj)
        ->get(route('pembayaran.index'))
        ->assertOk()
        ->assertSee('Paket Siap Tagih Pasca BAST');
});
