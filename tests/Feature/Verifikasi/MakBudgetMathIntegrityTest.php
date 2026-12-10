<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji integritas matematika saldo MAK (+/-) di seluruh 4 tahap pengadaan (Perencanaan/Revisi, Paket/Split/Belanja Langsung, Kontrak/SPK, Pembayaran/SP2D/Multi-Termin) serta akurasi Laporan.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Services\Laporan\Modules\BuildPembayaranSp2dReport;
use App\Services\Laporan\Modules\BuildRekapitulasiDipaReport;
use App\Services\Laporan\ResolveActiveReportModules;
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
 * Memastikan alokasi MAK otomatis menyamakan `estimasi_total_pagu`, kegagalan pindah ke MAK lain
 * tidak merusak alokasi lama, dan aksi Tahan Anggaran mengembalikan saldo alokasi lama ke MAK.
 */
it('syncs estimasi_total_pagu on mak allocation, preserves old mak on failed switch, and releases allocation on holdBudget', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    $makA = AnggaranMAK::create([
        'kode_mak' => 'MAK-MATH-A',
        'uraian_mak' => 'Belanja Operasional A',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 500000000,
        'is_locked' => false,
    ]);

    $makB = AnggaranMAK::create([
        'kode_mak' => 'MAK-MATH-B',
        'uraian_mak' => 'Belanja Operasional B (Saldo Kecil)',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 50000000,
        'sisa_pagu_mak' => 50000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'MATH/ALOKASI/001',
        'judul_pengadaan' => 'Pengadaan Perangkat Uji Matematika',
        'estimasi_total_pagu' => 101010000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
        'status_anggaran' => 'pending',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    // 1. Perencanaan mengalokasikan Rp 200 juta (berbeda dari estimasi awal Rp 101,01 juta): estimasi_total_pagu wajib ikut menjadi Rp 200 juta.
    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $makA->kode_mak,
            'nominal_alokasi' => 200000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk1->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('success');

    expect((float) $makA->fresh()->sisa_pagu_mak)->toBe(300000000.0)
        ->and((float) $permohonan->fresh()->estimasi_total_pagu)->toBe(200000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(200000000.0);

    // 2. Permohonan kembali ke cek_mak_perencanaan (mis. pasca revisi) lalu Perencanaan mencoba pindah ke MAK-B yang saldonya kurang:
    // MAK-A dan alokasi lama TIDAK BOLEH hilang/berubah.
    $permohonan->update(['status_permohonan' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN]);

    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $makB->kode_mak,
            'nominal_alokasi' => 200000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk1->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('error');

    expect((float) $makA->fresh()->sisa_pagu_mak)->toBe(300000000.0)
        ->and((float) $makB->fresh()->sisa_pagu_mak)->toBe(50000000.0)
        ->and(AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->where('kode_mak', $makA->kode_mak)->exists())->toBeTrue();

    // 3. Perencanaan memilih Tahan Anggaran: alokasi Rp 200 juta pada MAK-A wajib dikembalikan utuh ke Rp 500 juta.
    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'kode_mak' => $makA->kode_mak,
            'nominal_alokasi' => 200000000,
            'keputusan_anggaran' => 'tahan',
            'catatan_anggaran' => 'Menunggu revisi DIPA',
        ])
        ->assertRedirect(route('verifikasi.perencanaan'));

    expect((float) $makA->fresh()->sisa_pagu_mak)->toBe(500000000.0)
        ->and(AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->exists())->toBeFalse()
        ->and($permohonan->fresh()->kode_mak)->toBeNull()
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_PENDING_ANGGARAN);
});

/**
 * Mereproduksi skenario kebocoran live DB `-Rp 98.990.000` (divergensi historis `alokasi_mak` vs `estimasi_total_pagu`)
 * serta memastikan kenaikan nominal revisi ditolak bila MAK terkunci.
 */
