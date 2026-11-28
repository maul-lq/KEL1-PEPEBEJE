<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji keputusan Wakil Direktur II (validasi alasan, penolakan permanen + pemulihan saldo MAK, dan permintaan revisi).
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\NotifikasiUser;
use App\Models\Permission;
use App\Models\PermohonanPengadaan;
use App\Models\Role;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan penolakan/revisi Wadir II tanpa catatan ditolak di server dengan pesan validasi jelas
 * serta menjaga pilihan radio yang dikirimkan pengguna tetap terpilih.
 */
it('renders wadir 2 missing rejection reason validation message and preserves selected radio decision', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-TIK-2026-012',
        'uraian_mak' => 'Belanja Peralatan Jaringan Lab',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 150000000,
        'sisa_pagu_mak' => 65000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '012/PL4.TIK/PPBJ/2026',
        'perihal' => 'Pengadaan Peralatan Jaringan Lab',
        'judul_pengadaan' => 'Pengadaan Peralatan Jaringan Lab',
        'anggaran_diajukan' => 85000000,
        'estimasi_total_pagu' => 85000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => 'MAK-TIK-2026-012',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $expectedError = 'Catatan alasan penolakan/revisi wajib diisi saat Wadir 2 menolak atau meminta revisi usulan.';

    $this->actingAs($wadir)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => '',
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHasErrors([
            'catatan_alasan' => $expectedError,
        ]);

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK);
    $this->assertDatabaseMissing('audit_log', [
        'nama_entitas' => 'permohonan_pengadaan',
        'id_entitas' => $permohonan->nomor_surat,
        'jenis_aksi' => 'WADIR2_TOLAK_USULAN',
    ]);

    $this->actingAs($wadir)
        ->followingRedirects()
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => '',
        ])
        ->assertSee($expectedError)
        ->assertSee('data-initial-keputusan="ditolak"', false)
        ->assertDontSee(':required="isMandatory"', false);
});

/**
 * Memastikan keputusan tolak Wadir II bersifat permanen: memulihkan saldo MAK, memblokir revisi pengusul,
 * serta mengirim notifikasi ke pengusul, Perencanaan, dan PPK terpilih berdasarkan izin RBAC.
 */
