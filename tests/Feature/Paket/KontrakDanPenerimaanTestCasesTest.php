<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji skenario KONT-07-TV (kewajiban berkas kontrak berformat PDF) serta TERIMA-03-TP (pencatatan kondisi barang tidak sesuai/cacat, notifikasi klaim garansi, dan pemeriksaan ulang), dan TERIMA-09-TP (tanda tangan digital BAST HMAC-SHA256).
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\KontrakSPK;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\Reminder;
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
 * Menyusun data permohonan dan paket jalur PP (> Rp50 juta) yang sudah disetujui PPK serta siap diterbitkan SPK.
 *
 * @param  string  $nomorSurat  Nomor surat permohonan pengadaan.
 * @param  string  $nomorPaket  Nomor paket pengadaan.
 * @param  float  $nilaiHps  Nilai HPS paket yang telah disetujui PPK.
 * @return PaketPengadaan Entitas paket siap terbit kontrak.
 *
 * Contoh pemanggilan:
 * `$paket = siapkanPaketSiapKontrak('021/PL4.TIK/2026', 'PKT/2026/021', 115000000);`
 */
function siapkanPaketSiapKontrak(string $nomorSurat, string $nomorPaket, float $nilaiHps = 115000000): PaketPengadaan
{
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $kodeMak = 'MAK-'.preg_replace('/[^A-Z0-9]/i', '', $nomorSurat);

    AnggaranMAK::firstOrCreate(
        ['kode_mak' => $kodeMak],
        [
            'uraian_mak' => 'Belanja Modal '.$nomorSurat,
            'sumber_dana' => 'RM',
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 1000000000,
            'sisa_pagu_mak' => 500000000,
            'is_locked' => false,
        ]
    );

    PermohonanPengadaan::create([
        'nomor_surat' => $nomorSurat,
        'judul_pengadaan' => 'Pengadaan Laptop Laboratorium '.$nomorSurat,
        'estimasi_total_pagu' => $nilaiHps,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk->id_user,
        'kode_mak' => $kodeMak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $nomorSurat,
        'kode_mak' => $kodeMak,
        'nominal_alokasi' => $nilaiHps,
        'tanggal_alokasi' => now(),
    ]);

    return PaketPengadaan::create([
        'nomor_paket' => $nomorPaket,
        'nama_paket' => 'Paket Laptop Laboratorium '.$nomorPaket,
        'jenis_pengadaan' => 'barang',
        'mekanisme_pengadaan' => 'spk',
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => $nilaiHps,
        'alokasi_pagu_paket' => $nilaiHps,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $nomorSurat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_pp' => $pp->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);
}

/**
 * Memverifikasi KONT-07-TV:
 * berkas kontrak wajib diunggah dan wajib berformat PDF murni (menolak .docx, .jpg, serta berkas gambar/ZIP yang disamarkan ke .pdf).
 */
it('verifies KONT-07-TV rejects non-PDF and missing contract files then accepts valid PDF', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('021/PL4.TIK/2026', 'PKT/2026/021', 115000000);

    $basePayload = [
        'from_tab_spk' => '1',
        'kode_paket' => $paket->nomor_paket,
        'nama_vendor' => 'PT Solusi Cipta Teknologi',
        'nomor_kontrak_spk' => 'SPK-PNJ/20261202/021',
        'nilai_kontrak' => 112000000,
        'tipe_dokumen' => 'spk',
        'tanggal_mulai' => now()->format('Y-m-d'),
        'tanggal_selesai' => now()->addDays(30)->format('Y-m-d'),
    ];

    // menolak penyimpanan apabila berkas kontrak sama sekali tidak diunggah.
    $this->actingAs($ppbj)
        ->from(route('kontrak.index'))
        ->post(route('kontrak.store'), $basePayload)
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHasErrors([
            'file_spk' => 'Berkas SPK/Kontrak resmi berformat PDF wajib diunggah.',
        ]);

    // menolak berkas .docx, .jpg, dan gambar JPEG yang diganti nama menjadi .pdf.
    $invalidFiles = [
        UploadedFile::fake()->create('spk.docx', 120, 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'),
        UploadedFile::fake()->image('spk_scan.jpg'),
        UploadedFile::fake()->createWithContent('spk_palsu.pdf', "\xFF\xD8\xFF\xE0notapdf"),
    ];

    foreach ($invalidFiles as $badFile) {
        $this->actingAs($ppbj)
            ->followingRedirects()
            ->from(route('kontrak.index'))
            ->post(route('kontrak.store'), array_merge($basePayload, ['file_spk' => $badFile]))
            ->assertOk()
            ->assertSee('Berkas SPK/Kontrak harus berupa dokumen resmi berformat PDF.');
    }

    expect(KontrakSPK::where('nomor_paket', $paket->nomor_paket)->exists())->toBeFalse();

    // KONT-06-TP: unggahan berkas PDF resmi berhasil menerbitkan kontrak dan memperbarui status paket.
    $validPdf = UploadedFile::fake()->create('dokumen_spk_signed.pdf', 200, 'application/pdf');
    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), array_merge($basePayload, ['file_spk' => $validPdf]))
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHas('success');

    $kontrak = KontrakSPK::where('nomor_paket', $paket->nomor_paket)->firstOrFail();
    expect($paket->fresh()->status_paket)->toBe('spk_terbit');
    Storage::disk('public')->assertExists($kontrak->file_spk);
});