it('reconciles revision delta against actual alokasi_mak and blocks budget increase when mak is locked', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-REPRO-LEAK',
        'uraian_mak' => 'Belanja Lab TIK',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 300000000,
        'is_locked' => false,
    ]);

    // simulasi data divergen: alokasi_mak = 200jt tetapi estimasi_total_pagu = 101,01jt.
    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'T/3/21/REPRO',
        'judul_pengadaan' => 'Reproduksi Kebocoran Revisi',
        'estimasi_total_pagu' => 101010000,
        'status_permohonan' => 'perlu_revisi',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'kode_mak' => $mak->kode_mak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 200000000,
        'tanggal_alokasi' => now(),
    ]);

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $permohonan->nomor_surat,
            'perihal' => 'Reproduksi Kebocoran Revisi',
            'anggaran_diajukan' => 101010000,
            'keterangan_revisi' => 'Pertahankan nominal 101,01 juta',
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    // selisih 98,99 juta (200jt - 101,01jt) wajib pulih penuh ke sisa_pagu_mak (300jt -> 398,99jt).
    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(398990000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(101010000.0);

    // kunci MAK lalu coba naikkan nominal revisi -> wajib ditolak dan saldo MAK tidak berubah.
    $mak->lock();
    $permohonan->update(['status_permohonan' => 'perlu_revisi']);

    $this->actingAs($pengaju)
        ->from(route('permohonan.index'))
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $permohonan->nomor_surat,
            'perihal' => 'Percobaan Naik Saat Terkunci',
            'anggaran_diajukan' => 150000000,
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('error');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(398990000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(101010000.0);
});

/**
 * Memastikan atomisitas registrasi paket (gagal validasi PPK >200jt tidak mengubah MAK), blokir duplikat paket,
 * blokir re-eksekusi Belanja Langsung, blokir edit paket pasca-Belanja Langsung, serta blokir nilai kontrak <= 50jt pada paket >50jt.
 */
