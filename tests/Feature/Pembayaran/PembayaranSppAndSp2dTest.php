<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji penerbitan SPP pasca dual approval, eksekusi pencairan SP2D, validasi format bukti transfer, perbaikan berkas pembayaran ditolak, status lunas otomatis, serta otorisasi 403 bagi pemohon (BAYAR-08-TP s.d. BAYAR-13-TA).
 */

use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\TransaksiPencairan;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji penerbitan SPP oleh PPBJ setelah kedua memo bayar (Wadir II dan PPK) disetujui.
 *
 * Parameter    : Pembayaran dengan dua memo berstatus `disetujui`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-08-TP`
 */
test('BAYAR-08-TP: PPBJ menerbitkan SPP pasca dual approval memo', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'penerimaan_selesai']);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, ['status_pembayaran' => 'reviu_memo']);
    MemoBayar::create([
        'id_user' => $wadir2->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_WADIR_2,
        'status_memo' => MemoBayar::STATUS_DISETUJUI,
        'tanggal_acc' => now(),
    ]);
    MemoBayar::create([
        'id_user' => $ppk->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_PPK,
        'status_memo' => MemoBayar::STATUS_DISETUJUI,
        'tanggal_acc' => now(),
    ]);

    $this->actingAs($ppbj)
        ->post(route('pembayaran.terbitkan-spp'), [
            'nomor_pembayaran' => $bayar->nomor_pembayaran,
            'file_spp' => fakePdfUpload('spp.pdf'),
        ])
        ->assertRedirect();

    $bayar->refresh();
    expect($bayar->status_pembayaran)->toBe(Pembayaran::STATUS_PERINTAH_BAYAR)
        ->and($bayar->tanggal_perintah_bayar)->not->toBeNull();
});

/**
 * Menguji eksekusi pencairan dana SP2D oleh Bagian Keuangan beserta unggah bukti transfer PDF.
 *
 * Parameter    : Tagihan `perintah_bayar` sebesar Rp112 juta dicairkan penuh.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-09-TP`
 */
test('BAYAR-09-TP: keuangan mengeksekusi pencairan dana SP2D dan bukti transfer', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $keuangan = makeSimPbjUser('keuangan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 112_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['nilai_hps' => 112_000_000, 'status_paket' => 'penerimaan_selesai']);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 112_000_000]);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, [
        'nominal_pengajuan' => 112_000_000,
        'status_pembayaran' => Pembayaran::STATUS_PERINTAH_BAYAR,
    ]);

    $this->actingAs($keuangan)
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => $bayar->nomor_pembayaran,
            'nomor_transaksi' => 'TRF/BANK-DKI/2026/9981',
            'tanggal_cair' => now()->toDateString(),
            'nominal_cair' => 112_000_000,
            'bank_tujuan' => 'Bank DKI',
            'file_bukti_transfer' => fakePdfUpload('slip_transfer_bank.pdf'),
            'keterangan_cair' => 'Dana telah ditransfer ke rekening PT Solusi Cipta Teknologi.',
        ])
        ->assertRedirect();

    expect(TransaksiPencairan::find('TRF/BANK-DKI/2026/9981'))->not->toBeNull()
        ->and($bayar->fresh()->status_pembayaran)->toBe(Pembayaran::STATUS_LUNAS)
        ->and($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_SELESAI);
});

/**
 * Menguji penolakan pencairan SP2D jika berkas bukti transfer bukan PDF atau gambar.
 *
 * Parameter    : Berkas palsu `bukti.zip`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-10-TF`
 */
test('BAYAR-10-TF: eksekusi pencairan gagal jika bukti transfer bukan PDF atau gambar', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $keuangan = makeSimPbjUser('keuangan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'penerimaan_selesai']);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, ['status_pembayaran' => Pembayaran::STATUS_PERINTAH_BAYAR]);

    $this->actingAs($keuangan)
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => $bayar->nomor_pembayaran,
            'nomor_transaksi' => 'TRF/ZIP/001',
            'tanggal_cair' => now()->toDateString(),
            'nominal_cair' => 100_000_000,
            'bank_tujuan' => 'Bank DKI',
            'file_bukti_transfer' => UploadedFile::fake()->create('bukti.zip', 50, 'application/zip'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors(['file_bukti_transfer']);
});

/**
 * Menguji perbaikan berkas pembayaran yang ditolak mereset status tagihan ke `reviu_memo` dan memo menjadi `menunggu`.
 *
 * Parameter    : PUT `pembayaran.update` membawa berkas faktur pajak baru.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-11-TW`
 */
test('BAYAR-11-TW: PPBJ memperbarui berkas pembayaran yang ditolak', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'penerimaan_selesai']);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, ['status_pembayaran' => Pembayaran::STATUS_DITOLAK]);
    $memo = MemoBayar::create([
        'id_user' => $wadir2->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_WADIR_2,
        'status_memo' => MemoBayar::STATUS_DITOLAK,
    ]);

    $this->actingAs($ppbj)
        ->put(route('pembayaran.update', ['nomor_pembayaran' => $bayar->nomor_pembayaran]), [
            'file_dokumen_penunjang' => fakePdfUpload('faktur_pajak_lengkap.pdf'),
            'catatan_perbaikan_ppbj' => 'Faktur pajak sudah dilampirkan.',
        ])
        ->assertRedirect();

    expect($bayar->fresh()->status_pembayaran)->toBe('reviu_memo')
        ->and($memo->fresh()->status_memo)->toBe(MemoBayar::STATUS_MENUNGGU);
});

/**
 * Menguji pelunasan otomatis seluruh siklus (pembayaran `lunas`, paket `selesai`, permohonan `selesai`) pasca transfer bank.
 *
 * Parameter    : Pencairan SP2D senilai penuh terhadap nilai paket/kontrak.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-12-TW`
 */
test('BAYAR-12-TW: status pembayaran lunas dan paket selesai pasca transfer bank', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $keuangan = makeSimPbjUser('keuangan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 90_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['nilai_hps' => 90_000_000, 'status_paket' => 'penerimaan_selesai']);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 90_000_000]);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, [
        'nominal_pengajuan' => 90_000_000,
        'status_pembayaran' => Pembayaran::STATUS_PERINTAH_BAYAR,
    ]);

    $this->actingAs($keuangan)
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => $bayar->nomor_pembayaran,
            'nomor_transaksi' => 'TRF/LUNAS/2026/01',
            'tanggal_cair' => now()->toDateString(),
            'nominal_cair' => 90_000_000,
            'bank_tujuan' => 'Bank Mandiri',
            'file_bukti_transfer' => fakePdfUpload('bukti_lunas.pdf'),
        ])
        ->assertRedirect();

    expect($bayar->fresh()->status_pembayaran)->toBe(Pembayaran::STATUS_LUNAS)
        ->and($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_SELESAI)
        ->and($ctx['permohonan']->fresh()->status_permohonan)->toBe('selesai');
});

/**
 * Menguji penolakan HTTP 403 saat pengguna role Pemohon mengakses modul Pembayaran.
 *
 * Parameter    : Akun pengusul (`user`) membuka GET `/pembayaran`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-13-TA`
 */
test('BAYAR-13-TA: pengguna role pemohon ditolak 403 mengakses modul pembayaran', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->get(route('pembayaran.index'))
        ->assertForbidden();
});