/**
 * Memverifikasi TERIMA-03-TP (termasuk penyatuan pending ke tidak_sesuai):
 * dropdown hanya menampilkan terima & tidak_sesuai, kondisi tidak_sesuai mengaktifkan reminder tindak lanjut,
 * mengirim notifikasi RBAC hanya ke PPBJ & PPK penanggung jawab, lalu mengubah baris yang sama menjadi terima tanpa BAST ganda.
 */
it('verifies TERIMA-03-TP records damaged goods, activates reminder, notifies PPBJ and assigned PPK, and resolves same row to terima', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('022/PL4.TIK/2026', 'PKT/2026/022', 120000000);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Mitra Komputer Nusantara',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/022',
            'nilai_kontrak' => 118000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => now()->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(25)->format('Y-m-d'),
            'file_spk' => UploadedFile::fake()->create('spk_022.pdf', 150, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'));

    // memastikan dropdown menampilkan 3 kondisi berbeda (terima, pending, tidak_sesuai) serta input Surat Jalan & catatan otomatis lama tetap dihapus.
    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('value="terima"', false)
        ->assertSee('value="pending"', false)
        ->assertSee('value="tidak_sesuai"', false)
        ->assertDontSee('name="file_penerimaan_pihak3"', false)
        ->assertDontSee('sistem membuat dokumen serah terima bertanda tangan digital secara otomatis');

    // mewajibkan catatan pemeriksaan diisi apabila kondisi tidak_sesuai dipilih.
    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/022',
            'nomor_bast' => 'BAST/2026/CACAT/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'tidak_sesuai',
            'kategori_belanja' => 'belanja_modal',
            'catatan_pemeriksaan' => '',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors([
            'catatan_pemeriksaan' => 'Catatan pemeriksaan barang wajib diisi saat kondisi barang tidak sesuai.',
        ]);

    // mencatat kondisi tidak_sesuai lengkap dengan foto kerusakan dan rincian cacat fisik.
    $fotoRusak = UploadedFile::fake()->image('laptop_pecah.jpg');
    $catatanCacat = '2 dari 30 unit laptop layar pecah akibat pengiriman ekspedisi.';

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/022',
            'nomor_bast' => 'BAST/2026/CACAT/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'tidak_sesuai',
            'kategori_belanja' => 'belanja_modal',
            'foto_barang' => [$fotoRusak],
            'catatan_pemeriksaan' => $catatanCacat,
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $penerimaanCacat = PenerimaanBarang::where('nomor_bast', 'BAST/2026/CACAT/001')->firstOrFail();
    expect($penerimaanCacat->status_fisik)->toBe('tidak_sesuai')
        ->and($penerimaanCacat->ttd_digital_bast)->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_tidak_sesuai')
        ->and($paket->fresh()->permohonan->current_tahap)->toBe(6)
        ->and(AuditLog::where('jenis_aksi', 'LAPORAN_BARANG_TIDAK_SESUAI')->where('id_entitas', 'BAST/2026/CACAT/001')->exists())->toBeTrue();

    // memastikan pengingat (reminder) tindak lanjut aktif tercatat untuk paket ini.
    $reminderAktif = Reminder::where('nomor_paket', $paket->nomor_paket)
        ->where('tipe_reminder', Reminder::TIPE_PENGIRIMAN)
        ->where('is_active', true)
        ->first();
    expect($reminderAktif)->not->toBeNull()
        ->and($reminderAktif->judul_alert)->toContain('Tindak Lanjut Barang Tidak Sesuai');

    // memastikan notifikasi hanya terkirim ke PPBJ & PPK penanggung jawab (ppk_1), bukan ke ppk_2 maupun pemohon.
    $notifPpbj = NotifikasiUser::with('reminder')
        ->where('id_user', $ppbj->id_user)
        ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%Klaim Garansi / Barang Tidak Sesuai: BAST/2026/CACAT/001%'))
        ->first();
    expect($notifPpbj)->not->toBeNull()
        ->and($notifPpbj->pesan)->toContain('PT Mitra Komputer Nusantara')
        ->and($notifPpbj->pesan)->toContain($catatanCacat);

    expect(
        NotifikasiUser::where('id_user', $ppk1->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%Tindak Lanjut Barang Tidak Sesuai: BAST/2026/CACAT/001%'))
            ->exists()
    )->toBeTrue()
        ->and(
            NotifikasiUser::where('id_user', $ppk2->id_user)
                ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%BAST/2026/CACAT/001%'))
                ->exists()
        )->toBeFalse()
        ->and(
            NotifikasiUser::where('id_user', $pengaju->id_user)
                ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%BAST/2026/CACAT/001%'))
                ->exists()
        )->toBeFalse();

    // memastikan panel Antrean Tindak Lanjut tampil di atas formulir pemeriksaan baru serta paket tidak_sesuai muncul di Dashboard Perlengkapan.
    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSeeInOrder([
            'Antrean Tindak Lanjut Pemeriksaan Barang',
            'Formulir Pemeriksaan',
        ])
        ->assertSee('Terima & Sahkan BAST')
        ->assertViewHas('stats', fn (array $stats): bool => $stats['total_bast_terbit'] === 0 && $stats['paket_perlu_tindakan'] >= 1);

    $this->actingAs($perlengkapan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Tidak Sesuai')
        ->assertSee($paket->nama_paket)
        ->assertSee('Tindak Lanjut');

    $this->actingAs($pengaju)
        ->post(route('penerimaan.resolve-tidak-sesuai', $penerimaanCacat->id_penerimaan))
        ->assertForbidden();

    // saat barang pengganti tiba dan bagus, pemegang bast_sign wajib mengunggah BAST PDF sebelum mengubah baris sama menjadi terima.
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.resolve-tidak-sesuai', $penerimaanCacat->id_penerimaan), [
            'foto_barang' => [UploadedFile::fake()->image('laptop_pengganti_ok.jpg')],
            'catatan_pemeriksaan' => '2 unit laptop pengganti telah tiba dalam kondisi baik dan lengkap.',
            'file_bast_signed' => UploadedFile::fake()->create('bast_cacat_resolved.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $penerimaanCacat->refresh();
    expect(PenerimaanBarang::where('nomor_paket', $paket->nomor_paket)->count())->toBe(1)
        ->and($penerimaanCacat->status_fisik)->toBe('terima')
        ->and($penerimaanCacat->ttd_digital_bast)->not->toBeEmpty()
        ->and($penerimaanCacat->fotoDokumentasi()->count())->toBe(2)
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_selesai')
        ->and($paket->fresh()->permohonan->current_tahap)->toBe(7)
        ->and($reminderAktif->fresh()->is_active)->toBeFalse();
});

/**
 * Memverifikasi TERIMA-09-TP:
 * kolom ttd_digital_bast berisi HMAC-SHA256 dari nomor BAST, id pemeriksa, dan waktu inspeksi yang tersimpan,
 * sehingga token bisa dihitung ulang dan langsung gagal bila salah satu data diubah.
 */
it('verifies TERIMA-09-TP signs BAST with HMAC-SHA256 over nomor BAST, pemeriksa, and waktu inspeksi', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('023/PL4.TIK/2026', 'PKT/2026/023', 110000000);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Mitra Komputer Nusantara',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/023',
            'nilai_kontrak' => 108000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => now()->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(20)->format('Y-m-d'),
            'file_spk' => UploadedFile::fake()->create('spk_023.pdf', 150, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'));

    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/023',
            'nomor_bast' => 'BAST/2026/TIK/009',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_modal',
            'file_bast_signed' => UploadedFile::fake()->create('bast_009.pdf', 120, 'application/pdf'),
            'catatan_pemeriksaan' => 'Jumlah dan spesifikasi sesuai kontrak.',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $bast = PenerimaanBarang::where('nomor_bast', 'BAST/2026/TIK/009')->firstOrFail();
    $payload = 'BAST:BAST/2026/TIK/009|PETUGAS:'.$perlengkapan->id_user.'|TIME:'.$bast->waktu_selesai_inspeksi->toIso8601String();

    // menghitung HMAC secara manual dari data tersimpan agar isi payload (nomor BAST, pemeriksa, waktu inspeksi) ikut teruji.
    expect($bast->ttd_digital_bast)->toMatch('/^[a-f0-9]{64}$/')
        ->and($bast->ttd_digital_bast)->toBe(hash_hmac('sha256', $payload, (string) config('app.key')))
        ->and($bast->verifyTtdDigital())->toBeTrue();

    // mengubah nomor BAST atau waktu inspeksi di database membuat tanda tangan tidak lagi cocok.
    $bastDiubah = $bast->replicate();
    $bastDiubah->nomor_bast = 'BAST/2026/TIK/999';
    expect($bastDiubah->verifyTtdDigital())->toBeFalse();

    $bastDiubah = $bast->replicate();
    $bastDiubah->waktu_selesai_inspeksi = $bast->waktu_selesai_inspeksi->copy()->addMinute();
    expect($bastDiubah->verifyTtdDigital())->toBeFalse();

    // rincian tanda tangan digital (nomor BAST, pemeriksa, waktu pemeriksaan, dan hash 64 karakter) dimuat di popover Kode Verifikasi.
    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('bastSignaturePopover')
        ->assertSee('Tanda Tangan Digital BAST')
        ->assertSee($bast->ttd_digital_bast)
        ->assertSee($perlengkapan->nama)
        ->assertSee(substr($bast->ttd_digital_bast, 0, 16).'...');
});

/**
 * Memverifikasi TERIMA-09-TP pada jalur Antrean Pengesahan BAST:
 * pengesah dan pemeriksa bisa berbeda orang, tetapi hash tetap mengikat pemeriksa fisik dan waktu inspeksi aslinya.
 */
it('verifies TERIMA-09-TP binds HMAC to the original pemeriksa when another user signs the BAST', function (): void {
    $staffPemeriksa = User::where('username', 'ppbj')->firstOrFail();
    $pengesah = User::where('username', 'perlengkapan')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('024/PL4.TIK/2026', 'PKT/2026/024', 105000000);
    $waktuInspeksi = now()->subHour()->startOfSecond();

    $bast = PenerimaanBarang::create([
        'nomor_bast' => 'BAST/2026/TIK/010',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $staffPemeriksa->id_user,
        'tanggal_penerimaan' => now()->format('Y-m-d'),
        'status_fisik' => PenerimaanBarang::STATUS_MENUNGGU_BAST,
        'kategori_belanja' => PenerimaanBarang::KATEGORI_BELANJA_BARANG,
        'waktu_selesai_inspeksi' => $waktuInspeksi,
    ]);

    $this->actingAs($pengesah)
        ->post(route('penerimaan.sign', $bast->id_penerimaan), [
            'file_bast_signed' => UploadedFile::fake()->create('bast_010_signed.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $bast->refresh();
    $tokenPemeriksa = PenerimaanBarang::generateSignatureToken('BAST/2026/TIK/010', $staffPemeriksa->id_user, $waktuInspeksi->toIso8601String());

    expect($bast->status_fisik)->toBe(PenerimaanBarang::STATUS_TERIMA)
        ->and($bast->waktu_selesai_inspeksi->equalTo($waktuInspeksi))->toBeTrue()
        ->and($bast->ttd_digital_bast)->toBe($tokenPemeriksa)
        ->and($bast->verifyTtdDigital())->toBeTrue();
});

/**
 * Memverifikasi kewajiban berkas PDF BAST bertanda tangan serta pengaliran file asli saat Unduh PDF diklik:
 * menolak pengesahan tanpa PDF, menolak berkas gambar/disamarkan, menerima PDF resmi, lalu mengunduh file asli unggahan.
 */
it('requires strict PDF for file_bast_signed when signing BAST and streams the uploaded PDF on download', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('025/PL4.TIK/2026', 'PKT/2026/025', 115000000);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Mitra Komputer Nusantara',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/025',
            'nilai_kontrak' => 112000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => now()->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(20)->format('Y-m-d'),
            'file_spk' => UploadedFile::fake()->create('spk_025.pdf', 150, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'));

    // menolak penerbitan BAST langsung bila file_bast_signed dikosongkan.
    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/025',
            'nomor_bast' => 'BAST/2026/PDF/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_modal',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors([
            'file_bast_signed' => 'Bukti serah terima bertanda tangan berformat PDF wajib diunggah.',
        ]);

    // menolak unggahan non-PDF (.jpg) dan gambar JPEG yang diganti ekstensi ke .pdf.
    foreach ([
        UploadedFile::fake()->image('scan_bast.jpg'),
        UploadedFile::fake()->createWithContent('bast_palsu.pdf', "\xFF\xD8\xFF\xE0notapdf"),
    ] as $badFile) {
        $this->actingAs($perlengkapan)
            ->from(route('penerimaan.index'))
            ->post(route('penerimaan.store'), [
                'nomor_kontrak_spk' => 'SPK-PNJ/20261202/025',
                'nomor_bast' => 'BAST/2026/PDF/001',
                'tanggal_terima' => now()->format('Y-m-d'),
                'status_fisik' => 'terima',
                'kategori_belanja' => 'belanja_modal',
                'file_bast_signed' => $badFile,
            ])
            ->assertRedirect(route('penerimaan.index'))
            ->assertSessionHasErrors([
                'file_bast_signed' => 'Bukti serah terima bertanda tangan harus berupa dokumen resmi berformat PDF.',
            ]);
    }

    // unggahan PDF resmi tersimpan dan rute dokumen.pdf menyalurkan isi berkas asli tersebut.
    $uploadedPdfContent = "%PDF-1.4\n%BAST-ASLI-UNGGAHAN-PENGUJI\n%%EOF";
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261202/025',
            'nomor_bast' => 'BAST/2026/PDF/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'terima',
            'kategori_belanja' => 'belanja_modal',
            'file_bast_signed' => UploadedFile::fake()->createWithContent('bast_resmi.pdf', $uploadedPdfContent),
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $bast = PenerimaanBarang::where('nomor_bast', 'BAST/2026/PDF/001')->firstOrFail();
    Storage::disk('public')->assertExists($bast->file_bast_signed);

    $downloadResponse = $this->actingAs($perlengkapan)
        ->get(route('dokumen.pdf', ['jenis' => 'bast', 'id' => $bast->nomor_bast]))
        ->assertOk()
        ->assertHeader('Content-Type', 'application/pdf');

    expect($downloadResponse->getContent())->toBe($uploadedPdfContent);
});

/**
 * Memverifikasi TERIMA-04-TP serta pembedaan status `pending` vs `tidak_sesuai`:
 * status pending menahan paket pada penerimaan_pending dengan reminder H+3 khusus Perlengkapan (tanpa notifikasi klaim garansi ke PPBJ/PPK),
 * serta dapat ditindaklanjuti menjadi tidak_sesuai (memicu klaim garansi ke PPBJ & PPK) maupun terima.
 */
it('verifies TERIMA-04-TP distinguishes pending from tidak_sesuai and supports transition from pending to tidak_sesuai then terima', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $paket = siapkanPaketSiapKontrak('026/PL4.TIK/2026', 'PKT/2026/026', 130000000);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Server Infrastruktur Kampus',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261205/026',
            'nilai_kontrak' => 128000000,
            'tipe_dokumen' => 'spk',
            'tanggal_mulai' => now()->format('Y-m-d'),
            'tanggal_selesai' => now()->addDays(20)->format('Y-m-d'),
            'file_spk' => UploadedFile::fake()->create('spk_026.pdf', 150, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'));

    // mewajibkan catatan pemeriksaan saat kondisi pending dipilih.
    $this->actingAs($perlengkapan)
        ->from(route('penerimaan.index'))
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261205/026',
            'nomor_bast' => 'BAST/2026/PENDING/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'pending',
            'kategori_belanja' => 'belanja_modal',
            'catatan_pemeriksaan' => '',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHasErrors([
            'catatan_pemeriksaan' => 'Catatan pemeriksaan barang wajib diisi saat kondisi barang pending.',
        ]);

    // menyimpan pemeriksaan berstatus pending (tanpa wajib PDF BAST, tanpa klaim garansi ke PPBJ/PPK).
    $catatanUji = 'Menunggu proses instalasi software dan uji stabilitas beban server.';
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.store'), [
            'nomor_kontrak_spk' => 'SPK-PNJ/20261205/026',
            'nomor_bast' => 'BAST/2026/PENDING/001',
            'tanggal_terima' => now()->format('Y-m-d'),
            'status_fisik' => 'pending',
            'kategori_belanja' => 'belanja_modal',
            'catatan_pemeriksaan' => $catatanUji,
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $penerimaan = PenerimaanBarang::where('nomor_bast', 'BAST/2026/PENDING/001')->firstOrFail();
    $reminderPending = Reminder::where('nomor_paket', $paket->nomor_paket)
        ->where('tipe_reminder', Reminder::TIPE_PENGIRIMAN)
        ->where('is_active', true)
        ->first();

    expect($penerimaan->status_fisik)->toBe(PenerimaanBarang::STATUS_PENDING)
        ->and($penerimaan->ttd_digital_bast)->toBeNull()
        ->and($penerimaan->file_bast_signed)->toBeNull()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_pending')
        ->and($paket->fresh()->permohonan->current_tahap)->toBe(6)
        ->and(AuditLog::where('jenis_aksi', 'PEMERIKSAAN_BARANG_PENDING')->where('id_entitas', 'BAST/2026/PENDING/001')->exists())->toBeTrue()
        ->and($reminderPending)->not->toBeNull()
        ->and($reminderPending->target_permissions)->toBe(['penerimaan.bast_create'])
        ->and($reminderPending->judul_alert)->toContain('Tindak Lanjut Pemeriksaan Lanjutan');

    // memastikan status pending TIDAK memicu notifikasi klaim garansi ke PPBJ maupun PPK.
    expect(
        NotifikasiUser::whereIn('id_user', [$ppbj->id_user, $ppk1->id_user])
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%BAST/2026/PENDING/001%'))
            ->exists()
    )->toBeFalse();

    // memastikan lencana Pemeriksaan Lanjutan tampil di /penerimaan-barang dan Dashboard Perlengkapan.
    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('Pemeriksaan Lanjutan')
        ->assertSee('Hasil Tindak Lanjut');

    $this->actingAs($perlengkapan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Pemeriksaan Lanjutan')
        ->assertSee($paket->nama_paket);

    // saat hasil uji lab gagal, baris pending dapat diturunkan ke tidak_sesuai dan baru saat itu memicu klaim garansi ke PPBJ & PPK penanggung jawab.
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.resolve-tidak-sesuai', $penerimaan->id_penerimaan), [
            'hasil_tindak_lanjut' => 'tidak_sesuai',
            'catatan_pemeriksaan' => 'Hasil uji beban gagal: power supply server mati setelah 2 jam.',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $penerimaan->refresh();
    expect($penerimaan->status_fisik)->toBe(PenerimaanBarang::STATUS_TIDAK_SESUAI)
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_tidak_sesuai')
        ->and($penerimaan->ttd_digital_bast)->toBeNull()
        ->and(
            NotifikasiUser::where('id_user', $ppbj->id_user)
                ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%Klaim Garansi / Barang Tidak Sesuai: BAST/2026/PENDING/001%'))
                ->exists()
        )->toBeTrue()
        ->and(
            NotifikasiUser::where('id_user', $ppk1->id_user)
                ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%Tindak Lanjut Barang Tidak Sesuai: BAST/2026/PENDING/001%'))
                ->exists()
        )->toBeTrue()
        ->and(
            NotifikasiUser::where('id_user', $ppk2->id_user)
                ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', '%BAST/2026/PENDING/001%'))
                ->exists()
        )->toBeFalse();

    // setelah unit pengganti lulus uji, baris yang sama disahkan menjadi terima dengan unggahan PDF BAST resmi.
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.resolve-tidak-sesuai', $penerimaan->id_penerimaan), [
            'hasil_tindak_lanjut' => 'terima',
            'file_bast_signed' => UploadedFile::fake()->create('bast_server_ok.pdf', 120, 'application/pdf'),
            'catatan_pemeriksaan' => 'Server pengganti lulus uji stabilitas 24 jam.',
        ])
        ->assertRedirect(route('penerimaan.index'))
        ->assertSessionHas('success');

    $penerimaan->refresh();
    expect(PenerimaanBarang::where('nomor_paket', $paket->nomor_paket)->count())->toBe(1)
        ->and($penerimaan->status_fisik)->toBe(PenerimaanBarang::STATUS_TERIMA)
        ->and($penerimaan->ttd_digital_bast)->not->toBeEmpty()
        ->and($paket->fresh()->status_paket)->toBe('penerimaan_selesai')
        ->and($reminderPending->fresh()->is_active)->toBeFalse();
});
