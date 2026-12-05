<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji validasi batas maksimum nominal pengajuan pembayaran (BAYAR-04-TB) terhadap nilai kontrak, akumulasi multi-termin, dan jalur Belanja Langsung.
 */

use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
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
 * Menyiapkan paket kontrak (> 50 juta) beserta BAST diterima agar siap diajukan pembayaran.
 *
 * @param  float  $nilaiKontrak  Nilai kontrak perikatan yang menjadi batas maksimum pengajuan.
 * @return array{ppbj: User, paket: PaketPengadaan, kontrak: KontrakSPK, bast: PenerimaanBarang}
 *
 * Contoh pemanggilan:
 * `$ctx = buatPaketKontrakSiapBayar(112000000);`
 */
function buatPaketKontrakSiapBayar(float $nilaiKontrak): array
{
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-BYR-2026-001',
        'judul_pengadaan' => 'Pengadaan Perangkat Laboratorium',
        'estimasi_total_pagu' => $nilaiKontrak,
        'status_permohonan' => 'diproses_ppbj',
        'tanggal_pengajuan' => '2026-11-20',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-BYR-2026-001',
        'nama_paket' => 'Paket Perangkat Laboratorium',
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => $nilaiKontrak,
        'nominal_harga_perkiraan' => $nilaiKontrak,
        'nominal_harga_akhir' => $nilaiKontrak,
        'alokasi_pagu_paket' => $nilaiKontrak,
        'status_paket' => PaketPengadaan::STATUS_SPK_TERBIT,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-11-21',
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $kontrak = KontrakSPK::create([
        'nomor_spk' => 'SPK-BYR-2026-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_LUMPSUM,
        'status_spk' => 'aktif',
        'tanggal_spk' => '2026-11-22',
        'tanggal_mulai' => '2026-11-22',
        'tanggal_selesai' => '2026-12-22',
        'jadwal_pengiriman' => '2026-12-20',
        'nilai_kontrak' => $nilaiKontrak,
        'file_spk' => 'spk/dummy-spk.pdf',
    ]);

    $bast = PenerimaanBarang::create([
        'nomor_bast' => 'BAST-BYR-2026-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $perlengkapan->id_user,
        'tanggal_penerimaan' => '2026-11-25',
        'status_fisik' => PenerimaanBarang::STATUS_TERIMA,
        'kategori_belanja' => 'belanja_barang',
        'file_bast_signed' => 'bast/dummy-bast.pdf',
        'waktu_selesai_inspeksi' => now()->startOfSecond(),
    ]);

    return compact('ppbj', 'paket', 'kontrak', 'bast');
}

/**
 * Menguji BAYAR-04-TB: pengajuan nominal Rp 150.000.000 pada kontrak Rp 112.000.000 ditolak baik via web maupun JSON,
 * tanpa menyimpan tagihan atau meneruskan memo bayar ke Wadir II & PPK, serta input UI memasang binding atribut max.
 */
it('rejects payment submission exceeding contract value and prevents memo creation (BAYAR-04-TB)', function (): void {
    $ctx = buatPaketKontrakSiapBayar(112000000);

    $this->actingAs($ctx['ppbj'])
        ->get(route('pembayaran.index'))
        ->assertOk()
        ->assertSee(':max="maxNominal > 0 ? maxNominal : null"', false);

    $response = $this->actingAs($ctx['ppbj'])
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/OVER01',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 150000000,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => 'KWT/2026/OVER01',
            'file_kwitansi' => UploadedFile::fake()->create('kwitansi.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/2026/OVER01',
            'file_invoice' => UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf'),
        ]);

    $response->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors([
            'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
        ]);

    $this->assertDatabaseMissing('pembayaran', ['nomor_pembayaran' => 'SPP/2026/OVER01']);
    expect(MemoBayar::where('nomor_pembayaran', 'SPP/2026/OVER01')->count())->toBe(0);
    expect($ctx['paket']->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_SPK_TERBIT);

    // memastikan permintaan klien JSON menerima status 422 terstruktur sesuai aturan penanganan error HTTP.
    $jsonResponse = $this->actingAs($ctx['ppbj'])
        ->postJson(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/OVER02',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 150000000,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => 'KWT/2026/OVER02',
            'file_kwitansi' => UploadedFile::fake()->create('kwitansi.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/2026/OVER02',
            'file_invoice' => UploadedFile::fake()->create('invoice.pdf', 50, 'application/pdf'),
        ]);

    $jsonResponse->assertUnprocessable()
        ->assertJsonValidationErrors([
            'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
        ]);

    $this->assertDatabaseMissing('pembayaran', ['nomor_pembayaran' => 'SPP/2026/OVER02']);
});

/**
 * Memastikan pengajuan multi-termin memperhitungkan sisa batas kontrak sehingga akumulasi termin
 * tidak dapat melebihi nilai kontrak, sementara pengajuan tepat sebesar sisa batas diizinkan.
 */
