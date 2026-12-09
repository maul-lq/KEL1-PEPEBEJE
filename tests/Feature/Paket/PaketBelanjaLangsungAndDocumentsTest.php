<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji penampilan dokumen unggahan nyata pada persetujuan dokumen PPK/detail paket serta pengembalian efisiensi Belanja Langsung ke saldo MAK.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan halaman persetujuan dokumen PPK dan detail paket hanya menampilkan berkas nyata
 * yang diunggah pengguna tanpa menyisipkan tautan PDF Srikandi palsu.
 */
it('shows only real uploaded documents without generated surat srikandi pdf on ppk document review and packet detail', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $permohonanWithFiles = PermohonanPengadaan::create([
        'nomor_surat' => 'DOC-REAL-001',
        'perihal' => 'Pengadaan Peralatan Lab',
        'judul_pengadaan' => 'Pengadaan Peralatan Lab',
        'anggaran_diajukan' => 430000000,
        'estimasi_total_pagu' => 430000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'dokumen_lampiran' => [
            [
                'name' => 'Rab_Lab_Asli.pdf',
                'path' => 'lampiran_permohonan/asli-surat.pdf',
                'url' => asset('storage/lampiran_permohonan/asli-surat.pdf'),
                'type' => 'PDF',
                'size' => '1.2 MB',
                'label' => 'Rab_Lab_Asli.pdf',
            ],
        ],
    ]);

    $paketWithFiles = PaketPengadaan::create([
        'nomor_paket' => 'PKT-DOC-REAL-001',
        'nama_paket' => 'Paket Lab Real Docs',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 430000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
        'nomor_surat' => $permohonanWithFiles->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppk)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertOk()
        ->assertSee('Rab_Lab_Asli.pdf')
        ->assertDontSee('Surat Srikandi (PDF)')
        ->assertDontSee('/dokumen-pdf/permohonan/DOC-REAL-001');

    $this->actingAs($ppk)
        ->get(route('paket.show', $paketWithFiles->nomor_paket))
        ->assertOk()
        ->assertSee('Rab_Lab_Asli.pdf')
        ->assertDontSee('/dokumen-pdf/permohonan/DOC-REAL-001');

    $permohonanNoFiles = PermohonanPengadaan::create([
        'nomor_surat' => 'DOC-EMPTY-002',
        'perihal' => 'Pengadaan Tanpa Lampiran',
        'judul_pengadaan' => 'Pengadaan Tanpa Lampiran',
        'anggaran_diajukan' => 300000000,
        'estimasi_total_pagu' => 300000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'dokumen_lampiran' => [],
    ]);

    $paketNoFiles = PaketPengadaan::create([
        'nomor_paket' => 'PKT-DOC-EMPTY-002',
        'nama_paket' => 'Paket Tanpa Upload',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 300000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PPK,
        'status_paket' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
        'nomor_surat' => $permohonanNoFiles->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppk)
        ->get(route('ppk.persetujuan-dokumen.index'))
        ->assertOk()
        ->assertSee('PKT-DOC-EMPTY-002')
        ->assertSee('Belum ada berkas yang diunggah.')
        ->assertDontSee('Surat Srikandi (PDF)');

    $this->actingAs($ppk)
        ->get(route('paket.show', $paketNoFiles->nomor_paket))
        ->assertOk()
        ->assertSee('Belum ada berkas yang diunggah.')
        ->assertDontSee('/dokumen-pdf/permohonan/DOC-EMPTY-002');
});

/**
 * Memastikan realisasi Belanja Langsung di atas nilai HPS ditolak, sedangkan realisasi lebih rendah
 * otomatis mengembalikan selisih efisiensi ke `sisa_pagu_mak` dan menyinkronkan alokasi serta HPS.
 */
it('refunds efficiency savings to mak when belanja langsung realized price is below nilai_hps and blocks price above nilai_hps', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-BL-EFISIENSI',
        'uraian_mak' => 'Belanja ATK Laboratorium',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 70000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'BL-EF-001',
        'perihal' => 'Belanja ATK Jurusan',
        'judul_pengadaan' => 'Belanja ATK Jurusan',
        'anggaran_diajukan' => 30000000,
        'estimasi_total_pagu' => 30000000,
        'status' => 'diproses_ppbj',
        'status_permohonan' => 'diproses_ppbj',
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'kode_mak' => 'MAK-BL-EFISIENSI',
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => 'MAK-BL-EFISIENSI',
        'nominal_alokasi' => 30000000,
        'tanggal_alokasi' => now(),
    ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-BL-EF-001',
        'nama_paket' => 'Paket Belanja ATK Jurusan',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 30000000,
        'jalur_routing' => PaketPengadaan::ROUTING_LANGSUNG,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($ppbj)
        ->from(route('paket.index'))
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/OVER/001',
            'nominal_harga_akhir' => 35000000,
        ])
        ->assertSessionHasErrors('nominal_harga_akhir');

    expect((float) AnggaranMAK::findOrFail('MAK-BL-EFISIENSI')->sisa_pagu_mak)->toBe(70000000.0);

    $this->actingAs($ppbj)
        ->post(route('paket.belanja-langsung'), [
            'nomor_paket' => $paket->nomor_paket,
            'nomor_kwitansi_belanja' => 'KWT/OK/001',
            'nominal_harga_akhir' => 22000000,
            'nama_vendor' => 'Toko ATK Mitra',
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $alokasi = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->firstOrFail();

    expect((float) AnggaranMAK::findOrFail('MAK-BL-EFISIENSI')->sisa_pagu_mak)->toBe(78000000.0)
        ->and((float) $alokasi->nominal_alokasi)->toBe(22000000.0)
        ->and((float) $permohonan->fresh()->estimasi_total_pagu)->toBe(22000000.0)
        ->and((float) $paket->fresh()->nilai_hps)->toBe(22000000.0)
        ->and((float) $paket->fresh()->nominal_harga_akhir)->toBe(22000000.0)
        ->and($paket->fresh()->status_paket)->toBe(PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI);
});

