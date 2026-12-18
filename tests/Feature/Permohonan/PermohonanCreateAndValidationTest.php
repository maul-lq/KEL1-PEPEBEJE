<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pembuatan permohonan pengadaan baru, unggahan multi-berkas dokumen_lampiran, serta validasi field wajib, nominal, duplikasi nomor surat, format berkas, batas jumlah, dan batas ukuran 15 MB (AJU-01-TP s.d. AJU-08-TB).
 */

use App\Models\NotifikasiUser;
use App\Models\PermohonanDokumen;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji pengajuan permohonan baru yang langsung diarahkan ke Bagian Perencanaan (status `diajukan`) sesuai alur terbaru.
 *
 * Parameter    : Nomor surat, perihal, estimasi pagu, unit TIK, dan 1 berkas PDF.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-01-TP`
 */
test('AJU-01-TP: buat permohonan pengadaan baru dengan unggah dokumen', function () {
    Storage::fake('public');
    Mail::fake();
    $user = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');

    $response = $this->actingAs($user)
        ->post(route('permohonan.store'), [
            'nomor_surat' => '010/PL4.TIK/PPBJ/2026',
            'perihal' => 'Pengadaan 30 Unit Laptop Lab Riset',
            'anggaran_diajukan' => 450000000,
            'kode_unit' => 'TIK',
            'dokumen_lampiran' => [fakePdfUpload('surat.pdf')],
        ]);

    $response->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    // memverifikasi alur terbaru bahwa usulan baru langsung berstatus 'diajukan' untuk Bagian Perencanaan tanpa menunggu disposisi Staf Bidang II.
    $this->assertDatabaseHas('permohonan_pengadaan', [
        'nomor_surat' => '010/PL4.TIK/PPBJ/2026',
        'judul_pengadaan' => 'Pengadaan 30 Unit Laptop Lab Riset',
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
    ]);

    expect(VerifikasiParalel::where('nomor_surat', '010/PL4.TIK/PPBJ/2026')
        ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
        ->exists())->toBeTrue()
        ->and(NotifikasiUser::where('id_user', $perencanaan->id_user)->exists())->toBeTrue();
});

/**
 * Menguji unggahan beberapa berkas lampiran sekaligus yang tersimpan pada tabel 1NF `permohonan_dokumen`.
 *
 * Parameter    : Tiga berkas PDF (surat, KAK, dan spesifikasi teknis).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-02-TP`
 */
test('AJU-02-TP: buat permohonan dengan multiple dokumen lampiran', function () {
    Storage::fake('public');
    Mail::fake();
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->post(route('permohonan.store'), [
            'nomor_surat' => '011/PL4.TIK/PPBJ/2026',
            'perihal' => 'Pengadaan Perangkat Jaringan',
            'anggaran_diajukan' => 150000000,
            'kode_unit' => 'TIK',
            'dokumen_lampiran' => [
                fakePdfUpload('surat.pdf'),
                fakePdfUpload('kak.pdf'),
                fakePdfUpload('spek.pdf'),
            ],
        ])
        ->assertRedirect(route('permohonan.index'));

    $docs = PermohonanDokumen::where('nomor_surat', '011/PL4.TIK/PPBJ/2026')->get();
    expect($docs)->toHaveCount(3);
    foreach ($docs as $doc) {
        Storage::disk('public')->assertExists($doc->path_file);
    }
});

/**
 * Menguji penolakan penyimpanan permohonan saat field wajib dikosongkan.
 *
 * Parameter    : `nomor_surat`, `perihal`, dan `anggaran_diajukan` kosong.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-03-TF`
 */
test('AJU-03-TF: buat permohonan gagal karena field wajib kosong', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '',
            'perihal' => '',
            'anggaran_diajukan' => '',
            'kode_unit' => 'TIK',
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['nomor_surat', 'perihal', 'anggaran_diajukan']);
});

/**
 * Menguji batas bawah nominal anggaran harus minimal Rp1.
 *
 * Parameter    : `anggaran_diajukan = 0`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-04-TB`
 */
test('AJU-04-TB: buat permohonan gagal dengan nilai anggaran nol', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '012/TIK/2026',
            'perihal' => 'Uji Nol',
            'anggaran_diajukan' => 0,
            'kode_unit' => 'TIK',
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['anggaran_diajukan']);
});

/**
 * Menguji penolakan nomor surat permohonan duplikat.
 *
 * Parameter    : Nomor surat yang sudah tersimpan (`001/TIK/2026`).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-05-TF`
 */
test('AJU-05-TF: buat permohonan gagal karena nomor surat duplikat', function () {
    $user = makeSimPbjUser('user');
    makeSimPbjPermohonan($user, ['nomor_surat' => '001/TIK/2026']);

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '001/TIK/2026',
            'perihal' => 'Duplikat Surat',
            'anggaran_diajukan' => 50000000,
            'kode_unit' => 'TIK',
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['nomor_surat']);
});

/**
 * Menguji penolakan berkas lampiran dengan ekstensi executable terlarang (`.exe`).
 *
 * Parameter    : File palsu `lampiran.exe`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-06-TF`
 */
test('AJU-06-TF: unggah dokumen permohonan format terlarang ditolak', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '013/TIK/2026',
            'perihal' => 'Uji Ekstensi Terlarang',
            'anggaran_diajukan' => 25000000,
            'kode_unit' => 'TIK',
            'dokumen_lampiran' => [UploadedFile::fake()->create('lampiran.exe', 100, 'application/x-msdownload')],
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['dokumen_lampiran.0']);
});

/**
 * Menguji pembatasan maksimal 5 berkas lampiran dalam satu pengajuan permohonan.
 *
 * Parameter    : Enam berkas PDF dikirim sekaligus.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-07-TB`
 */
test('AJU-07-TB: unggah dokumen lampiran melebihi 5 berkas ditolak', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');

    $files = array_map(fn (int $i): UploadedFile => fakePdfUpload("doc-{$i}.pdf", 10), range(1, 6));

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '014/TIK/2026',
            'perihal' => 'Uji Enam Lampiran',
            'anggaran_diajukan' => 30000000,
            'kode_unit' => 'TIK',
            'dokumen_lampiran' => $files,
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['dokumen_lampiran']);
});

/**
 * Menguji pembatasan ukuran maksimal 15 MB (15360 KB) per berkas lampiran.
 *
 * Parameter    : Berkas PDF palsu berukuran 18 MB (18432 KB).
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-08-TB`
 */
test('AJU-08-TB: unggah dokumen lampiran melebihi 15MB ditolak', function () {
    Storage::fake('public');
    $user = makeSimPbjUser('user');

    $oversizedPdf = UploadedFile::fake()->create('rkas_besar.pdf', 18432, 'application/pdf');

    $this->actingAs($user)
        ->from(route('permohonan.create'))
        ->post(route('permohonan.store'), [
            'nomor_surat' => '015/TIK/2026',
            'perihal' => 'Uji Berkas Besar',
            'anggaran_diajukan' => 30000000,
            'kode_unit' => 'TIK',
            'dokumen_lampiran' => [$oversizedPdf],
        ])
        ->assertRedirect(route('permohonan.create'))
        ->assertSessionHasErrors(['dokumen_lampiran.0']);
});
