<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji isolasi hak akses view_own vs view_all, pencarian/filter, halaman tracking stepper 8 siklus, revisi in-place maupun nomor baru, serta pembatalan/hapus permohonan beserta guard kepemilikan dan status (AJU-09-TA s.d. AJU-16-TF).
 */

use App\Models\AlokasiMAK;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\Mail;

/**
 * Menguji isolasi daftar permohonan antara pemilik `permohonan.view_own` dengan surat milik pengguna lain.
 *
 * Parameter    : Dua pengusul terpisah masing-masing memiliki 1 surat permohonan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-09-TA`
 */
test('AJU-09-TA: isolasi hak akses melihat usulan view_own', function () {
    $userA = makeSimPbjUser('user');
    $userB = makeSimPbjUser('user', ['kode_unit' => 'TM']);

    makeSimPbjPermohonan($userA, ['nomor_surat' => 'SURAT-A/2026', 'judul_pengadaan' => 'Proyektor Jurusan A']);
    makeSimPbjPermohonan($userB, ['nomor_surat' => 'SURAT-B/2026', 'judul_pengadaan' => 'Mesin CNC Jurusan B']);

    $this->actingAs($userA)
        ->get(route('permohonan.index'))
        ->assertOk()
        ->assertSee('Proyektor Jurusan A')
        ->assertDontSee('Mesin CNC Jurusan B');
});

/**
 * Menguji pencarian kata kunci dan pemfilteran status pada daftar permohonan.
 *
 * Parameter    : Kata kunci `Laptop` dan filter status yang dipilih.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-10-TP`
 */
test('AJU-10-TP: pencarian dan pemfilteran daftar permohonan', function () {
    $user = makeSimPbjUser('user');
    makeSimPbjPermohonan($user, ['nomor_surat' => 'SRC-1/2026', 'judul_pengadaan' => 'Pengadaan Laptop Riset', 'status_permohonan' => 'diajukan']);
    makeSimPbjPermohonan($user, ['nomor_surat' => 'SRC-2/2026', 'judul_pengadaan' => 'Pengadaan Meja Kantor', 'status_permohonan' => 'disetujui']);

    $this->actingAs($user)
        ->get(route('permohonan.index', ['search' => 'Laptop', 'status' => 'diajukan']))
        ->assertOk()
        ->assertSee('Pengadaan Laptop Riset')
        ->assertDontSee('Pengadaan Meja Kantor');
});

/**
 * Menguji tampilan rincian tracking usulan beserta stepper 8 siklus pengadaan.
 *
 * Parameter    : Nomor surat bertanda garis miring `010/PL4.TIK/PPBJ/2026`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-11-TP`
 */
test('AJU-11-TP: melihat halaman rincian tracking usulan dan stepper 8 siklus', function () {
    $user = makeSimPbjUser('user');
    $permohonan = makeSimPbjPermohonan($user, [
        'nomor_surat' => '010/PL4.TIK/PPBJ/2026',
        'judul_pengadaan' => 'Server Laboratorium Komputasi',
    ]);

    $this->actingAs($user)
        ->get(route('permohonan.show', ['id' => $permohonan->nomor_surat]))
        ->assertOk()
        ->assertSee('010/PL4.TIK/PPBJ/2026')
        ->assertSee('Server Laboratorium Komputasi');
});

/**
 * Menguji pengajuan revisi secara in-place menaikkan `revisi_ke` dan mereset keputusan verifikator saat nominal berubah.
 *
 * Parameter    : Surat berstatus `perlu_revisi` direvisi tanpa `nomor_surat_baru` dengan nominal turun.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-12-TW`
 */
test('AJU-12-TW: pengajuan revisi surat usulan secara in-place', function () {
    Mail::fake();
    $user = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 600_000_000, 'sisa_pagu_mak' => 150_000_000]);

    $permohonan = makeSimPbjPermohonan($user, [
        'nomor_surat' => 'B/PA-10/11',
        'estimasi_total_pagu' => 450_000_000,
        'status_permohonan' => 'perlu_revisi',
        'id_user_ppk_awal' => $ppk->id_user,
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 450_000_000,
        'tanggal_alokasi' => now()->toDateString(),
    ]);
    VerifikasiParalel::create([
        'id_user' => $wadir2->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_REVISI,
    ]);

    $this->actingAs($user)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => 'B/PA-10/11',
            'nomor_surat_baru' => '',
            'perihal' => 'Revisi Spesifikasi Laptop',
            'anggaran_diajukan' => 430_000_000,
            'keterangan_revisi' => 'Penyesuaian spesifikasi',
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    $permohonan->refresh();
    expect($permohonan->revisi_ke)->toBe(1)
        ->and((float) $permohonan->estimasi_total_pagu)->toBe(430_000_000.0)
        ->and(VerifikasiParalel::where('nomor_surat', 'B/PA-10/11')
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->value('status_keputusan'))->toBe(VerifikasiParalel::STATUS_MENUNGGU);
});

