<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pendaftaran paket tiga jalur HPS, validasi nomor paket duplikat dan HPS nol, eksekusi Belanja Langsung beserta validasi kwitansi, serta alih tugas (reassign) PPK (PKT-01-TP s.d. PKT-09-TF).
 */

use App\Models\PaketPengadaan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji pendaftaran paket jalur Belanja Langsung (<= Rp50 juta) menuju antrean persetujuan PPK.
 *
 * Parameter    : Permohonan disetujui berpagu Rp10 juta didaftarkan sebagai paket `belanja_langsung`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-01-TP`
 */
test('PKT-01-TP: pendaftaran paket baru jalur belanja langsung', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 10_000_000);

    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-BL-001',
            'nama_paket' => 'Belanja ATK Laboratorium',
            'nomor_surat' => $ctx['permohonan']->nomor_surat,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => PaketPengadaan::METODE_BELANJA_LANGSUNG,
            'nilai_hps' => 10_000_000,
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paket = PaketPengadaan::findOrFail('PKT-BL-001');
    expect($paket->jalur_routing)->toBe('langsung_sd_50jt')
        ->and($paket->status_paket)->toBe(PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK);
});

/**
 * Menguji pendaftaran paket jalur PP (Rp50 juta - Rp200 juta) masuk ke tahap `reviu_dokumen`.
 *
 * Parameter    : Nilai HPS Rp60 juta dengan penugasan akun PP aktif.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-02-TP`
 */
test('PKT-02-TP: pendaftaran paket baru jalur pengadaan PP', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $pp = makeSimPbjUser('pp');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 60_000_000);

    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-PP-001',
            'nama_paket' => 'Pengadaan Switch E-Katalog',
            'nomor_surat' => $ctx['permohonan']->nomor_surat,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'e_katalog',
            'nilai_hps' => 60_000_000,
            'id_user_pp' => $pp->id_user,
        ])
        ->assertRedirect(route('paket.index'));

    $paket = PaketPengadaan::findOrFail('PKT-PP-001');
    expect($paket->jalur_routing)->toBe('pp_50jt_sd_200jt')
        ->and($paket->status_paket)->toBe(PaketPengadaan::STATUS_REVIU_DOKUMEN)
        ->and($paket->id_user_pp)->toBe($pp->id_user);
});

/**
 * Menguji pendaftaran paket jalur PPK (> Rp200 juta) mengosongkan `nomor_memo_ppbj` dan menuju approval PPK.
 *
 * Parameter    : Nilai HPS Rp450 juta metode tender dan `nomor_memo_ppbj` dikirim terisi.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-03-TP`
 */
test('PKT-03-TP: pendaftaran paket baru jalur tender PPK di atas 200 juta', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 450_000_000);

    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-PPK-001',
            'nama_paket' => 'Tender Server Riset',
            'nomor_surat' => $ctx['permohonan']->nomor_surat,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'tender',
            'nilai_hps' => 450_000_000,
            'id_user_ppk' => $ppk->id_user,
            'nomor_memo_ppbj' => 'MEMO-HARUS-KOSONG',
        ])
        ->assertRedirect(route('paket.index'));

    $paket = PaketPengadaan::findOrFail('PKT-PPK-001');
    // memastikan jalur >200 juta memaksa nomor_memo_ppbj kosong karena proses lelang PPK tidak menerbitkan memo PPBJ.
    expect($paket->jalur_routing)->toBe('ppk_diatas_200jt')
        ->and($paket->nomor_memo_ppbj)->toBeNull()
        ->and($paket->status_paket)->toBe(PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK);
});

/**
 * Menguji penolakan pendaftaran paket apabila nomor paket duplikat.
 *
 * Parameter    : `kode_paket` sudah terdaftar (`PKT/2026/001`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-04-TF`
 */
test('PKT-04-TF: pendaftaran paket gagal karena nomor paket duplikat', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 40_000_000);
    makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['nomor_paket' => 'PKT/2026/001']);

    $this->actingAs($ppbj)
        ->from(route('paket.create'))
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/001',
            'nama_paket' => 'Duplikat Paket',
            'nomor_surat' => $ctx['permohonan']->nomor_surat,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'belanja_langsung',
            'nilai_hps' => 40_000_000,
        ])
        ->assertRedirect(route('paket.create'))
        ->assertSessionHasErrors(['kode_paket']);
});