it('guards package creation atomicity, prevents belanja langsung re-execution and edits, and rejects contract value <= 50jt on >50jt packets', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-PKT-GUARD',
        'uraian_mak' => 'Belanja Peralatan Guard',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 1000000000,
        'sisa_pagu_mak' => 850000000,
        'is_locked' => false,
    ]);

    $surat = PermohonanPengadaan::create([
        'nomor_surat' => 'GUARD/PKT/001',
        'judul_pengadaan' => 'Pengadaan Uji Guard Paket',
        'estimasi_total_pagu' => 150000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => null,
        'kode_mak' => $mak->kode_mak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $surat->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 150000000,
        'tanggal_alokasi' => now(),
    ]);

    // 1. Naikkan HPS ke 250jt tanpa id_user_ppk: harus gagal validasi PPK DAN saldo MAK tetap utuh 850jt.
    $this->actingAs($ppbj)
        ->from(route('paket.create'))
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-GUARD-FAIL',
            'nama_paket' => 'Paket Tanpa PPK',
            'nomor_surat' => $surat->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Tender SPSE',
            'nilai_hps' => 250000000,
        ])
        ->assertRedirect(route('paket.create'))
        ->assertSessionHasErrors('id_user_ppk');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(850000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $surat->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(150000000.0)
        ->and((float) $surat->fresh()->estimasi_total_pagu)->toBe(150000000.0);

    // 2. Registrasi paket sah (HPS 120jt -> kembalikan efisiensi 30jt ke MAK: 850jt -> 880jt), lalu duplikat nomor_surat harus ditolak.
    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-GUARD-OK',
            'nama_paket' => 'Paket Jalur PP 120jt',
            'nomor_surat' => $surat->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Non-Tender Inaproc',
            'nilai_hps' => 120000000,
            'id_user_pp' => $pp->id_user,
            'id_user_ppk' => $ppk->id_user,
        ])
        ->assertRedirect(route('paket.index'));

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(880000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $surat->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(120000000.0);

    $this->actingAs($ppbj)
        ->from(route('paket.create'))
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT-GUARD-DUP',
            'nama_paket' => 'Paket Duplikat Surat',
            'nomor_surat' => $surat->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Non-Tender Inaproc',
            'nilai_hps' => 120000000,
            'id_user_ppk' => $ppk->id_user,
        ])
        ->assertSessionHasErrors('nomor_surat');

    // 3. A3: Terbitkan kontrak dengan nilai <= Rp 50 juta pada paket jalur PP (>50jt) -> wajib ditolak tanpa menyentuh MAK.
    $paketPp = PaketPengadaan::findOrFail('PKT-GUARD-OK');
    $paketPp->update(['status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ]);

    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), [
            'kode_paket' => $paketPp->nomor_paket,
            'nama_vendor' => 'PT Kontrak Rendah',
            'nomor_kontrak_spk' => 'SPK-GUARD-LOW',
            'nilai_kontrak' => 45000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-30',
            'file_spk' => UploadedFile::fake()->create('spk_low.pdf', 100, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors('nilai_kontrak');

    expect(KontrakSPK::where('nomor_spk', 'SPK-GUARD-LOW')->exists())->toBeFalse()
        ->and((float) $mak->fresh()->sisa_pagu_mak)->toBe(880000000.0);

    // 4. Belanja Langsung tidak boleh dieksekusi ulang maupun diedit setelah belanja_langsung_selesai.
    $suratBl = PermohonanPengadaan::create([
        'nomor_surat' => 'GUARD/BL/002',
        'judul_pengadaan' => 'Belanja ATK Guard',
        'estimasi_total_pagu' => 30000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
        'kode_mak' => $mak->kode_mak,
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $suratBl->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 30000000,
        'tanggal_alokasi' => now(),
    ]);
    $mak->refresh()->update(['sisa_pagu_mak' => 850000000]);

    $paketBl = PaketPengadaan::create([
        'nomor_paket' => 'PKT-GUARD-BL',
        'nama_paket' => 'Paket Belanja Langsung Guard',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'nilai_hps' => 30000000,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $suratBl->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppbj)
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paketBl->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/GUARD/01',
            'nominal_harga_akhir' => 25000000,
            'nama_vendor' => 'Toko Guard',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(855000000.0);

    // eksekusi kedua wajib ditolak.
    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paketBl->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/GUARD/02',
            'nominal_harga_akhir' => 20000000,
        ])
        ->assertSessionHasErrors('nomor_paket');

    // edit paket setelah belanja langsung selesai juga wajib ditolak.
    $this->actingAs($ppbj)
        ->from(route('paket.edit', $paketBl->nomor_paket))
        ->put(route('paket.update', $paketBl->nomor_paket), [
            'nama_paket' => 'Coba Edit Setelah BL',
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'Pengadaan Langsung',
            'nilai_hps' => 20000000,
        ])
        ->assertSessionHasErrors('nilai_hps');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(855000000.0);
});

/**
 * Menguji A4 & M11-M13: batas atas `nominal_cair <= nominal_pengajuan`, pengembalian selisih pencairan ke MAK,
 * siklus multi-termin penuh (Termin 1 parsial menjaga paket tetap terbuka di Panel 1 -> Termin 2 menutup selesai),
 * serta akurasi Laporan SP2D dan Rekapitulasi DIPA.
 */
