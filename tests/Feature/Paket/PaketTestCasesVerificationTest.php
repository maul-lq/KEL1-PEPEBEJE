<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji secara menyeluruh skenario modul Paket Pengadaan PKT-01-TP hingga PKT-14-TW (routing, validasi, belanja langsung, mutasi PPK, split jenis multi-baris, detail, 403, dan perbaikan dokumen).
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PaketPengadaan;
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
 * Helper pembuat permohonan disetujui beserta pos anggaran MAK untuk pengujian registrasi dan split paket.
 */
function buatPermohonanSiapPaket(string $nomorSurat, float $pagu, ?User $ppkAwal = null): PermohonanPengadaan
{
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $kodeMak = 'MAK-'.preg_replace('/[^A-Z0-9]/i', '', $nomorSurat);

    AnggaranMAK::firstOrCreate(
        ['kode_mak' => $kodeMak],
        [
            'uraian_mak' => 'Belanja Operasional '.$nomorSurat,
            'sumber_dana' => 'RM',
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => max(1000000000, $pagu * 2),
            'sisa_pagu_mak' => max(500000000, $pagu),
            'is_locked' => false,
        ]
    );

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => $nomorSurat,
        'perihal' => 'Usulan '.$nomorSurat,
        'judul_pengadaan' => 'Usulan '.$nomorSurat,
        'anggaran_diajukan' => $pagu,
        'estimasi_total_pagu' => $pagu,
        'status' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppkAwal?->id_user,
        'kode_mak' => $kodeMak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $nomorSurat,
        'kode_mak' => $kodeMak,
        'nominal_alokasi' => $pagu,
        'tanggal_alokasi' => now(),
    ]);

    return $permohonan;
}

/**
 * Memverifikasi PKT-01-TP, PKT-06-TP, dan PKT-07-TV:
 * registrasi jalur Belanja Langsung <=50jt -> persetujuan PPK -> validasi format kwitansi terlarang (.zip) -> eksekusi kwitansi PDF sah.
 */
it('verifies PKT-01-TP, PKT-06-TP, and PKT-07-TV belanja langsung workflow and modal file validation', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $permohonan = buatPermohonanSiapPaket('005/PL4.TIK/2026', 35000000, $ppk);

    // PKT-01-TP: registrasi paket HPS Rp35 juta otomatis masuk jalur langsung_sd_50jt & menunggu persetujuan dokumen PPK.
    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/005',
            'nama_paket' => 'Belanja ATK Operasional TIK',
            'nomor_surat' => $permohonan->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Pengadaan Langsung',
            'nilai_hps' => 35000000,
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paket = PaketPengadaan::findOrFail('PKT/2026/005');
    expect($paket->jalur_routing)->toBe(PaketPengadaan::ROUTING_LANGSUNG)
        ->and($paket->status_paket)->toBe(PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK);

    // PPK menyetujui dokumen paket di /reviu-pengadaan/ppk sebelum PPBJ mengeksekusi kwitansi.
    $this->actingAs($ppk)
        ->post(route('ppk.persetujuan-dokumen.keputusan'), [
            'nomor_paket' => $paket->nomor_paket,
            'keputusan' => 'disetujui',
            'catatan_alasan' => 'Spesifikasi belanja langsung disetujui.',
        ])
        ->assertRedirect(route('ppk.persetujuan-dokumen.index'));

    expect($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ);

    // PKT-07-TV: unggah file .zip ditolak dan membuka kembali modal-belanja-langsung beserta banner error di /paket-pengadaan.
    $zipFile = UploadedFile::fake()->create('bukti_kwitansi.zip', 100, 'application/zip');
    $invalidResp = $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'from_modal_belanja_langsung' => '1',
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/B2/2026/089',
            'nominal_harga_akhir' => 34500000,
            'file_kwitansi_belanja' => $zipFile,
        ]);

    $invalidResp->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'file_kwitansi_belanja' => 'File kwitansi belanja harus berupa dokumen PDF atau gambar.',
        ]);

    // menolak arsip .zip yang diganti ekstensi menjadi .pdf berdasarkan deteksi MIME asli berkas.
    $disguisedZip = UploadedFile::fake()->createWithContent('bukti_palsu.pdf', "PK\x03\x04\x14\x00\x00\x00\x08\x00dummyzipcontent");
    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'from_modal_belanja_langsung' => '1',
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/B2/2026/089',
            'nominal_harga_akhir' => 34500000,
            'file_kwitansi_belanja' => $disguisedZip,
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'file_kwitansi_belanja' => 'File kwitansi belanja harus berupa dokumen PDF atau gambar.',
        ]);

    $this->actingAs($ppbj)
        ->followingRedirects()
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'from_modal_belanja_langsung' => '1',
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/B2/2026/089',
            'nominal_harga_akhir' => 34500000,
            'file_kwitansi_belanja' => UploadedFile::fake()->create('bukti_kwitansi.txt', 50, 'text/plain'),
        ])
        ->assertOk()
        ->assertSee('File kwitansi belanja harus berupa dokumen PDF atau gambar.')
        ->assertSee('id="modal-belanja-langsung"', false)
        ->assertSee('data-show="1"', false)
        ->assertSee('role="alert"', false);

    // PKT-06-TP: unggah kwitansi PDF sah mengubah status ke belanja_langsung_selesai dan mencatat pelaksana.
    $pdfKwitansi = UploadedFile::fake()->create('kwitansi_pembelian.pdf', 150, 'application/pdf');
    $this->actingAs($ppbj)
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paket->nomor_paket,
            'nama_vendor' => 'CV Mitra Mandiri',
            'nominal_harga_akhir' => 34500000,
            'nomor_kwitansi_belanja' => 'KWT/B2/2026/089',
            'file_kwitansi_belanja' => $pdfKwitansi,
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paket->refresh();
    expect($paket->status_paket)->toBe(PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
        ->and($paket->dieksekusi_belanja_oleh)->toBe($ppbj->id_user)
        ->and($paket->tanggal_eksekusi_belanja)->not->toBeNull()
        ->and($paket->vendor?->nama_vendor)->toBe('CV Mitra Mandiri');
    Storage::disk('public')->assertExists($paket->file_kwitansi_belanja);
});

