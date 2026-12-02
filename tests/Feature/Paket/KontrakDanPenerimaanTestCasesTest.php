<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji skenario KONT-07-TV (kewajiban berkas kontrak berformat PDF) serta TERIMA-03-TP (pencatatan kondisi barang tidak sesuai/cacat, notifikasi klaim garansi, dan pemeriksaan ulang).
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

    // memastikan dropdown hanya menampilkan pilihan terima dan tidak_sesuai (tanpa pending).
    $this->actingAs($perlengkapan)
        ->get(route('penerimaan.index'))
        ->assertOk()
        ->assertSee('value="tidak_sesuai"', false)
        ->assertDontSee('value="pending"', false);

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
            'Antrean Tindak Lanjut Barang Tidak Sesuai',
            'Formulir Pemeriksaan',
        ])
        ->assertSee('Terima &amp; Sahkan BAST', false)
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

    // saat barang pengganti tiba dan bagus, status baris yang sama langsung diubah menjadi terima tanpa membuat BAST ganda.
    $this->actingAs($perlengkapan)
        ->post(route('penerimaan.resolve-tidak-sesuai', $penerimaanCacat->id_penerimaan), [
            'foto_barang' => [UploadedFile::fake()->image('laptop_pengganti_ok.jpg')],
            'catatan_pemeriksaan' => '2 unit laptop pengganti telah tiba dalam kondisi baik dan lengkap.',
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