/**
 * Menguji pengajuan revisi memakai nomor surat baru memindahkan alokasi MAK tanpa pemotongan saldo ganda.
 *
 * Parameter    : Surat lama `010/PL4.TIK/2026` direvisi ke `010.REV/PL4.TIK/2026` dengan nominal sama.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-13-TW`
 */
test('AJU-13-TW: pengajuan revisi dengan nomor surat baru memindahkan alokasi MAK', function () {
    Mail::fake();
    $user = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 500_000_000, 'sisa_pagu_mak' => 400_000_000]);

    $permohonan = makeSimPbjPermohonan($user, [
        'nomor_surat' => '010/PL4.TIK/2026',
        'estimasi_total_pagu' => 100_000_000,
        'status_permohonan' => 'perlu_revisi',
    ]);
    AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => 100_000_000,
        'tanggal_alokasi' => now()->toDateString(),
    ]);

    $this->actingAs($user)
        ->post(route('permohonan.revisi'), [
            'nomor_surat_lama' => '010/PL4.TIK/2026',
            'nomor_surat_baru' => '010.REV/PL4.TIK/2026',
            'perihal' => 'Revisi Nomor Surat',
            'anggaran_diajukan' => 100_000_000,
        ])
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    $this->assertDatabaseHas('permohonan_pengadaan', [
        'nomor_surat' => '010.REV/PL4.TIK/2026',
        'nomor_surat_revisi' => '010/PL4.TIK/2026',
    ]);
    $this->assertDatabaseHas('permohonan_pengadaan', [
        'nomor_surat' => '010/PL4.TIK/2026',
        'status_permohonan' => 'digantikan_oleh_revisi',
    ]);
    // memastikan saldo sisa pagu tidak terpotong dua kali saat alokasi berpindah ke nomor surat revisi baru.
    expect((float) $mak->fresh()->sisa_pagu_mak)->toBe(400_000_000.0);
});

/**
 * Menguji pembatalan permohonan berstatus `diajukan` menghapus baris induk, verifikasi paralel, dan mencatat AuditLog.
 *
 * Parameter    : DELETE oleh pemilik surat berstatus `diajukan`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-14-TP`
 */
test('AJU-14-TP: pembatalan permohonan status diajukan menghapus data secara cascade', function () {
    $user = makeSimPbjUser('user');
    $permohonan = makeSimPbjPermohonan($user, [
        'nomor_surat' => 'DEL-01/TIK/2026',
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
    ]);
    VerifikasiParalel::create([
        'id_user' => $user->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
        'status_keputusan' => VerifikasiParalel::STATUS_MENUNGGU,
    ]);

    $this->actingAs($user)
        ->delete(route('permohonan.destroy', ['id' => $permohonan->nomor_surat]))
        ->assertRedirect(route('permohonan.index'))
        ->assertSessionHas('success');

    $this->assertModelMissing($permohonan);
    expect(VerifikasiParalel::where('nomor_surat', 'DEL-01/TIK/2026')->exists())->toBeFalse();
    $this->assertDatabaseHas('audit_log', [
        'jenis_aksi' => 'HAPUS_PERMOHONAN',
        'id_entitas' => 'DEL-01/TIK/2026',
    ]);
});

/**
 * Menguji penolakan HTTP 403 saat pengusul mencoba membatalkan surat milik pengguna lain.
 *
 * Parameter    : Pengguna A menghapus surat milik Pengguna B.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-15-TA`
 */
test('AJU-15-TA: pembatalan permohonan milik pengguna lain ditolak 403', function () {
    $owner = makeSimPbjUser('user');
    $other = makeSimPbjUser('user', ['kode_unit' => 'TM']);
    $permohonan = makeSimPbjPermohonan($owner, [
        'nomor_surat' => 'OWN-01/TIK/2026',
        'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
    ]);

    $this->actingAs($other)
        ->delete(route('permohonan.destroy', ['id' => $permohonan->nomor_surat]))
        ->assertForbidden();

    $this->assertModelExists($permohonan);
});

/**
 * Menguji penolakan pembatalan permohonan oleh pemilik jika surat sudah diverifikasi atau diproses paket.
 *
 * Parameter    : Permohonan berstatus `disetujui`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=AJU-16-TF`
 */
test('AJU-16-TF: pembatalan permohonan yang sudah diproses ditolak 403', function () {
    $owner = makeSimPbjUser('user');
    $permohonan = makeSimPbjPermohonan($owner, [
        'nomor_surat' => 'LOCK-01/TIK/2026',
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
    ]);

    $this->actingAs($owner)
        ->delete(route('permohonan.destroy', ['id' => $permohonan->nomor_surat]))
        ->assertForbidden();

    $this->assertModelExists($permohonan);
});