it('stores wadir 2 rejection, restores mak balance, blocks applicant revision, and notifies rbac-permitted actors', function (): void {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();

    $makViewOnlyRole = Role::create([
        'nama_role' => 'lihat_anggaran_saja',
        'label' => 'Pemantau Anggaran Saja',
    ]);
    $makViewOnlyRole->permissions()->attach(
        Permission::where('nama_permission', 'anggaran.mak_view')->value('id')
    );
    $makViewerOnly = User::factory()->withRole($makViewOnlyRole->nama_role)->create([
        'kode_unit' => $pengaju->kode_unit,
    ]);

    AnggaranMAK::create([
        'kode_mak' => 'MAK-TIK-2026-013',
        'uraian_mak' => 'Belanja Perangkat Audio Ruang Rapat',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 100000000,
        'sisa_pagu_mak' => 40000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '013/PL4.TIK/PPBJ/2026',
        'perihal' => 'Pengadaan Perangkat Audio Ruang Rapat',
        'judul_pengadaan' => 'Pengadaan Perangkat Audio Ruang Rapat',
        'anggaran_diajukan' => 60000000,
        'estimasi_total_pagu' => 60000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => 'MAK-TIK-2026-013',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => 'MAK-TIK-2026-013',
        'nominal_alokasi' => 60000000,
        'tanggal_alokasi' => now(),
    ]);

    $alasanPenolakan = 'Usulan belum menjadi prioritas strategis semester ini.';

    $this->actingAs($wadir)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'ditolak',
            'catatan_alasan' => $alasanPenolakan,
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('success');

    $freshPermohonan = $permohonan->fresh();
    expect($freshPermohonan->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DITOLAK)
        ->and($freshPermohonan->alasan_revisi)->toBe($alasanPenolakan);

    expect((float) AnggaranMAK::findOrFail('MAK-TIK-2026-013')->sisa_pagu_mak)->toBe(100000000.0);
    $this->assertDatabaseMissing('alokasi_mak', [
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => 'MAK-TIK-2026-013',
    ]);

    $this->assertDatabaseHas('audit_log', [
        'id_user' => $wadir->id_user,
        'jenis_aksi' => 'PULIHKAN_MAK_TOLAK_WADIR2',
        'nama_entitas' => 'anggaran_mak',
        'id_entitas' => 'MAK-TIK-2026-013',
    ]);

    $this->assertDatabaseHas('audit_log', [
        'id_user' => $wadir->id_user,
        'jenis_aksi' => 'WADIR2_TOLAK_USULAN',
        'nama_entitas' => 'permohonan_pengadaan',
        'id_entitas' => $permohonan->nomor_surat,
        'nilai_baru' => 'ditolak',
    ]);

    expect(
        NotifikasiUser::where('id_user', $pengaju->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Ditolak Wadir 2: {$permohonan->nomor_surat}%")
                ->where('pesan_alert', 'not like', '%ajukan revisi%'))
            ->exists()
    )->toBeTrue();

    expect(
        NotifikasiUser::where('id_user', $perencanaan->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Usulan Ditolak Wadir 2 (Anggaran Dipulihkan): {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    expect(
        NotifikasiUser::where('id_user', $makViewerOnly->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%{$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeFalse();

    expect(
        NotifikasiUser::where('id_user', $ppk1->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Ditolak Wadir 2: {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    expect(
        NotifikasiUser::where('id_user', $ppk2->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%{$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeFalse();

    $this->actingAs($pengaju)
        ->get(route('permohonan.show', $permohonan->nomor_surat))
        ->assertSee('Usulan Permohonan Ditolak')
        ->assertSee($alasanPenolakan)
        ->assertDontSee('Kirimkan Dokumen Revisi');

    $this->actingAs($pengaju)
        ->from(route('permohonan.index'))
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $permohonan->nomor_surat,
            'nomor_surat_baru' => $permohonan->nomor_surat,
            'perihal' => 'Percobaan Revisi Surat Ditolak',
            'tujuan_pengadaan_ringkas' => 'Percobaan revisi ilegal',
            'anggaran_diajukan' => 60000000,
            'keterangan_revisi' => 'Coba paksa revisi',
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('error', 'Usulan permohonan yang telah ditolak tidak dapat diajukan revisi.');

    expect($permohonan->fresh()->status_permohonan)->toBe(PermohonanPengadaan::STATUS_DITOLAK)
        ->and((int) $permohonan->fresh()->revisi_ke)->toBe(0);
});

/**
 * Memastikan permintaan revisi Wadir II mengembalikan status ke `perlu_revisi` dan pengajuan ulang
 * mengarah ke Perencanaan sambil mengirim notifikasi pemantauan pasif ke Staf Bidang 2.
 */
it('processes wadir 2 revision request and resubmission to perencanaan with staff bidang 2 monitoring notification', function (): void {
    Storage::fake('public');

    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $staffB2 = User::where('username', 'staff_b2')->firstOrFail();
    $wadir = User::where('username', 'wadir2')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => '521211.REV.2026',
        'uraian_mak' => 'Belanja Peralatan Laboratorium TIK',
        'sumber_dana' => 'PNBP',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 300000000,
        'sisa_pagu_mak' => 210000000,
        'is_locked' => false,
    ]);

    $permohonan = PermohonanPengadaan::create([
        'nomor_surat' => '014/PL4.TIK/2026',
        'perihal' => 'Pengadaan Workstation Praktikum',
        'judul_pengadaan' => 'Pengadaan Workstation Praktikum',
        'tujuan_pengadaan_ringkas' => 'Pembaruan komputer praktikum mahasiswa',
        'anggaran_diajukan' => 90000000,
        'estimasi_total_pagu' => 90000000,
        'status' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_permohonan' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        'status_anggaran' => 'tersedia',
        'kode_mak' => '521211.REV.2026',
        'id_user_ppk_awal' => $ppk1->id_user,
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => '521211.REV.2026',
        'nominal_alokasi' => 90000000,
        'tanggal_alokasi' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $perencanaan->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => 'disetujui',
        'tanggal_keputusan' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $ppk1->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PPK,
        'status_keputusan' => 'disetujui',
        'nomor_memo' => 'MEMO-PPK/2026/014',
        'tanggal_keputusan' => now(),
    ]);

    $catatanRevisi = 'Mohon lengkapi spesifikasi teknis dan perbandingan harga pasar.';

    $this->actingAs($wadir)
        ->from(route('verifikasi.wadir-2'))
        ->post(route('verifikasi.wadir-2.keputusan'), [
            'nomor_surat' => $permohonan->nomor_surat,
            'keputusan' => 'revisi',
            'catatan_alasan' => $catatanRevisi,
        ])
        ->assertRedirect(route('verifikasi.wadir-2'))
        ->assertSessionHas('success');

    expect($permohonan->fresh()->status_permohonan)->toBe('perlu_revisi')
        ->and($permohonan->fresh()->alasan_revisi)->toBe($catatanRevisi);

    $this->assertDatabaseHas('audit_log', [
        'id_user' => $wadir->id_user,
        'jenis_aksi' => 'WADIR2_MINTA_REVISI',
        'nama_entitas' => 'permohonan_pengadaan',
        'id_entitas' => $permohonan->nomor_surat,
        'nilai_baru' => 'perlu_revisi',
    ]);

    expect(
        NotifikasiUser::where('id_user', $pengaju->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Diminta Revisi Wadir 2: {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    $this->actingAs($pengaju)
        ->get(route('permohonan.index'))
        ->assertSee('Ajukan Revisi')
        ->assertSee($catatanRevisi);

    $fileKakPerbaikan = UploadedFile::fake()->create('kak_perbaikan.pdf', 320, 'application/pdf');

    $this->actingAs($pengaju)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => $permohonan->nomor_surat,
            'nomor_surat_baru' => $permohonan->nomor_surat,
            'perihal' => 'Pengadaan Workstation Praktikum',
            'tujuan_pengadaan_ringkas' => 'Pembaruan komputer praktikum mahasiswa',
            'anggaran_diajukan' => 90000000,
            'keterangan_revisi' => 'Spesifikasi teknis telah dilengkapi.',
            'dokumen_lampiran' => [$fileKakPerbaikan],
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    $revisiUpdated = $permohonan->fresh();
    expect($revisiUpdated->status_permohonan)->toBe(PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN)
        ->and((int) $revisiUpdated->revisi_ke)->toBe(1);

    expect(
        VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->value('status_keputusan')
    )->toBe('menunggu');

    expect(
        VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->value('status_keputusan')
    )->toBe('menunggu');

    expect(
        VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->value('status_keputusan')
    )->toBe('disetujui');

    expect(
        NotifikasiUser::where('id_user', $perencanaan->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Revisi Usulan Pengadaan (Pasca-Anggaran): {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();

    expect(
        NotifikasiUser::where('id_user', $staffB2->id_user)
            ->whereHas('reminder', fn ($q) => $q->where('judul_alert', 'like', "%Pemantauan Revisi Usulan Pengadaan: {$permohonan->nomor_surat}%"))
            ->exists()
    )->toBeTrue();
});
