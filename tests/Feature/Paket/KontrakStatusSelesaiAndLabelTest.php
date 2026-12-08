<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji transisi otomatis status kontrak menjadi selesai saat pencairan SP2D, penyaringan status aktif/selesai pada daftar kontrak, dan label Surat Kontrak saat penerbitan.
 */

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Menguji transisi status KontrakSPK dari aktif menjadi selesai begitu pencairan SP2D Keuangan dicatat,
 * sekaligus memastikan filter daftar kontrak hanya menyediakan opsi aktif/selesai yang bekerja akurat.
 */
it('marks kontrak as selesai when SP2D disbursement is recorded and filters kontrak list by aktif/selesai', function (): void {
    Storage::fake('public');

    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '099/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Switch Core Kampus',
        'estimasi_total_pagu' => 120000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        'tanggal_pengajuan' => '2026-12-01',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-KTR-SLS-001',
        'nama_paket' => 'Paket Switch Core Kampus',
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => 120000000,
        'nominal_harga_perkiraan' => 120000000,
        'nominal_harga_akhir' => 115000000,
        'alokasi_pagu_paket' => 115000000,
        'status_paket' => 'penerimaan_selesai',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-12-02',
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $kontrak = KontrakSPK::create([
        'nomor_spk' => 'SPK-SLS/2026/001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_LUMPSUM,
        'status_spk' => KontrakSPK::STATUS_AKTIF,
        'tanggal_spk' => '2026-12-03',
        'tanggal_mulai' => '2026-12-03',
        'tanggal_selesai' => '2026-12-20',
        'jadwal_pengiriman' => '2026-12-18',
        'nilai_kontrak' => 115000000,
        'file_spk' => 'spk/switch-core.pdf',
    ]);

    $pembayaran = Pembayaran::create([
        'nomor_pembayaran' => 'BYR-SLS/2026/001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'status_pembayaran' => 'perintah_bayar',
        'nominal_pengajuan' => 115000000,
        'tanggal_pengajuan' => '2026-12-05',
        'nomor_spp' => 'SPP-SLS/2026/001',
    ]);

    // memastikan sebelum pencairan SP2D, kontrak berada pada filter aktif dan halaman tidak lagi menampilkan opsi usang terbit maupun catatan_spk.
    $this->actingAs($ppbj)
        ->get(route('kontrak.index', ['tab' => 'daftar', 'status_spk' => 'aktif']))
        ->assertOk()
        ->assertSee('SPK-SLS/2026/001')
        ->assertDontSee('value="terbit"', false)
        ->assertDontSee('name="catatan_spk"', false);

    // mencairkan dana SP2D melalui endpoint Keuangan untuk memicu penutupan siklus pembayaran, paket, permohonan, dan kontrak.
    $this->actingAs($keuangan)
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
            'nomor_transaksi' => 'SP2D-SLS-2026-001',
            'tanggal_cair' => '2026-12-08',
            'nominal_cair' => 115000000,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create('bukti_sp2d.pdf', 80, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    expect($kontrak->fresh()->status_spk)->toBe(KontrakSPK::STATUS_SELESAI)
        ->and($paket->fresh()->status_paket)->toBe('selesai')
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_SELESAI);

    // memverifikasi kontrak kini muncul pada filter status selesai dan tidak lagi muncul di filter aktif.
    $this->actingAs($ppbj)
        ->get(route('kontrak.index', ['tab' => 'daftar', 'status_spk' => 'selesai']))
        ->assertOk()
        ->assertSee('SPK-SLS/2026/001');

    $this->actingAs($ppbj)
        ->get(route('kontrak.index', ['tab' => 'daftar', 'status_spk' => 'aktif']))
        ->assertOk()
        ->assertDontSee('SPK-SLS/2026/001');
});

/**
 * Menguji normalisasi label pesan sukses untuk dokumen bertipe surat_kontrak agar tidak jatuh ke fallback huruf kapital.
 */
it('formats surat_kontrak flash label as Surat Kontrak when publishing a contract', function (): void {
    Storage::fake('public');

    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '100/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Server Virtualisasi',
        'estimasi_total_pagu' => 250000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        'tanggal_pengajuan' => '2026-12-01',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-KTR-LBL-001',
        'nama_paket' => 'Paket Server Virtualisasi',
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'nilai_hps' => 250000000,
        'nominal_harga_perkiraan' => 250000000,
        'alokasi_pagu_paket' => 250000000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-12-02',
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $validPdf = UploadedFile::fake()->createWithContent(
        'surat_kontrak.pdf',
        "%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\n%%EOF"
    );

    $response = $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Solusi Data Nusantara',
            'tipe_dokumen' => 'surat_kontrak',
            'nomor_kontrak_spk' => 'KTR-PNJ/20261208/100',
            'nilai_kontrak' => 245000000,
            'tanggal_mulai' => '2026-12-08',
            'tanggal_selesai' => '2026-12-30',
            'sifat_kontrak' => 'lump_sum',
            'file_spk' => $validPdf,
            'reminder_targets_configured' => '1',
            'reminder_targets' => ['ppbj', 'keuangan'],
        ]);

    $response->assertRedirect(route('kontrak.index'));
    expect((string) session('success'))->toContain('Dokumen kontrak (Surat Kontrak) nomor KTR-PNJ/20261208/100');
});
