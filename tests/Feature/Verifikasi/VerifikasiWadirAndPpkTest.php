<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji keputusan paralel Wadir II (ACC, tolak tanpa alasan, tolak lengkap, minta revisi), pengajuan ulang pasca revisi, isolasi antar akun PPK, dan evaluasi dual approval penuh ke PPBJ (VERIF-11-TP s.d. VERIF-17-TW).
 */

use App\Models\AlokasiMAK;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\Mail;

/**
 * Menguji keputusan persetujuan (ACC) kegiatan pengadaan oleh Wakil Direktur II.
 *
 * Parameter    : Keputusan `disetujui` lengkap dengan nomor memo dan catatan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-11-TP`
 */
test('VERIF-11-TP: Wadir II memberikan keputusan ACC kegiatan pengadaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $mak = makeSimPbjMak($perencanaan);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => $permohonan->estimasi_total_pagu,
        'tanggal_alokasi' => now()->toDateString(),
    ]);

    $this->actingAs($wadir2)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-W2/2026/001',
            'catatan_alasan' => 'Usulan kegiatan disetujui sesuai rencana kerja tahunan.',
        ])
        ->assertRedirect();

    $this->assertDatabaseHas('verifikasi_paralel', [
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'nomor_memo' => 'MEMO-W2/2026/001',
    ]);
});

/**
 * Menguji penolakan validasi saat Wadir II menolak usulan tanpa mengisi catatan alasan.
 *
 * Parameter    : `keputusan = ditolak` dengan `catatan_alasan` kosong.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-12-TV`
 */
test('VERIF-12-TV: Wadir II gagal menolak usulan tanpa catatan alasan', function () {
    $pengusul = makeSimPbjUser('user');
    $wadir2 = makeSimPbjUser('wadir_2');
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
    ]);

    $this->actingAs($wadir2)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => '',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHasErrors([
            'catatan_alasan' => 'Catatan alasan penolakan/revisi wajib diisi saat Wadir 2 menolak atau meminta revisi usulan.',
        ]);
});

/**
 * Menguji penolakan permanen oleh Wadir II yang mengembalikan saldo MAK dan mencatat alasan penolakan.
 *
 * Parameter    : `keputusan = ditolak` dengan catatan alasan lengkap.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-13-TP`
 */
test('VERIF-13-TP: Wadir II menolak usulan dengan catatan alasan lengkap', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 300_000_000, 'sisa_pagu_mak' => 200_000_000]);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'estimasi_total_pagu' => 100_000_000,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 100_000_000,
        'tanggal_alokasi' => now()->toDateString(),
    ]);

    $this->actingAs($wadir2)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => 'Usulan belum menjadi prioritas strategis semester ini.',
        ])
        ->assertRedirect();

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DITOLAK)
        ->and($permohonan->alasan_revisi)->toBe('Usulan belum menjadi prioritas strategis semester ini.')
        ->and((float) $mak->fresh()->sisa_pagu_mak)->toBe(300_000_000.0);
});

/**
 * Menguji pengembalian usulan oleh Wadir II untuk dimintakan revisi pengusul.
 *
 * Parameter    : `keputusan = revisi` disertai catatan instruksi perbaikan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-14-TP`
 */
test('VERIF-14-TP: Wadir II mengembalikan usulan untuk revisi', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $wadir2 = makeSimPbjUser('wadir_2');
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
    ]);

    $this->actingAs($wadir2)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'revisi',
            'catatan_alasan' => 'Mohon lengkapi spesifikasi teknis dan perbandingan harga pasar.',
        ])
        ->assertRedirect();

    expect($permohonan->fresh()->status_permohonan)->toBe('perlu_revisi');
});

/**
 * Menguji pengajuan ulang permohonan pasca revisi mengembalikan status ke Perencanaan dan menaikkan `revisi_ke`.
 *
 * Parameter    : Berkas revisi baru dengan perubahan anggaran untuk memicu reset keputusan verifikator.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-15-TW`
 */
test('VERIF-15-TW: pengajuan ulang setelah revisi masuk kembali ke cek anggaran perencanaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 500_000_000, 'sisa_pagu_mak' => 400_000_000]);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'REV-ULANG/2026',
        'estimasi_total_pagu' => 100_000_000,
        'status_permohonan' => 'perlu_revisi',
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 100_000_000,
        'tanggal_alokasi' => now()->toDateString(),
    ]);
    VerifikasiParalel::create([
        'id_user' => $wadir2->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_REVISI,
    ]);

    $this->actingAs($pengusul)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $permohonan->nomor_surat,
            'perihal' => 'Pengadaan Revisi Spesifikasi',
            'anggaran_diajukan' => 95_000_000,
            'keterangan_revisi' => 'Spesifikasi teknis telah dilengkapi.',
            'dokumen_lampiran' => [fakePdfUpload('kak_perbaikan.pdf')],
        ])
        ->assertRedirect(route('permohonan.index'));

    $permohonan->refresh();
    expect($permohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN)
        ->and($permohonan->revisi_ke)->toBe(1);
});

/**
 * Menguji isolasi 4 akun PPK agar PPK lain ditolak 403 saat menyetujui usulan bukan haknya.
 *
 * Parameter    : `ppk2` mengirim keputusan atas surat yang `id_user_ppk_awal`-nya milik `ppk1`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-16-TA`
 */
test('VERIF-16-TA: akun PPK lain ditolak 403 menyetujui usulan bukan haknya', function () {
    $pengusul = makeSimPbjUser('user');
    $ppk1 = makeSimPbjUser('ppk', ['username' => 'ppk_1']);
    $ppk2 = makeSimPbjUser('ppk', ['username' => 'ppk_2']);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'id_user_ppk_awal' => $ppk1->id_user,
    ]);

    $this->actingAs($ppk2)
        ->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
        ])
        ->assertForbidden();
});

/**
 * Menguji evaluasi dual approval otomatis mengubah status ke `disetujui` dan meneruskan berkas ke PPBJ.
 *
 * Parameter    : Perencanaan & PPK sudah ACC, lalu Wadir II menyetujui sebagai penentu akhir.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=VERIF-17-TW`
 */
test('VERIF-17-TW: dual approval otomatis menyetujui penuh usulan dan meneruskan ke PPBJ', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $mak = makeSimPbjMak($perencanaan);
    $permohonan = makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'DUAL-ACC/2026',
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => $permohonan->estimasi_total_pagu,
        'tanggal_alokasi' => now()->toDateString(),
    ]);
    VerifikasiParalel::create([
        'id_user' => $perencanaan->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
    ]);
    VerifikasiParalel::create([
        'id_user' => $ppk->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PPK,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
    ]);

    $this->actingAs($wadir2)
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-W2/DUAL/2026',
        ])
        ->assertRedirect();

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI);
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'PERSETUJUAN_PENUH_AWAL_KE_PPBJ',
        'id_entitas' => $permohonan->nomor_surat,
    ]);
});