/**
 * Menguji penolakan pendaftaran paket jika nilai HPS bernilai 0.
 *
 * Parameter    : `nilai_hps = 0`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-05-TB`
 */
test('PKT-05-TB: pendaftaran paket gagal karena nilai HPS nol', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 40_000_000);

    $this->actingAs($ppbj)
        ->from(route('paket.create'))
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-ZERO-001',
            'nama_paket' => 'Paket HPS Nol',
            'nomor_surat' => $ctx['permohonan']->nomor_surat,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'belanja_langsung',
            'nilai_hps' => 0,
        ])
        ->assertRedirect(route('paket.create'))
        ->assertSessionHasErrors(['nilai_hps']);
});

/**
 * Menguji eksekusi Belanja Langsung (<= Rp50 juta) beserta unggah kwitansi PDF dan pencatatan vendor inline.
 *
 * Parameter    : Paket `siap_upload_dokumen_ppbj` senilai Rp35 juta dieksekusi dengan harga akhir Rp34,5 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-06-TP`
 */
test('PKT-06-TP: PPBJ mengeksekusi belanja langsung dan unggah kwitansi', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 35_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nomor_paket' => 'PKT/2026/005',
        'nilai_hps' => 35_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);

    $this->actingAs($ppbj)
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paket->nomor_paket,
            'nama_vendor' => 'CV Mitra Mandiri',
            'nominal_harga_akhir' => 34_500_000,
            'nomor_kwitansi_belanja' => 'KWT/B2/2026/089',
            'file_kwitansi_belanja' => fakePdfUpload('kwitansi_pembelian.pdf'),
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paket->refresh();
    expect($paket->status_paket)->toBe(PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
        ->and($paket->nomor_kwitansi_belanja)->toBe('KWT/B2/2026/089')
        ->and($paket->dieksekusi_belanja_oleh)->toBe($ppbj->id_user);
});

/**
 * Menguji penolakan berkas kwitansi Belanja Langsung berformat `.zip`.
 *
 * Parameter    : Berkas palsu `bukti_kwitansi.zip`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-07-TV`
 */
test('PKT-07-TV: eksekusi belanja langsung gagal dengan file kwitansi format terlarang', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 30_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 30_000_000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
    ]);

    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/ZIP/001',
            'file_kwitansi_belanja' => UploadedFile::fake()->create('bukti_kwitansi.zip', 50, 'application/zip'),
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'file_kwitansi_belanja' => 'File kwitansi belanja harus berupa dokumen PDF atau gambar.',
        ]);
});

/**
 * Menguji pengalihan penugasan (reassign) PPK pada paket pengadaan beserta pencatatan AuditLog.
 *
 * Parameter    : PPK baru valid berbeda dengan PPK lama.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-08-TP`
 */
test('PKT-08-TP: mutasi penugasan PPK pada paket pengadaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppkLama = makeSimPbjUser('ppk', ['username' => 'ppk_lama']);
    $ppkBaru = makeSimPbjUser('ppk', ['username' => 'ppk_baru', 'nama' => 'Fajar PPK Laboratorium']);
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppkLama, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppkLama, ['nomor_paket' => 'PKT/2026/012']);

    $this->actingAs($ppbj)
        ->post(route('paket.reassign-ppk'), [
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $ppkBaru->id_user,
            'alasan_pengalihan' => 'Penyesuaian beban kerja laboratorium komputer.',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    expect($paket->fresh()->id_user_ppk)->toBe($ppkBaru->id_user);
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'REASSIGN_PPK',
        'id_entitas' => 'PKT/2026/012',
    ]);
});

/**
 * Menguji penolakan mutasi PPK jika pengguna pengganti tidak memiliki peran/izin PPK.
 *
 * Parameter    : Akun staf Keuangan dipilih sebagai pengganti PPK.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-09-TF`
 */
test('PKT-09-TF: mutasi PPK gagal jika user pengganti bukan PPK', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $keuangan = makeSimPbjUser('keuangan');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk);

    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.reassign-ppk'), [
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $keuangan->id_user,
            'alasan_pengalihan' => 'Salah pilih akun.',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'id_user_ppk_baru' => 'Pejabat yang ditugaskan harus memiliki peran Pejabat Pembuat Komitmen (PPK).',
        ]);
});
