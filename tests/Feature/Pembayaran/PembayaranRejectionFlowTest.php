<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Memverifikasi alur penolakan memo bayar, perbaikan berkas ditolak (dengan dan tanpa perubahan nominal), penyembunyian paket ditolak dari Panel 1, penolakan format bukti transfer terlarang, serta blokir 403 pemohon (BAYAR-07-TP, BAYAR-10-TF, BAYAR-11-TW, BAYAR-13-TA).
 */

use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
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
 * Menyiapkan paket kontrak lengkap dengan BAST diterima agar siap memasuki alur pengajuan dan penolakan pembayaran.
 *
 * @return array{pengaju: User, ppbj: User, ppk: User, wadir2: User, keuangan: User, paket: PaketPengadaan}
 *
 * Contoh pemanggilan:
 * `$ctx = siapkanPaketKontrakBastDiterima();`
 */
function siapkanPaketKontrakBastDiterima(): array
{
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $wadir2 = User::where('username', 'wadir2')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-REJ-2026-001',
        'judul_pengadaan' => 'Pengadaan Perangkat Uji Pembayaran',
        'estimasi_total_pagu' => 112000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => '2026-11-20',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-REJ-2026-001',
        'nama_paket' => 'Paket Perangkat Uji Pembayaran',
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => 112000000,
        'nominal_harga_akhir' => 112000000,
        'status_paket' => 'penerimaan_selesai',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-11-21',
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    KontrakSPK::create([
        'nomor_spk' => 'SPK-REJ-2026-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_LUMPSUM,
        'status_spk' => KontrakSPK::STATUS_AKTIF,
        'tanggal_spk' => '2026-11-22',
        'tanggal_mulai' => '2026-11-22',
        'tanggal_selesai' => '2026-12-22',
        'jadwal_pengiriman' => '2026-12-15',
        'nilai_kontrak' => 112000000,
        'file_spk' => 'spk/rej-spk.pdf',
    ]);

    PenerimaanBarang::create([
        'nomor_bast' => 'BAST-REJ-2026-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $perlengkapan->id_user,
        'tanggal_penerimaan' => '2026-11-25',
        'status_fisik' => PenerimaanBarang::STATUS_TERIMA,
        'kategori_belanja' => 'belanja_modal',
        'file_bast_signed' => 'bast/rej-bast.pdf',
    ]);

    return compact('pengaju', 'ppbj', 'ppk', 'wadir2', 'keuangan', 'paket');
}

/**
 * Memverifikasi BAYAR-07-TP & BAYAR-11-TW:
 * penolakan memo PPK menyembunyikan paket dari Panel 1 agar tidak terjadi pengajuan ganda,
 * perbaikan berkas tanpa ubah nominal menjaga ACC Wadir II tetap sah, dan perubahan nominal mereset kedua memo.
 */