it('enforces sp2d ceiling, refunds disbursement efficiency to mak, completes multi-termin lifecycle accurately, and keeps reports consistent', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $wadir2 = User::where('username', 'wadir2')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-TERMIN-2026',
        'uraian_mak' => 'Belanja Kontrak Multi Termin',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 400000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'TERMIN/2026/001',
        'judul_pengadaan' => 'Pengadaan Sistem Multi Termin',
        'estimasi_total_pagu' => 100000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => '2026-11-10',
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
        'kode_mak' => $mak->kode_mak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 100000000,
        'tanggal_alokasi' => now(),
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-TERMIN-001',
        'nama_paket' => 'Paket Sistem Multi Termin',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => 100000000,
        'nominal_harga_akhir' => 100000000,
        'status_paket' => 'penerimaan_selesai',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => '2026-11-12',
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $kontrak = KontrakSPK::create([
        'nomor_spk' => 'SPK-TERMIN-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_TERMIN_BULANAN,
        'status_spk' => KontrakSPK::STATUS_AKTIF,
        'tanggal_spk' => '2026-11-15',
        'tanggal_mulai' => '2026-11-15',
        'tanggal_selesai' => '2026-12-30',
        'jadwal_pengiriman' => '2026-12-15',
        'nilai_kontrak' => 100000000,
        'file_spk' => 'spk/termin-001.pdf',
    ]);

    PenerimaanBarang::create([
        'nomor_bast' => 'BAST-TERMIN-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $perlengkapan->id_user,
        'tanggal_penerimaan' => '2026-11-20',
        'status_fisik' => PenerimaanBarang::STATUS_TERIMA,
        'kategori_belanja' => 'belanja_modal',
        'file_bast_signed' => 'bast/termin-001.pdf',
    ]);

    // === TERMIN 1: Ajukan 40jt -> Approve -> SPP -> Coba cairkan 45jt (ditolak) -> Cairkan 38jt (selisih 2jt kembali ke MAK) ===
    $this->actingAs($ppbj)
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/TERM/001',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 40000000,
            'tanggal_pengajuan' => '2026-11-25',
            'nomor_kwitansi' => 'KWT/TERM/01',
            'file_kwitansi' => UploadedFile::fake()->create('kwt1.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/TERM/01',
            'file_invoice' => UploadedFile::fake()->create('inv1.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    $memoW1 = MemoBayar::where('nomor_pembayaran', 'SPP/TERM/001')->where('role_approver', 'wadir_2')->firstOrFail();
    $memoP1 = MemoBayar::where('nomor_pembayaran', 'SPP/TERM/001')->where('role_approver', 'ppk')->firstOrFail();

    $this->actingAs($wadir2)->post(route('pembayaran.memo.approve'), [
        'id_memo_bayar' => $memoW1->id,
        'status_memo' => 'disetujui',
        'file_memo' => UploadedFile::fake()->create('mw1.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ppk)->post(route('pembayaran.memo.approve'), [
        'id_memo_bayar' => $memoP1->id,
        'status_memo' => 'disetujui',
        'file_memo' => UploadedFile::fake()->create('mp1.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ppbj)->post(route('pembayaran.terbitkan-spp'), [
        'nomor_pembayaran' => 'SPP/TERM/001',
        'file_spp' => UploadedFile::fake()->create('spp1.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    // M11: Keuangan mencoba mencairkan 45jt > tagihan 40jt -> WAJIB DITOLAK.
    $this->actingAs($keuangan)
        ->from(route('pembayaran.index'))
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => 'SPP/TERM/001',
            'nomor_transaksi' => 'SP2D/OVER/001',
            'tanggal_cair' => '2026-11-26',
            'nominal_cair' => 45000000,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create('sp2d_over.pdf', 50, 'application/pdf'),
        ])
        ->assertSessionHasErrors('nominal_cair');

    expect(TransaksiPencairan::where('nomor_transaksi_bank', 'SP2D/OVER/001')->exists())->toBeFalse();

    // A4: Keuangan mencairkan 38jt (< 40jt) -> selisih 2jt kembali ke MAK, dan siklus BELUM selesai karena baru termin 1 (40jt < 100jt).
    $this->actingAs($keuangan)
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => 'SPP/TERM/001',
            'nomor_transaksi' => 'SP2D/TERM/001',
            'tanggal_cair' => '2026-11-26',
            'nominal_cair' => 38000000,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create('sp2d1.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'))
        ->assertSessionHas('success');

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(402000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(98000000.0)
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_selesai')
        ->and($kontrak->fresh()->status_spk)->toBe(KontrakSPK::STATUS_AKTIF)
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIPROSES_PPBJ);

    // M12: Panel 1 di /pembayaran HARUS masih menampilkan paket ini untuk Termin 2 dengan sisa Rp 60 juta.
    $this->actingAs($ppbj)
        ->get(route('pembayaran.index'))
        ->assertOk()
        ->assertSee('Sisa Termin 2: Rp 60.000.000');

    // === TERMIN 2: Ajukan sisa 60jt -> Approve -> SPP -> Cairkan 60jt => Siklus penuh SELESAI ===
    $this->actingAs($ppbj)
        ->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => 'SPP/TERM/002',
            'nomor_paket' => $paket->nomor_paket,
            'tahap_termin' => 2,
            'nominal_pengajuan' => 60000000,
            'tanggal_pengajuan' => '2026-12-01',
            'nomor_kwitansi' => 'KWT/TERM/02',
            'file_kwitansi' => UploadedFile::fake()->create('kwt2.pdf', 50, 'application/pdf'),
            'nomor_invoice' => 'INV/TERM/02',
            'file_invoice' => UploadedFile::fake()->create('inv2.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    $memoW2 = MemoBayar::where('nomor_pembayaran', 'SPP/TERM/002')->where('role_approver', 'wadir_2')->firstOrFail();
    $memoP2 = MemoBayar::where('nomor_pembayaran', 'SPP/TERM/002')->where('role_approver', 'ppk')->firstOrFail();

    $this->actingAs($wadir2)->post(route('pembayaran.memo.approve'), [
        'id_memo_bayar' => $memoW2->id,
        'status_memo' => 'disetujui',
        'file_memo' => UploadedFile::fake()->create('mw2.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ppk)->post(route('pembayaran.memo.approve'), [
        'id_memo_bayar' => $memoP2->id,
        'status_memo' => 'disetujui',
        'file_memo' => UploadedFile::fake()->create('mp2.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    $this->actingAs($ppbj)->post(route('pembayaran.terbitkan-spp'), [
        'nomor_pembayaran' => 'SPP/TERM/002',
        'file_spp' => UploadedFile::fake()->create('spp2.pdf', 50, 'application/pdf'),
    ])->assertRedirect(route('pembayaran.index'));

    $this->actingAs($keuangan)
        ->post(route('pembayaran.store'), [
            'nomor_pembayaran' => 'SPP/TERM/002',
            'nomor_transaksi' => 'SP2D/TERM/002',
            'tanggal_cair' => '2026-12-02',
            'nominal_cair' => 60000000,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create('sp2d2.pdf', 50, 'application/pdf'),
        ])
        ->assertRedirect(route('pembayaran.index'));

    // Invarian akhir: pagu 500jt - sisa 402jt = 98jt === alokasi_mak (98jt) === total SP2D cair (38jt + 60jt = 98jt)!
    expect($paket->fresh()->status_paket)->toBe('selesai')
        ->and($kontrak->fresh()->status_spk)->toBe(KontrakSPK::STATUS_SELESAI)
        ->and($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_SELESAI)
        ->and((float) $mak->fresh()->sisa_pagu_mak)->toBe(402000000.0)
        ->and((float) AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail()->nominal_alokasi)->toBe(98000000.0);

    // M13: Laporan Pembayaran SP2D mengecualikan berkas ditolak dari total tagihan & sisa tagihan dalam proses.
    Pembayaran::create([
        'nomor_pembayaran' => 'SPP/TERM/REJECTED',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 3,
        'nominal_pengajuan' => 50000000,
        'tanggal_pengajuan' => '2026-12-03',
        'status_pembayaran' => Pembayaran::STATUS_DITOLAK,
    ]);

    $sp2dReport = (new BuildPembayaranSp2dReport(new ResolveActiveReportModules))->build($keuangan, [
        'tahun' => 2026,
        'bulan' => null,
        'unit' => '',
        'status' => '',
        'q' => '',
    ]);

    $cardsByLabel = collect($sp2dReport['cards'])->keyBy('label');
    expect($cardsByLabel['Total Pencairan Dana']['val'])->toBe('Rp 98.000.000')
        ->and($cardsByLabel['Total Nilai Tagihan Masuk']['val'])->toBe('Rp 100.000.000')
        ->and($cardsByLabel['Sisa Tagihan Dalam Proses']['val'])->toBe('Rp 0');

    $dipaReport = (new BuildRekapitulasiDipaReport)->build([
        'tahun' => 2026,
        'bulan' => null,
        'unit' => '',
        'q' => '',
    ]);
    $dipaCards = collect($dipaReport['cards'])->keyBy('label');
    expect($dipaCards['Total Pencairan Dana']['val'])->toBe('Rp 98.000.000')
        ->and($dipaCards['Total Nilai Kontrak']['val'])->toBe('Rp 100.000.000');
});