/**
 * Memverifikasi PKT-02-TP, PKT-03-TP, PKT-04-TF, dan PKT-05-TB:
 * auto-routing jalur PP (reviu_dokumen) & PPK (>200jt tanpa memo PPBJ), duplikasi nomor paket, serta batas minimum HPS >= 1.
 */
it('verifies PKT-02-TP, PKT-03-TP, PKT-04-TF, and PKT-05-TB package registration routing and validations', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $suratPp = buatPermohonanSiapPaket('006/PL4.TIK/2026', 120000000, $ppk);
    $suratPpk = buatPermohonanSiapPaket('007/PL4.TIK/2026', 450000000, $ppk);

    // PKT-02-TP: HPS Rp120 juta menetapkan jalur pp_50jt_sd_200jt & status_paket = reviu_dokumen serta masuk dashboard PP.
    $dokAwal = UploadedFile::fake()->create('dokumen_awal.pdf', 120, 'application/pdf');
    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/001',
            'nama_paket' => 'Pengadaan Perangkat Jaringan Gedung',
            'nomor_surat' => $suratPp->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Surat Pesanan',
            'nilai_hps' => 120000000,
            'id_user_pp' => $pp->id_user,
            'id_user_ppk' => $ppk->id_user,
            'file_dokumen_pengadaan' => $dokAwal,
        ])
        ->assertRedirect(route('paket.index'));

    $paketPp = PaketPengadaan::findOrFail('PKT/2026/001');
    expect($paketPp->jalur_routing)->toBe(PaketPengadaan::ROUTING_PP)
        ->and($paketPp->status_paket)->toBe(PaketPengadaan::STATUS_REVIU_DOKUMEN)
        ->and($paketPp->file_dokumen_pengadaan)->not->toBeNull();

    $this->actingAs($pp)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Pengadaan Perangkat Jaringan Gedung');

    // PKT-03-TP: HPS Rp450 juta menetapkan jalur ppk_diatas_200jt, nomor_memo_ppbj = null, dan masuk antrean PPK.
    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/003',
            'nama_paket' => 'Tender Server Komputasi Lab AI',
            'nomor_surat' => $suratPpk->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Tender',
            'nilai_hps' => 450000000,
            'id_user_ppk' => $ppk->id_user,
            'nomor_memo_ppbj' => 'HARUS-DIKOSONGKAN',
        ])
        ->assertRedirect(route('paket.index'));

    $paketPpk = PaketPengadaan::findOrFail('PKT/2026/003');
    expect($paketPpk->jalur_routing)->toBe(PaketPengadaan::ROUTING_PPK)
        ->and($paketPpk->status_paket)->toBe(PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
        ->and($paketPpk->nomor_memo_ppbj)->toBeNull();

    $this->actingAs($ppk)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertOk()
        ->assertSee('Tender Server Komputasi Lab AI');

    // PKT-04-TF: duplikasi nomor paket ditolak dengan pesan 'The nomor paket has already been taken.'
    $suratLain = buatPermohonanSiapPaket('008/PL4.TIK/2026', 80000000, $ppk);
    $this->actingAs($ppbj)
        ->from(route('paket.create'))
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/001',
            'nama_paket' => 'Paket Duplikat',
            'nomor_surat' => $suratLain->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'SPK',
            'nilai_hps' => 80000000,
        ])
        ->assertRedirect(route('paket.create'))
        ->assertSessionHasErrors([
            'kode_paket' => 'The nomor paket has already been taken.',
        ]);

    // PKT-05-TB: nilai HPS 0 atau negatif ditolak dengan pesan 'The nilai hps field must be at least 1.'
    foreach ([0, -100000] as $invalidHps) {
        $this->actingAs($ppbj)
            ->from(route('paket.create'))
            ->post(route('paket.store'), [
                'kode_paket' => 'PKT/2026/INVALID-HPS',
                'nama_paket' => 'Paket HPS Tidak Valid',
                'nomor_surat' => $suratLain->nomor_surat,
                'jenis_pengadaan' => 'Barang',
                'metode_pengadaan' => 'Pengadaan Langsung',
                'nilai_hps' => $invalidHps,
            ])
            ->assertRedirect(route('paket.create'))
            ->assertSessionHasErrors([
                'nilai_hps' => 'The nilai hps field must be at least 1.',
            ]);
    }
});