it('hides packets with rejected payments from Panel 1 and preserves or resets memo approvals accurately on resubmission (BAYAR-07-TP, BAYAR-11-TW)', function (): void {
    $ctx = siapkanPaketKontrakBastDiterima();

    // 1. PPBJ mengajukan tagihan 100% sebesar Rp 112 juta.
    $this->actingAs($ctx['ppbj'])
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/REJ/2026/001',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 112000000,
            'tanggal_pengajuan' => '2026-11-28',
            'nomor_kwitansi' => 'KWT/REJ/001',
            'file_kwitansi' => UploadedFile::fake()->create('kwt.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/REJ/001',
            'file_invoice' => UploadedFile::fake()->create('inv.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    $memoWadir = MemoBayar::where('nomor_pembayaran', 'SPP/REJ/2026/001')->where('role_approver', 'wadir_2')->firstOrFail();
    $memoPpk = MemoBayar::where('nomor_pembayaran', 'SPP/REJ/2026/001')->where('role_approver', 'ppk')->firstOrFail();

    // Wadir II menyetujui, sedangkan PPK menolak karena faktur pajak kurang.
    $this->actingAs($ctx['wadir2'])
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memoWadir->id,
            'status_memo' => 'disetujui',
            'file_memo' => UploadedFile::fake()->create('memo_wadir.pdf', 40, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ctx['ppk'])
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memoPpk->id,
            'status_memo' => 'ditolak',
            'catatan_memo' => 'Faktur pajak vendor belum dilampirkan dalam berkas penunjang.',
        ])
        ->assertRedirect(route('pembayaran.index'));

    expect(Pembayaran::findOrFail('SPP/REJ/2026/001')->status_pembayaran)->toBe(Pembayaran::STATUS_DITOLAK);

    // memastikan paket yang sedang punya berkas ditolak tampil di Panel Ditolak dan TIDAK muncul ganda di Panel 1.
    $this->actingAs($ctx['ppbj'])
        ->get(route('pembayaran.index'))
        ->assertOk()
        ->assertSee('Berkas Pembayaran Ditolak')
        ->assertSee('SPP/REJ/2026/001')
        ->assertViewHas('bastSiapBayar', fn ($list): bool => $list->where('nomor_paket', $ctx['paket']->nomor_paket)->isEmpty());

    // 2. BAYAR-11-TW tanpa ubah nominal: PPBJ hanya melampirkan dokumen penunjang -> memo PPK kembali menunggu, ACC Wadir II tetap terjaga.
    $this->actingAs($ctx['ppbj'])
        ->put(route('pembayaran.update', 'SPP/REJ/2026/001'), [
            'file_dokumen_penunjang' => UploadedFile::fake()->create('faktur_pajak_lengkap.pdf', 50, 'application/pdf'),
            'catatan_perbaikan_ppbj' => 'Faktur pajak resmi sudah dilampirkan.',
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHas('success');

    expect(Pembayaran::findOrFail('SPP/REJ/2026/001')->status_pembayaran)->toBe('reviu_memo')
        ->and($memoWadir->fresh()->status_memo)->toBe('disetujui')
        ->and($memoPpk->fresh()->status_memo)->toBe('menunggu');

    // 3. Jika ditolak ulang lalu PPBJ mengubah nominal pengajuan (mis. 112jt -> 60jt), kedua memo wajib direset ke menunggu.
    $this->actingAs($ctx['ppk'])
        ->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memoPpk->id,
            'status_memo' => 'ditolak',
            'catatan_memo' => 'Sesuaikan ke termin 1 sebesar Rp 60 juta.',
        ])
        ->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ctx['ppbj'])
        ->put(route('pembayaran.update', 'SPP/REJ/2026/001'), [
            'nominal_pengajuan' => 60000000,
            'catatan_perbaikan_ppbj' => 'Diubah menjadi Termin 1 Rp 60 juta.',
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHas('success');

    expect((float) Pembayaran::findOrFail('SPP/REJ/2026/001')->nominal_pengajuan)->toBe(60000000.0)
        ->and($memoWadir->fresh()->status_memo)->toBe('menunggu')
        ->and($memoPpk->fresh()->status_memo)->toBe('menunggu');
});

/**
 * Memverifikasi BAYAR-10-TF dan BAYAR-13-TA:
 * pencairan SP2D menolak bukti transfer berformat non-PDF/gambar (.zip) serta pemohon biasa diblokir 403 di /pembayaran.
 */
it('rejects non-pdf transfer proof on sp2d and returns 403 for regular requester on pembayaran routes (BAYAR-10-TF, BAYAR-13-TA)', function (): void {
    $ctx = siapkanPaketKontrakBastDiterima();

    // BAYAR-13-TA: pengguna role pemohon (user) dicegat HTTP 403 saat mengakses /pembayaran.
    $this->actingAs($ctx['pengaju'])
        ->get(route('pembayaran.index'))
        ->assertForbidden();

    Pembayaran::create([
        'nomor_pembayaran' => 'SPP/REJ/2026/002',
        'nomor_paket' => $ctx['paket']->nomor_paket,
        'id_user_pengaju' => $ctx['ppbj']->id_user,
        'tahap_termin' => 1,
        'nominal_pengajuan' => 112000000,
        'tanggal_pengajuan' => '2026-11-28',
        'status_pembayaran' => Pembayaran::STATUS_PERINTAH_BAYAR,
    ]);

    // BAYAR-10-TF: berkas .zip pada bukti transfer SP2D wajib ditolak tanpa membuat transaksi pencairan.
    $this->actingAs($ctx['keuangan'])
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => 'SPP/REJ/2026/002',
            'nomor_transaksi' => 'SP2D/BADFILE/001',
            'tanggal_cair' => '2026-11-29',
            'nominal_cair' => 112000000,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create('bukti.zip', 50, 'application/zip'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors('file_bukti_transfer');

    expect(TransaksiPencairan::where('nomor_transaksi_bank', 'SP2D/BADFILE/001')->exists())->toBeFalse();
});
