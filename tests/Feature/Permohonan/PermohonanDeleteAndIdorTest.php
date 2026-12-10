<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji proteksi IDOR penghapusan permohonan, pembatasan hapus pemilik di tengah proses, serta penghapusan kaskade beserta pengembalian saldo MAK.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\DokumentasiPenerimaanBarang;
use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\Reminder;
use App\Models\ReviuDokumen;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan penghapusan permohonan milik orang lain ditolak 403, penghapusan mandiri hanya
 * diizinkan pada status Diajukan pra-MAK atau Selesai, dan seluruh relasi serta berkas fisik bersih terhapus.
 */
it('blocks idor and mid-process delete by regular user while allowing owner deletion only at diajukan or selesai with full cascade', function (): void {
    Storage::fake('public');

    $userA = User::where('username', 'user_pengaju')->firstOrFail();
    $userB = User::factory()->withRole(User::ROLE_USER)->create([
        'username' => 'baim_test',
        'kode_unit' => $userA->kode_unit,
    ]);
    $admin = User::factory()->withRole(User::ROLE_ADMIN)->create([
        'kode_unit' => $userA->kode_unit,
    ]);
    $perencanaan = User::factory()->withRole(User::ROLE_PERENCANAAN)->create([
        'kode_unit' => $userA->kode_unit,
    ]);
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $ppk = User::where('username', 'ppk_1')->firstOrFail();
    $perlengkapan = User::factory()->withRole(User::ROLE_PERLENGKAPAN)->create([
        'kode_unit' => $userA->kode_unit,
    ]);
    $keuangan = User::factory()->withRole(User::ROLE_KEUANGAN)->create([
        'kode_unit' => $userA->kode_unit,
    ]);

    // memastikan hak hapus lintas pengguna (permohonan.delete) hanya diberikan ke peran admin.
    expect($userA->hasPermission('permohonan.delete'))->toBeFalse()
        ->and($userA->hasPermission('permohonan.create'))->toBeTrue()
        ->and($admin->hasPermission('permohonan.delete'))->toBeTrue();

    $milikBaim = PermohonanPengadaan::create([
        'nomor_surat' => 'B/PA-10/99',
        'perihal' => 'Pengadaan Laptop Milik Baim',
        'judul_pengadaan' => 'Pengadaan Laptop Milik Baim',
        'anggaran_diajukan' => 75000000,
        'estimasi_total_pagu' => 75000000,
        'status' => 'diajukan',
        'status_permohonan' => 'diajukan',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $userB->kode_unit,
        'id_user' => $userB->id_user,
    ]);

    $this->actingAs($userA)
        ->get(route('permohonan.show', $milikBaim->nomor_surat))
        ->assertStatus(403)
        ->assertSee('Akses Ditolak')
        ->assertSee('Halaman ini tidak dapat diakses. Anda hanya dapat melihat detail permohonan yang Anda ajukan sendiri.');

    $this->actingAs($userA)
        ->delete(route('permohonan.destroy', $milikBaim->nomor_surat))
        ->assertStatus(403)
        ->assertSee('Akses Ditolak')
        ->assertSee('Halaman ini tidak dapat diakses. Anda hanya dapat membatalkan permohonan milik sendiri.');

    $this->actingAs($userA)
        ->deleteJson(route('permohonan.destroy', $milikBaim->nomor_surat))
        ->assertStatus(403)
        ->assertJsonPath('message', 'Akses Ditolak: Anda hanya dapat membatalkan permohonan milik sendiri.');

    expect(PermohonanPengadaan::where('nomor_surat', 'B/PA-10/99')->exists())->toBeTrue();

    Storage::disk('public')->put('permohonan/surat-diajukan.pdf', 'pdf');
    $this->actingAs($userA)
        ->post(route('permohonan.store'), [
            'nomor_surat' => '011/PL4.TIK/2026',
            'perihal' => 'Usulan Baru Pra MAK',
            'anggaran_diajukan' => 30000000,
            'kode_unit' => $userA->kode_unit,
        ])
        ->assertRedirect(route('permohonan.index'));

    $draftDiajukan = PermohonanPengadaan::where('nomor_surat', '011/PL4.TIK/2026')->firstOrFail();
    expect($draftDiajukan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DIAJUKAN)
        ->and($draftDiajukan->canBeDeletedByOwner())->toBeTrue();

    $this->actingAs($userA)
        ->get(route('permohonan.index'))
        ->assertOk()
        ->assertSee('id="modal-delete-permohonan"', false)
        ->assertSee('max-w-[596px]', false)
        ->assertSee('rounded-[12px] border border-[#dfe6ef]', false)
        ->assertSee('bg-[#f4f7fb]', false)
        ->assertSee('bg-[#dc2626]', false)
        ->assertDontSee('border-t-[5px] border-rose-600', false)
        ->assertSee('Hapus Pengajuan?');

    $this->actingAs($userA)
        ->get(route('permohonan.show', $draftDiajukan->nomor_surat))
        ->assertOk()
        ->assertSee('Diajukan')
        ->assertSee('Batalkan Usulan');

    $this->actingAs($userA)
        ->delete(route('permohonan.destroy', $draftDiajukan->nomor_surat))
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    expect(PermohonanPengadaan::where('nomor_surat', '011/PL4.TIK/2026')->exists())->toBeFalse()
        ->and(VerifikasiParalel::where('nomor_surat', '011/PL4.TIK/2026')->exists())->toBeFalse();

    $this->actingAs($admin)
        ->delete(route('permohonan.destroy', $milikBaim->nomor_surat))
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    expect(PermohonanPengadaan::where('nomor_surat', 'B/PA-10/99')->exists())->toBeFalse();

    Storage::disk('public')->put('permohonan/surat-own.pdf', 'pdf');
    Storage::disk('public')->put('memo/ketersediaan-mak.pdf', 'pdf');
    Storage::disk('public')->put('memo/vp-wadir.pdf', 'pdf');
    Storage::disk('public')->put('paket/dokumen-pengadaan.pdf', 'pdf');
    Storage::disk('public')->put('spk/kontrak-own.pdf', 'pdf');
    Storage::disk('public')->put('bast/bast-signed.pdf', 'pdf');
    Storage::disk('public')->put('bast/foto-barang.jpg', 'img');
    Storage::disk('public')->put('pembayaran/spp-own.pdf', 'pdf');
    Storage::disk('public')->put('memo/bayar-ppk.pdf', 'pdf');
    Storage::disk('public')->put('pencairan/sp2d-own.pdf', 'pdf');

    AnggaranMAK::create([
        'kode_mak' => 'MAK-CASCADE-01',
        'uraian_mak' => 'Belanja Peralatan Laboratorium',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 350000000,
        'is_locked' => false,
    ]);

    $milikSendiri = PermohonanPengadaan::create([
        'nomor_surat' => '015/PL4.TIK/2026',
        'perihal' => 'Pengadaan Perangkat Praktikum',
        'judul_pengadaan' => 'Pengadaan Perangkat Praktikum',
        'anggaran_diajukan' => 150000000,
        'estimasi_total_pagu' => 150000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $userA->kode_unit,
        'id_user' => $userA->id_user,
        'kode_mak' => 'MAK-CASCADE-01',
        'dokumen_lampiran' => [
            [
                'name' => 'surat-own.pdf',
                'path' => 'permohonan/surat-own.pdf',
                'url' => asset('storage/permohonan/surat-own.pdf'),
                'type' => 'PDF',
                'size' => '12 KB',
                'label' => 'surat-own.pdf',
            ],
        ],
        'file_memo_ketersediaan_mak' => 'memo/ketersediaan-mak.pdf',
    ]);

    $anakRevisi = PermohonanPengadaan::create([
        'nomor_surat' => '015.REV/PL4.TIK/2026',
        'perihal' => 'Turunan Revisi',
        'judul_pengadaan' => 'Turunan Revisi',
        'anggaran_diajukan' => 150000000,
        'estimasi_total_pagu' => 150000000,
        'status' => 'diajukan',
        'status_permohonan' => 'diajukan',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $userA->kode_unit,
        'id_user' => $userA->id_user,
        'nomor_surat_revisi' => $milikSendiri->nomor_surat,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $milikSendiri->nomor_surat,
        'kode_mak' => 'MAK-CASCADE-01',
        'nominal_alokasi' => 150000000,
        'tanggal_alokasi' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $perencanaan->id_user,
        'nomor_surat' => $milikSendiri->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'file_memo' => 'memo/vp-wadir.pdf',
        'tanggal_keputusan' => now(),
    ]);

    $this->actingAs($userA)
        ->get(route('permohonan.show', $milikSendiri->nomor_surat))
        ->assertOk()
        ->assertDontSee('Batalkan Usulan');

    $this->actingAs($userA)
        ->delete(route('permohonan.destroy', $milikSendiri->nomor_surat))
        ->assertStatus(403)
        ->assertSee('Permohonan yang telah diverifikasi atau diproses paket tidak dapat dibatalkan.');

    expect(PermohonanPengadaan::where('nomor_surat', '015/PL4.TIK/2026')->exists())->toBeTrue();

    foreach ([PermohonanPengadaan::STATUS_PENDING_ANGGARAN, 'perlu_revisi', PermohonanPengadaan::STATUS_DITOLAK, PermohonanPengadaan::STATUS_DISETUJUI, PermohonanPengadaan::STATUS_DIPROSES_PPBJ] as $blockedStatus) {
        $milikSendiri->update(['status_permohonan' => $blockedStatus]);
        $this->actingAs($userA)
            ->deleteJson(route('permohonan.destroy', $milikSendiri->nomor_surat))
            ->assertStatus(403)
            ->assertJsonPath('message', 'Akses Ditolak: Permohonan yang telah diverifikasi atau diproses paket tidak dapat dibatalkan.');
    }
    $milikSendiri->update(['status_permohonan' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ]);

    $paket = PaketPengadaan::create([
        'nomor_paket' => 'PKT-CASC-001',
        'nama_paket' => 'Paket Perangkat Praktikum',
        'jenis_pengadaan' => 'barang',
        'jalur_routing' => PaketPengadaan::ROUTING_PP,
        'nilai_hps' => 150000000,
        'status_paket' => 'kontrak_aktif',
        'nomor_surat' => $milikSendiri->nomor_surat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
        'file_dokumen_pengadaan' => 'paket/dokumen-pengadaan.pdf',
    ]);

    ReviuDokumen::create([
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppk->id_user,
        'putaran_ke' => 1,
        'role_reviewer' => 'ppk',
        'status_reviu' => ReviuDokumen::STATUS_DISETUJUI,
        'tanggal_reviu' => now(),
    ]);

    KontrakSPK::create([
        'nomor_spk' => 'SPK-CASC-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_LUMPSUM,
        'status_spk' => KontrakSPK::STATUS_AKTIF,
        'tanggal_spk' => now(),
        'jadwal_pengiriman' => now()->addDays(14),
        'nilai_kontrak' => 150000000,
        'file_spk' => 'spk/kontrak-own.pdf',
    ]);

    $bast = PenerimaanBarang::create([
        'nomor_bast' => 'BAST-CASC-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $perlengkapan->id_user,
        'tanggal_penerimaan' => now(),
        'status_fisik' => PenerimaanBarang::STATUS_DITERIMA_LENGKAP,
        'kategori_belanja' => PenerimaanBarang::KATEGORI_BELANJA_MODAL,
        'file_bast_signed' => 'bast/bast-signed.pdf',
    ]);

    DokumentasiPenerimaanBarang::create([
        'id_penerimaan' => $bast->id_penerimaan,
        'foto_dokumentasi' => 'bast/foto-barang.jpg',
        'keterangan_foto' => 'Foto serah terima barang',
    ]);

    $pembayaran = Pembayaran::create([
        'nomor_pembayaran' => 'BYR-CASC-001',
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 1,
        'nominal_pengajuan' => 150000000,
        'tanggal_pengajuan' => now(),
        'status_pembayaran' => 'spp_terbit',
        'file_spp' => 'pembayaran/spp-own.pdf',
    ]);

    MemoBayar::create([
        'id_user' => $ppk->id_user,
        'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
        'role_approver' => MemoBayar::ROLE_PPK,
        'status_memo' => MemoBayar::STATUS_DISETUJUI,
        'file_memo' => 'memo/bayar-ppk.pdf',
    ]);

    TransaksiPencairan::create([
        'nomor_transaksi_bank' => 'SP2D-CASC-001',
        'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
        'id_user' => $keuangan->id_user,
        'tanggal_transfer' => now(),
        'nominal_transfer' => 150000000,
        'file_bukti_transfer' => 'pencairan/sp2d-own.pdf',
    ]);

    $reminder = Reminder::create([
        'nomor_paket' => $paket->nomor_paket,
        'nomor_pembayaran' => $pembayaran->nomor_pembayaran,
        'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
        'waktu_trigger' => now()->addDay(),
        'is_recurring' => false,
        'is_active' => true,
        'judul_alert' => 'Pengingat Uji Kaskade',
        'pesan_alert' => 'Pengingat harus terhapus saat permohonan dibatalkan.',
    ]);

    NotifikasiUser::create([
        'id_user' => $ppbj->id_user,
        'id_reminder' => $reminder->id_reminder,
        'is_read' => false,
        'is_dismissed' => false,
    ]);

    $this->actingAs($userA)
        ->get(route('permohonan.show', $milikSendiri->nomor_surat))
        ->assertOk()
        ->assertSee('Batalkan Usulan');

    $this->actingAs($userA)
        ->delete(route('permohonan.destroy', $milikSendiri->nomor_surat))
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    expect(PermohonanPengadaan::where('nomor_surat', '015/PL4.TIK/2026')->exists())->toBeFalse()
        ->and(AlokasiMAK::where('nomor_surat', '015/PL4.TIK/2026')->exists())->toBeFalse()
        ->and(VerifikasiParalel::where('nomor_surat', '015/PL4.TIK/2026')->exists())->toBeFalse()
        ->and(PaketPengadaan::where('nomor_paket', 'PKT-CASC-001')->exists())->toBeFalse()
        ->and(ReviuDokumen::where('nomor_paket', 'PKT-CASC-001')->exists())->toBeFalse()
        ->and(KontrakSPK::where('nomor_spk', 'SPK-CASC-001')->exists())->toBeFalse()
        ->and(PenerimaanBarang::where('id_penerimaan', $bast->id_penerimaan)->exists())->toBeFalse()
        ->and(DokumentasiPenerimaanBarang::where('id_penerimaan', $bast->id_penerimaan)->exists())->toBeFalse()
        ->and(Pembayaran::where('nomor_pembayaran', 'BYR-CASC-001')->exists())->toBeFalse()
        ->and(MemoBayar::where('nomor_pembayaran', 'BYR-CASC-001')->exists())->toBeFalse()
        ->and(TransaksiPencairan::where('nomor_transaksi_bank', 'SP2D-CASC-001')->exists())->toBeFalse()
        ->and(Reminder::where('id_reminder', $reminder->id_reminder)->exists())->toBeFalse()
        ->and(NotifikasiUser::where('id_reminder', $reminder->id_reminder)->exists())->toBeFalse()
        ->and($anakRevisi->fresh()->nomor_surat_revisi)->toBeNull()
        // dana SP2D telah cair ke penyedia sehingga penghapusan arsip selesai tidak boleh mengembalikan saldo ke MAK.
        ->and((float) AnggaranMAK::findOrFail('MAK-CASCADE-01')->sisa_pagu_mak)->toBe(350000000.0);

    foreach ([
        'permohonan/surat-own.pdf',
        'memo/ketersediaan-mak.pdf',
        'memo/vp-wadir.pdf',
        'paket/dokumen-pengadaan.pdf',
        'spk/kontrak-own.pdf',
        'bast/bast-signed.pdf',
        'bast/foto-barang.jpg',
        'pembayaran/spp-own.pdf',
        'memo/bayar-ppk.pdf',
        'pencairan/sp2d-own.pdf',
    ] as $path) {
        Storage::disk('public')->assertMissing($path);
    }
});

