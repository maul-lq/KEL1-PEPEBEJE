<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji alur lengkap pemecahan berkas pengadaan dari Perencanaan hingga pencairan SP2D, keamanan berkas bersama saat hapus, serta pemisahan 3 izin RBAC Penerimaan Barang.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\Permission;
use App\Models\PermohonanPengadaan;
use App\Models\Role;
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
 * Memastikan alur split usulan pasca-revisi di Perencanaan tidak memotong pagu ganda, berjalan mandiri per pecahan, dan menandai induk selesai saat semua pecahan lunas.
 */
it('runs split pengadaan pasca-revisi from perencanaan through wadir, ppk, paket, bast, and sp2d without double budget deduction or duplicate queues', function (): void {
    Storage::fake('public');

    $pemohon = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $wadir2 = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-UJI-2026',
        'uraian_mak' => 'Belanja Konsumsi Kegiatan Mahasiswa',
        'sumber_dana' => 'Rupiah Murni',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 100000000,
        'is_locked' => false,
    ]);

    // 1. Pemohon mengajukan usulan awal Rp 23 juta lengkap dengan KAK dan lampiran.
    $this->actingAs($pemohon)->post(route('permohonan.store'), [
        'nomor_surat' => '24/2093/2302-UJI',
        'perihal' => 'Persediaan Konsumsi Mahasiswa',
        'tujuan_pengadaan_ringkas' => 'Konsumsi kegiatan kemahasiswaan jurusan.',
        'anggaran_diajukan' => 23000000,
        'kode_unit' => $pemohon->kode_unit ?? 'TIK',
        'file_kak' => UploadedFile::fake()->create('kak_konsumsi.pdf', 120, 'application/pdf'),
        'dokumen_lampiran' => [
            UploadedFile::fake()->create('surat_pengajuan.pdf', 100, 'application/pdf'),
        ],
    ])->assertRedirect(route('permohonan.index'));

    // 2. Perencanaan menetapkan pos anggaran awal pada berkas induk (sisa pagu menjadi Rp 77 juta).
    $this->actingAs($perencanaan)->post(route('verifikasi.perencanaan.mak'), [
        'nomor_surat' => '24/2093/2302-UJI',
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 23000000,
        'keputusan_anggaran' => 'setuju',
        'id_user_ppk_awal' => $ppk1->id_user,
        'nomor_memo_ketersediaan_mak' => 'MEMO-PRC/2026/001',
    ])->assertRedirect(route('verifikasi.perencanaan'));

    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(77000000.0);

    // 3. Wadir II meminta revisi agar makanan dan minuman dipisahkan; pemohon mengirim revisi.
    $this->actingAs($wadir2)->post(route('verifikasi.wadir-2.keputusan'), [
        'nomor_surat' => '24/2093/2302-UJI',
        'keputusan' => 'revisi',
        'catatan_alasan' => 'Pisahkan makanan dan minuman.',
    ])->assertRedirect();

    $this->actingAs($pemohon)->post(route('permohonan.revisi'), [
        'nomor_surat_lama' => '24/2093/2302-UJI',
        'perihal' => 'Persediaan Konsumsi Mahasiswa',
        'anggaran_diajukan' => 23000000,
        'keterangan_revisi' => 'Siap dipecah menjadi makanan dan minuman.',
    ])->assertRedirect(route('permohonan.index'));

    // 4. Perencanaan mencoba pecah sebagian (< 100% pagu induk) -> wajib ditolak.
    $this->actingAs($perencanaan)
        ->from(route('verifikasi.perencanaan'))
        ->post(route('verifikasi.perencanaan.split'), [
            'nomor_surat_induk' => '24/2093/2302-UJI',
            'alasan_pemecahan' => 'Uji sisa pagu belum terbagi habis',
            'items' => [
                [
                    'nomor_surat_pecahan' => '24/2093/2302-UJI.1',
                    'judul_pengadaan' => 'Konsumsi Makanan',
                    'kode_mak' => $mak->kode_mak,
                    'estimasi_pagu_pecahan' => 15000000,
                ],
                [
                    'nomor_surat_pecahan' => '24/2093/2302-UJI.2',
                    'judul_pengadaan' => 'Konsumsi Minuman',
                    'kode_mak' => $mak->kode_mak,
                    'estimasi_pagu_pecahan' => 5000000,
                ],
            ],
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHasErrors('estimasi_total_pagu');

    // 5. Perencanaan memecah habis 100% pagu induk (Rp 17 juta + Rp 6 juta).
    $this->actingAs($perencanaan)->post(route('verifikasi.perencanaan.split'), [
        'nomor_surat_induk' => '24/2093/2302-UJI',
        'alasan_pemecahan' => 'Dipisah makanan dan minuman sesuai catatan Wadir II',
        'items' => [
            [
                'nomor_surat_pecahan' => '24/2093/2302-UJI.1',
                'judul_pengadaan' => 'Konsumsi Mahasiswa (Makanan)',
                'kode_mak' => $mak->kode_mak,
                'estimasi_pagu_pecahan' => 17000000,
            ],
            [
                'nomor_surat_pecahan' => '24/2093/2302-UJI.2',
                'judul_pengadaan' => 'Konsumsi Mahasiswa (Minuman)',
                'kode_mak' => $mak->kode_mak,
                'estimasi_pagu_pecahan' => 6000000,
            ],
        ],
    ])->assertRedirect(route('verifikasi.perencanaan'));

    $induk = PermohonanPengadaan::findOrFail('24/2093/2302-UJI');
    $anak1 = PermohonanPengadaan::findOrFail('24/2093/2302-UJI.1');
    $anak2 = PermohonanPengadaan::findOrFail('24/2093/2302-UJI.2');

    // Saldo pos anggaran pulih penuh ke Rp 100 juta sebelum sub-berkas dialokasikan; lampiran KAK terwarisi.
    expect($induk->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIPECAH_MAK)
        ->and((float) $induk->estimasi_total_pagu)->toBe(0.0)
        ->and((float) $mak->fresh()->sisa_pagu_mak)->toBe(100000000.0)
        ->and(AlokasiMAK::where('nomor_surat', $induk->nomor_surat)->count())->toBe(0)
        ->and($anak1->status_permohonan)->toBe(PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN)
        ->and($anak2->status_permohonan)->toBe(PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN)
        ->and($anak1->file_kak)->not->toBeNull()
        ->and($anak2->dokumen_lampiran)->not->toBeEmpty();

    // Di halaman Perencanaan, .1 dan .2 muncul di Antrean Pemilihan Pos Anggaran.
    $this->actingAs($perencanaan)
        ->get(route('verifikasi.perencanaan'))
        ->assertOk()
        ->assertSee('24/2093/2302-UJI.1')
        ->assertSee('24/2093/2302-UJI.2');

    // Sebelum Perencanaan menetapkan PPK & memo untuk .1 dan .2, antrean Wadir II belum boleh menampilkan berkas induk maupun pecahannya.
    $this->actingAs($wadir2)
        ->get(route('verifikasi.wadir-2'))
        ->assertOk()
        ->assertSee('Tidak Ada Antrean Usulan')
        ->assertDontSee('24/2093/2302-UJI.1')
        ->assertDontSee('24/2093/2302-UJI.2');

    // 6. Perencanaan menetapkan pos anggaran, PPK berbeda, serta berkas fisik memo pada .1 dan .2.
    $this->actingAs($perencanaan)->post(route('verifikasi.perencanaan.mak'), [
        'nomor_surat' => $anak1->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 17000000,
        'keputusan_anggaran' => 'setuju',
        'id_user_ppk_awal' => $ppk1->id_user,
        'nomor_memo_ketersediaan_mak' => 'MEMO-PRC/2026/101',
        'file_memo_ketersediaan_mak' => UploadedFile::fake()->create('memo_mak_1.pdf', 80, 'application/pdf'),
    ])->assertRedirect(route('verifikasi.perencanaan'));

    $this->actingAs($perencanaan)->post(route('verifikasi.perencanaan.mak'), [
        'nomor_surat' => $anak2->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 6000000,
        'keputusan_anggaran' => 'setuju',
        'id_user_ppk_awal' => $ppk2->id_user,
        'nomor_memo_ketersediaan_mak' => 'MEMO-PRC/2026/102',
        'file_memo_ketersediaan_mak' => UploadedFile::fake()->create('memo_mak_2.pdf', 80, 'application/pdf'),
    ])->assertRedirect(route('verifikasi.perencanaan'));

    // Saldo pos anggaran terpotong tepat Rp 23 juta (bukan Rp 46 juta).
    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(77000000.0)
        ->and($anak1->fresh()->file_memo_ketersediaan_mak)->not->toBeNull();

    // Wadir II hanya melihat 2 berkas pecahan (.1 dan .2), tanpa berkas induk; PPK terisolasi ke berkas masing-masing.
    $this->actingAs($wadir2)
        ->get(route('verifikasi.wadir-2'))
        ->assertOk()
        ->assertSee('24/2093/2302-UJI.1')
        ->assertSee('24/2093/2302-UJI.2')
        ->assertDontSee('>24/2093/2302-UJI<', false);

    $this->actingAs($ppk1)
        ->get(route('verifikasi.ppk'))
        ->assertOk()
        ->assertSee('24/2093/2302-UJI.1')
        ->assertDontSee('24/2093/2302-UJI.2');

    // Daftar aktif permohonan tidak menampilkan induk, tetapi halaman detail silsilah induk tetap dapat dibuka.
    $this->actingAs($pemohon)
        ->get(route('permohonan.index'))
        ->assertOk()
        ->assertSee('24/2093/2302-UJI.1')
        ->assertSee('24/2093/2302-UJI.2');

    $this->actingAs($pemohon)
        ->get(route('permohonan.show', $induk->nomor_surat))
        ->assertOk()
        ->assertSee('24/2093/2302-UJI.1')
        ->assertSee('24/2093/2302-UJI.2');

    // 7. Wadir II & PPK masing-masing menyetujui .1 dan .2 secara mandiri.
    foreach ([
        [$anak1, $ppk1, 'PKT/UJI/2302-1', 'KW/2026/01', 'BAST/2026/01', 'SPP/2026/01', 'SP2D/2026/01', 17000000],
        [$anak2, $ppk2, 'PKT/UJI/2302-2', 'KW/2026/02', 'BAST/2026/02', 'SPP/2026/02', 'SP2D/2026/02', 6000000],
    ] as $idx => [$berkas, $ppkAssigned, $noPaket, $noKwitansi, $noBast, $noBayar, $noSp2d, $nominal]) {
        $this->actingAs($wadir2)->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $berkas->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-WDR/2026/0'.($idx + 1),
            'file_memo' => UploadedFile::fake()->create("memo_wadir_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect();

        $this->actingAs($ppkAssigned)->post(route('verifikasi.ppk.keputusan'), [
            'nomor_surat' => $berkas->nomor_surat,
            'keputusan' => 'disetujui',
            'nomor_memo' => 'MEMO-PPK/2026/0'.($idx + 1),
            'file_memo' => UploadedFile::fake()->create("memo_ppk_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect();

        expect($berkas->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DISETUJUI);

        // 8. Registrasi paket Belanja Langsung <= Rp 50 juta & persetujuan dokumen oleh PPK.
        $this->actingAs($ppbj)->post(route('paket.store'), [
            'kode_paket' => $noPaket,
            'nama_paket' => 'Paket '.$berkas->judul_pengadaan,
            'nomor_surat' => $berkas->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Pengadaan Langsung',
            'nilai_hps' => $nominal,
            'id_user_ppk' => $ppkAssigned->id_user,
        ])->assertRedirect(route('paket.index'));

        $this->actingAs($ppkAssigned)->post(route('ppk.persetujuan-dokumen.keputusan'), [
            'nomor_paket' => $noPaket,
            'keputusan' => 'disetujui',
        ])->assertRedirect(route('ppk.persetujuan-dokumen.index'));

        // 9. Eksekusi Kwitansi Belanja Langsung oleh Unit Pengadaan.
        $this->actingAs($ppbj)->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $noPaket,
            'nomor_kwitansi_belanja' => $noKwitansi,
            'nominal_harga_akhir' => $nominal,
            'nama_vendor' => 'CV Penyedia Kampus',
            'file_kwitansi_belanja' => UploadedFile::fake()->create("kwitansi_{$idx}.pdf", 60, 'application/pdf'),
        ])->assertRedirect(route('paket.index'));

        // 10. Pemeriksaan fisik & penerbitan BAST oleh Unit Perlengkapan.
        $this->actingAs($perlengkapan)->post(route('penerimaan.store'), [
            'nomor_paket' => $noPaket,
            'nomor_bast' => $noBast,
            'tanggal_terima' => '2026-11-29',
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_barang',
            'file_bast_signed' => UploadedFile::fake()->create("bast_{$idx}.pdf", 60, 'application/pdf'),
        ])->assertRedirect(route('penerimaan.index'));

        // 11. Pengajuan tagihan pembayaran -> Memo paralel Wadir II & PPK -> SPP -> SP2D Keuangan.
        $this->actingAs($ppbj)->post(route('pembayaran.pengajuan'), [
            'nomor_pembayaran' => $noBayar,
            'nomor_paket' => $noPaket,
            'tahap_termin' => 1,
            'nominal_pengajuan' => $nominal,
            'tanggal_pengajuan' => '2026-11-29',
            'nomor_kwitansi' => $noKwitansi,
            'nomor_invoice' => 'INV/2026/0'.($idx + 1),
            'file_invoice' => UploadedFile::fake()->create("invoice_{$idx}.pdf", 60, 'application/pdf'),
        ])->assertRedirect(route('pembayaran.index'));

        $memoWadir = MemoBayar::where('nomor_pembayaran', $noBayar)->where('role_approver', 'wadir_2')->firstOrFail();
        $memoPpk = MemoBayar::where('nomor_pembayaran', $noBayar)->where('role_approver', 'ppk')->firstOrFail();

        $this->actingAs($wadir2)->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memoWadir->id,
            'status_memo' => 'disetujui',
            'nomor_memo' => 'MB-WDR/0'.($idx + 1),
            'file_memo' => UploadedFile::fake()->create("mb_wadir_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect(route('pembayaran.index'));

        $this->actingAs($ppkAssigned)->post(route('pembayaran.memo.approve'), [
            'id_memo_bayar' => $memoPpk->id,
            'status_memo' => 'disetujui',
            'nomor_memo' => 'MB-PPK/0'.($idx + 1),
            'file_memo' => UploadedFile::fake()->create("mb_ppk_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect(route('pembayaran.index'));

        // Pastikan dashboard PPBJ kini mendeteksi tagihan yang siap diterbitkan SPP.
        $this->actingAs($ppbj)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee($noBayar);

        $this->actingAs($ppbj)->post(route('pembayaran.terbitkan-spp'), [
            'nomor_pembayaran' => $noBayar,
            'file_spp' => UploadedFile::fake()->create("spp_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect(route('pembayaran.index'));

        $this->actingAs($keuangan)->post(route('pembayaran.store'), [
            'nomor_pembayaran' => $noBayar,
            'nomor_transaksi' => $noSp2d,
            'tanggal_cair' => '2026-11-29',
            'nominal_cair' => $nominal,
            'bank_tujuan' => 'BNI',
            'file_bukti_transfer' => UploadedFile::fake()->create("sp2d_{$idx}.pdf", 50, 'application/pdf'),
        ])->assertRedirect(route('pembayaran.index'));

        if ($idx === 0) {
            // Saat baru .1 yang lunas, berkas induk masih berstatus dipecah_mak.
            expect($induk->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIPECAH_MAK);
        }
    }

    // Begitu seluruh berkas pecahan (.1 dan .2) lunas SP2D, berkas induk otomatis berstatus dipecah_selesai (Tahap 8).
    expect($anak1->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_SELESAI)
        ->and($anak2->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_SELESAI)
        ->and($induk->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIPECAH_SELESAI)
        ->and($induk->fresh()->hitungTahapSiklus())->toBe(8)
        ->and(Pembayaran::whereIn('nomor_pembayaran', ['SPP/2026/01', 'SPP/2026/02'])->where('status_pembayaran', 'lunas')->count())->toBe(2);
});

/**
 * Memastikan split jenis di Unit Pengadaan tidak menghidupkan kembali berkas induk serta penghapusan satu pecahan tidak menghapus berkas fisik milik saudaranya.
 */
it('keeps split jenis parent archived across syncs and preserves shared attachment files when deleting one split child', function (): void {
    Storage::fake('public');

    $admin = User::where('username', 'admin')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $sharedKakPath = UploadedFile::fake()->create('kak_bersama.pdf', 90, 'application/pdf')->store('kak', 'public');
    $sharedSuratPath = UploadedFile::fake()->create('surat_bersama.pdf', 90, 'application/pdf')->store('lampiran_permohonan', 'public');

    $mak = AnggaranMAK::create([
        'kode_mak' => 'MAK-JENIS-2026',
        'uraian_mak' => 'Belanja Sarana Laboratorium',
        'sumber_dana' => 'BOPTN',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 300000000,
        'sisa_pagu_mak' => 200000000,
        'is_locked' => false,
    ]);

    $induk = PermohonanPengadaan::create([
        'nomor_surat' => '088/PL3.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Perangkat & Jasa Instalasi Lab',
        'tujuan_pengadaan_ringkas' => 'Peningkatan fasilitas laboratorium.',
        'estimasi_total_pagu' => 100000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'kode_unit' => 'TIK',
        'id_user' => $ppbj->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
        'kode_mak' => $mak->kode_mak,
        'file_permohonan' => $sharedSuratPath,
        'file_kak' => $sharedKakPath,
        'dokumen_lampiran' => [
            ['name' => 'surat_bersama.pdf', 'path' => $sharedSuratPath, 'type' => 'PDF', 'size' => '90 KB'],
        ],
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $induk->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 100000000,
        'tanggal_alokasi' => now(),
    ]);

    // Pecah sebagian (< Rp 100 juta) pada split jenis wajib ditolak.
    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.split-jenis'), [
            'nomor_surat_induk' => $induk->nomor_surat,
            'alasan_pemecahan' => 'Uji sisa pagu belum habis',
            'items' => [
                [
                    'nomor_surat_pecahan' => '088/PL3.TIK/2026.PBJ.1',
                    'judul_pengadaan' => 'Perangkat Lab',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 60000000,
                ],
                [
                    'nomor_surat_pecahan' => '088/PL3.TIK/2026.PBJ.2',
                    'judul_pengadaan' => 'Jasa Instalasi Lab',
                    'jenis_pengadaan_split' => 'jasa_lainnya',
                    'estimasi_pagu_pecahan' => 20000000,
                ],
            ],
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors('estimasi_total_pagu');

    // Pecah penuh 100% (Rp 60 juta + Rp 40 juta).
    $this->actingAs($ppbj)->post(route('paket.split-jenis'), [
        'nomor_surat_induk' => $induk->nomor_surat,
        'alasan_pemecahan' => 'Pemisahan barang dan jasa instalasi',
        'items' => [
            [
                'nomor_surat_pecahan' => '088/PL3.TIK/2026.PBJ.1',
                'judul_pengadaan' => 'Perangkat Lab',
                'jenis_pengadaan_split' => 'barang',
                'estimasi_pagu_pecahan' => 60000000,
            ],
            [
                'nomor_surat_pecahan' => '088/PL3.TIK/2026.PBJ.2',
                'judul_pengadaan' => 'Jasa Instalasi Lab',
                'jenis_pengadaan_split' => 'jasa_lainnya',
                'estimasi_pagu_pecahan' => 40000000,
            ],
        ],
    ])->assertRedirect(route('paket.index'));

    // Membuka halaman paket (memicu syncAllPermohonanDisetujuiParalel) tidak boleh menghidupkan kembali berkas induk.
    $this->actingAs($ppbj)->get(route('paket.index'))->assertOk();
    expect($induk->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIPECAH_PPBJ);

    // Form registrasi paket memuat jenisPengadaanSplit dan idUserPpkAwal untuk sub-berkas.
    $this->actingAs($ppbj)
        ->get(route('paket.create', ['selected' => '088/PL3.TIK/2026.PBJ.2']))
        ->assertOk()
        ->assertSee('Jasa Lainnya');

    // Menghapus salah satu berkas pecahan (.PBJ.1) mengembalikan pagu miliknya saja dan tidak menghapus file PDF bersama.
    $this->actingAs($admin)
        ->delete(route('permohonan.destroy', '088/PL3.TIK/2026.PBJ.1'))
        ->assertRedirect(route('permohonan.index'));

    Storage::disk('public')->assertExists($sharedKakPath);
    Storage::disk('public')->assertExists($sharedSuratPath);
    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(260000000.0);
});

/**
 * Memastikan pemisahan 3 izin RBAC pada modul Penerimaan Barang (view, bast_create, bast_sign) beserta respons 403 HTML dan JSON.
 */
it('enforces distinct rbac triggers across penerimaan.view, penerimaan.bast_create, and penerimaan.bast_sign', function (): void {
    Storage::fake('public');

    $permView = Permission::where('nama_permission', 'penerimaan.view')->firstOrFail();
    $permCreate = Permission::where('nama_permission', 'penerimaan.bast_create')->firstOrFail();
    $permSign = Permission::where('nama_permission', 'penerimaan.bast_sign')->firstOrFail();

    $roleViewOnly = Role::create(['nama_role' => 'pemantau_bmn', 'label' => 'Pemantau Penerimaan', 'is_system' => false]);
    $roleViewOnly->permissions()->sync([$permView->id]);

    $roleInspector = Role::create(['nama_role' => 'pemeriksa_fisik', 'label' => 'Pemeriksa Fisik Barang', 'is_system' => false]);
    $roleInspector->permissions()->sync([$permView->id, $permCreate->id]);

    $roleSigner = Role::create(['nama_role' => 'pengesah_bast', 'label' => 'Pejabat Pengesah BAST', 'is_system' => false]);
    $roleSigner->permissions()->sync([$permView->id, $permSign->id]);

    $viewer = User::factory()->create(['id_role' => $roleViewOnly->id, 'status_aktif' => true, 'status_registrasi' => 'disetujui']);
    $inspector = User::factory()->create(['id_role' => $roleInspector->id, 'status_aktif' => true, 'status_registrasi' => 'disetujui']);
    $signer = User::factory()->create(['id_role' => $roleSigner->id, 'status_aktif' => true, 'status_registrasi' => 'disetujui']);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '099/PL3.TIK/2026',
        'judul_pengadaan' => 'Belanja Alat Ukur Jaringan',
        'estimasi_total_pagu' => 15000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'kode_unit' => 'TIK',
        'id_user' => $viewer->id_user,
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT/BMN/099',
        'nama_paket' => 'Paket Alat Ukur Jaringan',
        'nomor_surat' => $permohonan->nomor_surat,
        'jenis_pengadaan' => 'barang',
        'mekanisme_pengadaan' => PaketPengadaan::METODE_BELANJA_LANGSUNG,
        'platform_pengadaan' => 'Belanja Langsung',
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'nilai_hps' => 15000000,
        'alokasi_pagu_paket' => 15000000,
        'nomor_kwitansi_belanja' => 'KW-BMN-099',
        'status_paket' => PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
    ]);

    // 1. Peran penerimaan.view murni: tidak melihat form pemeriksaan dan ditolak 403 (HTML & JSON) saat mencoba menyimpan.
    $this->actingAs($viewer)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('Pemantau Penerimaan')
        ->assertDontSee('Formulir Pemeriksaan');

    $this->actingAs($viewer)
        ->post(route('penerimaan.store'), [
            'nomor_paket' => $paket->nomor_paket,
            'tanggal_terima' => '2026-11-29',
        ])
        ->assertForbidden();

    $this->actingAs($viewer)
        ->postJson(route('penerimaan.store'), [
            'nomor_paket' => $paket->nomor_paket,
            'tanggal_terima' => '2026-11-29',
        ])
        ->assertForbidden();

    // 2. Peran penerimaan.bast_create (tanpa bast_sign): mencatat hasil pemeriksaan fisik berstatus menunggu_bast tanpa tanda tangan digital.
    $this->actingAs($inspector)
        ->post(route('penerimaan.store'), [
            'nomor_paket' => $paket->nomor_paket,
            'nomor_bast' => 'BAST/BMN/2026/099',
            'tanggal_terima' => '2026-11-29',
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_modal',
            'catatan_pemeriksaan' => 'Unit lengkap dan menyala normal.',
        ])
        ->assertRedirect(route('penerimaan.index'));

    $penerimaan = PenerimaanBarang::where('nomor_bast', 'BAST/BMN/2026/099')->firstOrFail();
    expect($penerimaan->status_fisik)->toBe(PenerimaanBarang::STATUS_MENUNGGU_BAST)
        ->and($penerimaan->ttd_digital_bast)->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('pemeriksaan_fisik');

    // Pemeriksa fisik tanpa izin bast_sign ditolak 403 (HTML & JSON) bila mencoba mengesahkan BAST.
    $this->actingAs($inspector)
        ->post(route('penerimaan.sign', $penerimaan->id_penerimaan))
        ->assertForbidden();

    $this->actingAs($inspector)
        ->postJson(route('penerimaan.sign', $penerimaan->id_penerimaan))
        ->assertForbidden()
        ->assertDontSee('ModelNotFoundException');

    // Akses tanpa login ke endpoint pengesahan BAST menerima 401 pada permintaan JSON.
    auth()->logout();
    $this->postJson(route('penerimaan.sign', $penerimaan->id_penerimaan))
        ->assertUnauthorized();

    // Metode GET langsung dan ID tidak ditemukan pada endpoint pengesahan BAST mengembalikan 405 / 404 tanpa bocoran kelas internal.
    $this->actingAs($signer)
        ->get('/penerimaan-barang/'.$penerimaan->id_penerimaan.'/sign')
        ->assertMethodNotAllowed();

    $this->actingAs($signer)
        ->post(route('penerimaan.sign', 999999))
        ->assertNotFound()
        ->assertDontSee('ModelNotFoundException');

    $this->actingAs($signer)
        ->postJson(route('penerimaan.sign', 999999))
        ->assertNotFound()
        ->assertDontSee('ModelNotFoundException');

    // 3. Peran penerimaan.bast_sign (tanpa bast_create): ditolak pada form inspeksi, tetapi berhak mengesahkan BAST.
    $this->actingAs($signer)
        ->postJson(route('penerimaan.store'), [
            'nomor_paket' => $paket->nomor_paket,
            'tanggal_terima' => '2026-11-29',
        ])
        ->assertForbidden();

    $this->actingAs($signer)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('Antrean Pengesahan Berita Acara Serah Terima')
        ->assertSee('BAST/BMN/2026/099');

    $this->actingAs($signer)
        ->post(route('penerimaan.sign', $penerimaan->id_penerimaan), [
            'file_bast_signed' => UploadedFile::fake()->create('bast_split_signed.pdf', 60, 'application/pdf'),
            'catatan_pemeriksaan' => 'Disahkan untuk pencatatan aset tetap.',
        ])
        ->assertRedirect(route('penerimaan.index'));

    expect($penerimaan->fresh()->status_fisik)->toBe(PenerimaanBarang::STATUS_TERIMA)
        ->and($penerimaan->fresh()->ttd_digital_bast)->not->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_selesai');
});