/**
 * Memastikan Tab Reviu Pejabat Pengadaan di `/kontrak-spk` menampilkan seluruh lampiran dari
 * kolom tunggal `dokumen_lampiran` (termasuk setelah revisi berkas) tanpa bergantung kolom lawas.
 */
it('exposes all uploaded dokumen_lampiran files to pp review tab on kontrak index', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => 'DOC-REVIU-PP-001',
        'judul_pengadaan' => 'Pengadaan Perangkat Jaringan Kampus',
        'estimasi_total_pagu' => 125000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'dokumen_lampiran' => [
            [
                'name' => 'Surat_Usulan_Srikandi.pdf',
                'path' => 'lampiran_permohonan/reviu-pp-1.pdf',
                'url' => asset('storage/lampiran_permohonan/reviu-pp-1.pdf'),
                'type' => 'PDF',
                'size' => '310 KB',
                'label' => 'Surat_Usulan_Srikandi.pdf',
            ],
            [
                'name' => 'RAB_Perangkat_Jaringan.xlsx',
                'path' => 'lampiran_permohonan/reviu-pp-2.xlsx',
                'url' => asset('storage/lampiran_permohonan/reviu-pp-2.xlsx'),
                'type' => 'XLSX',
                'size' => '84 KB',
                'label' => 'RAB_Perangkat_Jaringan.xlsx',
            ],
        ],
    ]);

    PaketPengadaan::create([
        'nomor_paket' => 'PKT-REVIU-PP-001',
        'nama_paket' => 'Paket Jaringan 125 Juta',
        'jenis_pengadaan' => 'barang',
        'nilai_hps' => 125000000,
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'status_paket' => 'reviu_dokumen',
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_pp' => $pp->id_user,
        'id_user_ppk' => $ppk->id_user,
    ]);

    $this->actingAs($pp)
        ->get(route('kontrak.index'))
        ->assertOk()
        ->assertSee('data-dokumen-lampiran', false)
        ->assertSee('Surat_Usulan_Srikandi.pdf')
        ->assertSee('RAB_Perangkat_Jaringan.xlsx')
        ->assertDontSee('data-file-kak', false)
        ->assertDontSee('data-file-spek', false);
});