/**
 * Memverifikasi PKT-08-TP, PKT-09-TF, PKT-12-TP, dan PKT-13-TA:
 * mutasi PPK sah, penolakan mutasi ke non-PPK, tampilan detail siklus paket, serta blokir HTTP 403 non-PPBJ.
 */
it('verifies PKT-08-TP, PKT-09-TF, PKT-12-TP, and PKT-13-TA ppk reassignment, packet detail, and 403 guard', function (): void {
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $staffBidang2 = User::where('username', 'staff_b2')->firstOrFail();
    $pengusul = User::where('username', 'user_pengaju')->firstOrFail();

    $surat = buatPermohonanSiapPaket('012/PL4.TIK/2026', 250000000, $ppk1);
    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT/2026/012',
        'nama_paket' => 'Pengadaan Server Lab Komputer',
        'jenis_pengadaan' => 'barang',
        'metode_pengadaan' => 'Tender',
        'nilai_hps' => 250000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
        'nomor_surat' => $surat->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk1->id_user,
    ]);

    // PKT-09-TF: mutasi ke user non-PPK ditolak & modal-reassign-ppk terbuka kembali dengan pesan validasi.
    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.reassign-ppk'), [
            'from_modal_reassign_ppk' => '1',
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $keuangan->id_user,
            'alasan_pengalihan' => 'Uji target bukan PPK',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'id_user_ppk_baru' => 'Pejabat yang ditugaskan harus memiliki peran Pejabat Pembuat Komitmen (PPK).',
        ]);

    $this->actingAs($ppbj)
        ->followingRedirects()
        ->from(route('paket.index'))
        ->post(route('paket.reassign-ppk'), [
            'from_modal_reassign_ppk' => '1',
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $keuangan->id_user,
            'alasan_pengalihan' => 'Uji target bukan PPK',
        ])
        ->assertOk()
        ->assertSee('Pejabat yang ditugaskan harus memiliki peran Pejabat Pembuat Komitmen (PPK).')
        ->assertSee('id="modal-reassign-ppk"', false)
        ->assertSee('data-show="1"', false);

    // PKT-08-TP: mutasi PPK ke ppk_2 memperbarui id_user_ppk dan mencatat AuditLog REASSIGN_PPK.
    $this->actingAs($ppbj)
        ->post(route('paket.reassign-ppk'), [
            'kode_paket' => $paket->nomor_paket,
            'id_user_ppk_baru' => $ppk2->id_user,
            'alasan_pengalihan' => 'Penyesuaian beban kerja dan bidang keahlian laboratorium komputer.',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    expect($paket->fresh()->id_user_ppk)->toBe($ppk2->id_user)
        ->and(AuditLog::where('jenis_aksi', 'REASSIGN_PPK')->where('id_entitas', $paket->nomor_paket)->exists())->toBeTrue();

    // PKT-12-TP: halaman detail /paket-pengadaan/{id} menampilkan identitas, permohonan, PPK baru, dan riwayat mutasi.
    $this->actingAs($ppbj)
        ->get(route('paket.show', $paket->nomor_paket))
        ->assertOk()
        ->assertSee($paket->nama_paket)
        ->assertSee($surat->nomor_surat)
        ->assertSee($ppk2->nama)
        ->assertSee('Riwayat Pengalihan Tugas PPK');

    // PKT-13-TA: non-PPBJ (user_pengaju & staff_b2) membuka /paket-pengadaan/create dicegat HTTP 403 Akses Ditolak.
    foreach ([$pengusul, $staffBidang2] as $nonPpbj) {
        $this->actingAs($nonPpbj)
            ->get(route('paket.create'))
            ->assertForbidden()
            ->assertSee('Akses Ditolak')
            ->assertSee('Membuat Paket Pengadaan &amp; Menentukan Harga Perkiraan', false);
    }
});

