<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji antrean paket BAST siap bayar, pengajuan berkas pembayaran, validasi field wajib dan batas kontrak, persetujuan paralel memo bayar Wadir II dan PPK, serta penolakan memo bayar (BAYAR-01-TP s.d. BAYAR-07-TP).
 */

use App\Models\MemoBayar;
use App\Models\Pembayaran;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji tampilan antrean paket BAST selesai yang siap diajukan pembayaran.
 *
 * Parameter    : Paket `penerimaan_selesai` dilengkapi kontrak dan BAST sah.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-01-TP`
 */
test('BAYAR-01-TP: menampilkan antrean paket BAST selesai siap diajukan pembayaran', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nama_paket' => 'Paket Antrean Bayar 01',
        'status_paket' => 'penerimaan_selesai',
    ]);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 100_000_000]);
    makeSimPbjBast($paket, $perlengkapan, ['nomor_bast' => 'BAST/BYR/001']);

    $this->actingAs($ppbj)
        ->get(route('pembayaran.index'))
        ->assertOk()
        ->assertSee('Paket Antrean Bayar 01')
        ->assertSee('BAST/BYR/001');
});

/**
 * Menguji pengajuan dokumen pembayaran oleh PPBJ membentuk status `reviu_memo` dan 2 memo paralel (Wadir II & PPK).
 *
 * Parameter    : Kwitansi, invoice, termin 1, dan nominal sesuai kontrak.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-02-TP`
 */
test('BAYAR-02-TP: PPBJ mengajukan dokumen pembayaran dan membentuk dual memo', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 80_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 80_000_000,
        'status_paket' => 'penerimaan_selesai',
    ]);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 80_000_000]);
    makeSimPbjBast($paket, $perlengkapan);

    $this->actingAs($ppbj)
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'PAY/2026/002',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 80_000_000,
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'nomor_kwitansi' => 'KWT/PL/20261130/512',
            'file_kwitansi' => fakePdfUpload('kwitansi.pdf'),
            'nomor_invoice' => 'INV-2026-088',
            'file_invoice' => fakePdfUpload('invoice.pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHas('success');

    $pembayaran = Pembayaran::findOrFail('PAY/2026/002');
    expect($pembayaran->status_pembayaran)->toBe('reviu_memo')
        ->and(MemoBayar::where('nomor_pembayaran', 'PAY/2026/002')->count())->toBe(2);
});

/**
 * Menguji penolakan pengajuan pembayaran ketika field wajib server dikosongkan (`nomor_paket`, `tahap_termin`, `nominal_pengajuan`, `nomor_kwitansi`).
 *
 * Parameter    : Payload pengajuan kosong.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-03-TF`
 */
test('BAYAR-03-TF: pengajuan pembayaran gagal karena field wajib kosong', function () {
    $ppbj = makeSimPbjUser('ppbj');

    $this->actingAs($ppbj)
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.pengajuan'), [
            'nomor_paket' => '',
            'tahap_termin' => '',
            'nominal_pengajuan' => '',
            'nomor_kwitansi' => '',
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors(['nomor_paket', 'tahap_termin', 'nominal_pengajuan', 'nomor_kwitansi']);
});

/**
 * Menguji penolakan pengajuan pembayaran apabila nominal melebihi nilai kontrak perikatan.
 *
 * Parameter    : Nilai kontrak Rp112 juta, nominal pengajuan Rp150 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-04-TB`
 */
test('BAYAR-04-TB: pengajuan pembayaran gagal jika nominal melebihi nilai kontrak', function () {
    Storage::fake('public');
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 112_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nilai_hps' => 112_000_000,
        'status_paket' => 'penerimaan_selesai',
    ]);
    makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 112_000_000]);
    makeSimPbjBast($paket, $perlengkapan);

    $this->actingAs($ppbj)
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'PAY/OVER/001',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 150_000_000,
            'nomor_kwitansi' => 'KWT/OVER/001',
            'file_kwitansi' => fakePdfUpload('kwitansi.pdf'),
            'nomor_invoice' => 'INV/OVER/001',
            'file_invoice' => fakePdfUpload('invoice.pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors('nominal_pengajuan');

    expect(session('errors')->first('nominal_pengajuan'))->toContain('melebihi');
});

/**
 * Menguji persetujuan (ACC) disposisi Memo Bayar oleh Wakil Direktur II.
 *
 * Parameter    : Memo bayar Wadir II disetujui lengkap dengan nomor memo dan unggahan PDF.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-05-TP`
 */
test('BAYAR-05-TP: Wadir II menyetujui disposisi memo bayar', function () {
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
    $memo = MemoBayar::create([
        'id_user' => $wadir2->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_WADIR_2,
        'status_memo' => MemoBayar::STATUS_MENUNGGU,
    ]);

    $this->actingAs($wadir2)
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memo->id,
            'status_memo' => 'disetujui',
            'nomor_memo' => 'MEMO-BAYAR/2026/583',
            'file_memo' => fakePdfUpload('memo_wadir2.pdf'),
        ])
        ->assertRedirect();

    $memo->refresh();
    expect($memo->status_memo)->toBe(MemoBayar::STATUS_DISETUJUI)
        ->and($memo->tanggal_acc)->not->toBeNull();
});

/**
 * Menguji persetujuan (ACC) disposisi Memo Bayar oleh PPK penanggung jawab paket.
 *
 * Parameter    : Memo bayar PPK disetujui lengkap dengan nomor memo dan unggahan PDF.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-06-TP`
 */
test('BAYAR-06-TP: PPK menyetujui disposisi memo bayar', function () {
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
    $memo = MemoBayar::create([
        'id_user' => $ppk->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_PPK,
        'status_memo' => MemoBayar::STATUS_MENUNGGU,
    ]);

    $this->actingAs($ppk)
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memo->id,
            'status_memo' => 'disetujui',
            'nomor_memo' => 'MEMO-PPK1/BYR/2026/01',
            'file_memo' => fakePdfUpload('memo_ppk.pdf'),
        ])
        ->assertRedirect();

    $memo->refresh();
    expect($memo->status_memo)->toBe(MemoBayar::STATUS_DISETUJUI)
        ->and($memo->tanggal_acc)->not->toBeNull();
});

/**
 * Menguji penolakan Memo Bayar oleh Wadir II atau PPK mengubah status pembayaran menjadi `ditolak`.
 *
 * Parameter    : `status_memo = ditolak` disertai catatan faktur pajak.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=BAYAR-07-TP`
 */
test('BAYAR-07-TP: Wadir II atau PPK menolak memo pembayaran dengan catatan alasan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'penerimaan_selesai']);
    $bayar = makeSimPbjPembayaran($paket, $ppbj, ['status_pembayaran' => 'reviu_memo']);
    $memo = MemoBayar::create([
        'id_user' => $wadir2->id_user,
        'nomor_pembayaran' => $bayar->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_WADIR_2,
        'status_memo' => MemoBayar::STATUS_MENUNGGU,
    ]);

    $this->actingAs($wadir2)
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memo->id,
            'status_memo' => 'ditolak',
            'catatan_memo' => 'Faktur pajak vendor belum dilampirkan dalam berkas penunjang.',
        ])
        ->assertRedirect();

    expect($memo->fresh()->status_memo)->toBe(MemoBayar::STATUS_DITOLAK)
        ->and($bayar->fresh()->status_pembayaran)->toBe(Pembayaran::STATUS_DITOLAK);
});