it('enforces remaining contract balance across multiple payment installments', function (): void {
    $ctx = buatPaketKontrakSiapBayar(112000000);

    $this->actingAs($ctx['ppbj'])
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/TERM01',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 70000000,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => 'KWT/2026/TERM01',
            'file_kwitansi' => UploadedFile::fake()->create('kwitansi1.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/2026/TERM01',
            'file_invoice' => UploadedFile::fake()->create('invoice1.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasNoErrors();

    $overTermin = $this->actingAs($ctx['ppbj'])
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/TERM02-OVER',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 2,
            'nominal_pengajuan' => 50000000,
            'tanggal_pengajuan' => '2026-11-30',
            'nomor_kwitansi' => 'KWT/2026/TERM02',
            'file_kwitansi' => UploadedFile::fake()->create('kwitansi2.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/2026/TERM02',
            'file_invoice' => UploadedFile::fake()->create('invoice2.pdf', 50, 'application/pdf'),
        ]);

    $overTermin->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors([
            'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
        ]);

    $this->assertDatabaseMissing('pembayaran', ['nomor_pembayaran' => 'SPP/2026/TERM02-OVER']);

    $exactTermin = $this->actingAs($ctx['ppbj'])
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/TERM02-EXACT',
            'nomor_paket' => $ctx['paket']->nomor_paket,
            'tahap_termin' => 2,
            'nominal_pengajuan' => 42000000,
            'tanggal_pengajuan' => '2026-11-30',
            'nomor_kwitansi' => 'KWT/2026/TERM02B',
            'file_kwitansi' => UploadedFile::fake()->create('kwitansi2b.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/2026/TERM02B',
            'file_invoice' => UploadedFile::fake()->create('invoice2b.pdf', 50, 'application/pdf'),
        ]);

    $exactTermin->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('pembayaran', [
        'nomor_pembayaran' => 'SPP/2026/TERM02-EXACT',
        'nominal_pengajuan' => 42000000,
    ]);
});

/**
 * Memastikan paket Belanja Langsung (<= 50jt tanpa kontrak) tetap dibatasi oleh realisasi harga akhir
 * dan pengajuan lama berstatus ditolak tidak memotong sisa batas pembayaran.
 */
it('caps direct procurement payments at realized amount and ignores rejected prior submissions', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'SRT-BL-2026-001',
        'judul_pengadaan' => 'Pengadaan ATK Jurusan',
        'estimasi_total_pagu' => 25000000,
        'status_permohonan' => 'diproses_ppbj',
        'tanggal_pengajuan' => '2026-11-20',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-BL-2026-001',
        'nama_paket' => 'Paket ATK Belanja Langsung',
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'nilai_hps' => 25000000,
        'nominal_harga_perkiraan' => 25000000,
        'nominal_harga_akhir' => 25000000,
        'alokasi_pagu_paket' => 25000000,
        'nomor_kwitansi_belanja' => 'KWT-BL-2026-001',
        'file_kwitansi_belanja' => 'kwitansi/existing-bl.pdf',
        'status_paket' => PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-11-21',
        'id_user_ppbj' => $ppbj->id_user,
    ]);

    // menambahkan riwayat pengajuan ditolak untuk memastikan nominal ditolak tidak menggerus sisa batas bayar.
    Pembayaran::create([
        'nomor_pembayaran' => 'SPP/2026/BL-DITOLAK',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 1,
        'nominal_pengajuan' => 20000000,
        'tanggal_pengajuan' => '2026-11-28',
        'status_pembayaran' => Pembayaran::STATUS_DITOLAK,
    ]);

    $overResponse = $this->actingAs($ppbj)
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/BL-OVER',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 30000000,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => 'KWT-BL-2026-001',
            'nomor_invoice' => 'INV/2026/BL-OVER',
            'file_invoice' => UploadedFile::fake()->create('invoice-bl.pdf', 50, 'application/pdf'),
        ]);

    $overResponse->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasErrors([
            'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
        ]);

    $this->assertDatabaseMissing('pembayaran', ['nomor_pembayaran' => 'SPP/2026/BL-OVER']);

    $validResponse = $this->actingAs($ppbj)
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/2026/BL-OK',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 25000000,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => 'KWT-BL-2026-001',
            'nomor_invoice' => 'INV/2026/BL-OK',
            'file_invoice' => UploadedFile::fake()->create('invoice-bl-ok.pdf', 50, 'application/pdf'),
        ]);

    $validResponse->assertRedirect(route('pembayaran.index'))
        ->assertSessionHasNoErrors();

    $this->assertDatabaseHas('pembayaran', [
        'nomor_pembayaran' => 'SPP/2026/BL-OK',
        'nominal_pengajuan' => 25000000,
        'status_pembayaran' => 'reviu_memo',
    ]);
});