/**
 * Memverifikasi PKT-10-TP, PKT-11-TF, dan PKT-14-TW:
 * pemecahan multi-baris jenis pengadaan, penolakan alokasi melebihi pagu induk, serta perbaikan dokumen N18 (+1 putaran reviu).
 */
it('verifies PKT-10-TP, PKT-11-TF, and PKT-14-TW multi-row split jenis and document revision round increment', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    // PKT-11-TF: pagu induk Rp100 juta dipecah Rp80 juta + Rp40 juta (Rp120 juta) wajib ditolak.
    $induk100 = buatPermohonanSiapPaket('014/PL4.TIK/2026', 100000000, $ppk);
    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.split-jenis'), [
            'from_modal_split_jenis' => '1',
            'nomor_surat_induk' => $induk100->nomor_surat,
            'alasan_pemecahan' => 'Uji kelebihan alokasi split jenis',
            'items' => [
                [
                    'nomor_surat_pecahan' => '014/PL4.TIK/2026.PBJ.1',
                    'judul_pengadaan' => 'Sub 1 Barang',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 80000000,
                ],
                [
                    'nomor_surat_pecahan' => '014/PL4.TIK/2026.PBJ.2',
                    'judul_pengadaan' => 'Sub 2 Jasa',
                    'jenis_pengadaan_split' => 'jasa_lainnya',
                    'estimasi_pagu_pecahan' => 40000000,
                ],
            ],
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHasErrors([
            'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
        ]);

    // PKT-11-TF (kasus Sub-1 langsung diisi Rp200 juta > pagu induk sementara Sub-2 kosong): wajib tetap memunculkan pesan kelebihan pagu induk.
    $this->actingAs($ppbj)
        ->followingRedirects()
        ->from(route('paket.index'))
        ->post(route('paket.split-jenis'), [
            'from_modal_split_jenis' => '1',
            'nomor_surat_induk' => $induk100->nomor_surat,
            'alasan_pemecahan' => '',
            'items' => [
                [
                    'nomor_surat_pecahan' => '014/PL4.TIK/2026.PBJ.1',
                    'judul_pengadaan' => 'Sub 1 Barang',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 200000000,
                ],
                [
                    'nomor_surat_pecahan' => '',
                    'judul_pengadaan' => '',
                    'jenis_pengadaan_split' => 'jasa_lainnya',
                    'estimasi_pagu_pecahan' => '',
                ],
            ],
        ])
        ->assertOk()
        ->assertSee('Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.')
        ->assertSee('id="modal-split-jenis"', false)
        ->assertSee('data-show="1"', false);

    expect((float) $induk100->fresh()->estimasi_total_pagu)->toBe(100000000.0)
        ->and(PermohonanPengadaan::where('nomor_surat_induk_split', $induk100->nomor_surat)->count())->toBe(0);

    // PKT-10-TP: pagu induk Rp200 juta dipecah menjadi 2 sub-berkas (Rp150 juta Barang & Rp50 juta Jasa Lainnya).
    $induk200 = buatPermohonanSiapPaket('015/PL4.TIK/2026', 200000000, $ppk);
    $this->actingAs($ppbj)
        ->get(route('paket.split-jenis.create'))
        ->assertOk()
        ->assertSee($induk200->nomor_surat);

    $this->actingAs($ppbj)
        ->post(route('paket.split-jenis'), [
            'nomor_surat_induk' => $induk200->nomor_surat,
            'alasan_pemecahan' => 'Pemisahan pengadaan perangkat keras dan jasa instalasi jaringan.',
            'items' => [
                [
                    'nomor_surat_pecahan' => '015/PL4.TIK/2026.PBJ.1',
                    'judul_pengadaan' => 'Pengadaan Hardware',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 150000000,
                ],
                [
                    'nomor_surat_pecahan' => '015/PL4.TIK/2026.PBJ.2',
                    'judul_pengadaan' => 'Jasa Instalasi Jaringan',
                    'jenis_pengadaan_split' => 'jasa_lainnya',
                    'estimasi_pagu_pecahan' => 50000000,
                ],
            ],
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    expect($induk200->fresh()->status_permohonan)->toBe('dipecah_ppbj')
        ->and((float) $induk200->fresh()->estimasi_total_pagu)->toBe(0.0)
        ->and(PermohonanPengadaan::where('nomor_surat_induk_split', $induk200->nomor_surat)->count())->toBe(2);

    // PKT-14-TW: paket ditolak PP (perlu_perbaikan, putaran 1) -> PPBJ perbaiki HPS & unggah spek_revisi.pdf -> kembali reviu_dokumen & Putaran #2.
    $sub1 = PermohonanPengadaan::findOrFail('015/PL4.TIK/2026.PBJ.1');
    $paketRevisi = PaketPengadaan::create([
        'nomor_paket' => 'PKT/2026/014',
        'nama_paket' => 'Paket Pengadaan Hardware',
        'jenis_pengadaan' => 'barang',
        'metode_pengadaan' => 'SPK',
        'nilai_hps' => 120000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'status_paket' => PaketPengadaan::STATUS_REVIU_DOKUMEN,
        'nomor_surat' => $sub1->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_pp' => $pp->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($pp)
        ->post(route('kontrak.reviu'), [
            'nomor_paket' => $paketRevisi->nomor_paket,
            'status_reviu' => 'perlu_perbaikan',
            'catatan_perbaikan' => 'Sesuaikan spesifikasi switch dan turunkan HPS ke Rp115 juta.',
        ])
        ->assertRedirect(route('kontrak.index'));

    expect($paketRevisi->fresh()->status_paket)->toBe('perlu_perbaikan')
        ->and($paketRevisi->fresh()->putaranReviuAktif())->toBe(1);

    $spekRevisi = UploadedFile::fake()->create('spek_revisi.pdf', 180, 'application/pdf');
    $this->actingAs($ppbj)
        ->put(route('paket.update', $paketRevisi->nomor_paket), [
            'nama_paket' => 'Paket Pengadaan Hardware (Revisi)',
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'SPK',
            'nilai_hps' => 115000000,
            'id_user_pp' => $pp->id_user,
            'id_user_ppk' => $ppk->id_user,
            'catatan_perbaikan_ppbj' => 'Spesifikasi dan HPS telah disesuaikan menjadi Rp115 juta.',
            'file_dokumen_pengadaan' => $spekRevisi,
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paketRevisi->refresh();
    expect($paketRevisi->status_paket)->toBe(PaketPengadaan::STATUS_REVIU_DOKUMEN)
        ->and((float) $paketRevisi->nilai_hps)->toBe(115000000.0)
        ->and($paketRevisi->file_dokumen_pengadaan)->not->toBeNull()
        ->and($paketRevisi->putaranReviuAktif())->toBe(2);
    Storage::disk('public')->assertExists($paketRevisi->file_dokumen_pengadaan);

    $this->actingAs($ppbj)
        ->get(route('paket.show', $paketRevisi->nomor_paket))
        ->assertOk()
        ->assertSee('Putaran Aktif #2');

    $this->actingAs($pp)
        ->get(route('kontrak.index'))
        ->assertOk()
        ->assertSee($paketRevisi->nomor_paket)
        ->assertSee('Putaran #2');
});