/**
 * Memastikan penghapusan permohonan pra-SP2D oleh Admin tetap mengembalikan penuh saldo alokasi ke MAK.
 */
it('restores mak balance when admin deletes an allocated permohonan before any sp2d disbursement', function (): void {
    $userA = User::where('username', 'user_pengaju')->firstOrFail();
    $admin = User::factory()->withRole(User::ROLE_ADMIN)->create([
        'kode_unit' => $userA->kode_unit,
    ]);

    AnggaranMAK::create([
        'kode_mak' => 'MAK-CASCADE-PRE-SP2D',
        'uraian_mak' => 'Belanja Pra Pencairan',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 500000000,
        'sisa_pagu_mak' => 350000000,
        'is_locked' => false,
    ]);

    $usulanAktif = PermohonanPengadaan::create([
        'nomor_surat' => '016/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Batal Sebelum SP2D',
        'estimasi_total_pagu' => 150000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $userA->kode_unit,
        'id_user' => $userA->id_user,
        'kode_mak' => 'MAK-CASCADE-PRE-SP2D',
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $usulanAktif->nomor_surat,
        'kode_mak' => 'MAK-CASCADE-PRE-SP2D',
        'nominal_alokasi' => 150000000,
        'tanggal_alokasi' => now(),
    ]);

    $this->actingAs($admin)
        ->delete(route('permohonan.destroy', $usulanAktif->nomor_surat))
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    expect(AlokasiMAK::where('nomor_surat', $usulanAktif->nomor_surat)->exists())->toBeFalse()
        ->and((float) AnggaranMAK::findOrFail('MAK-CASCADE-PRE-SP2D')->sisa_pagu_mak)->toBe(500000000.0);
});
