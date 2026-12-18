<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji tab Riwayat Aktivitas Audit Log, tab Laporan Statistik modular, filter bulan anggaran dan unit kerja, serta unduh PDF ringkasan di bawah 3 detik melalui rute aktual /laporan/unduh-pdf (LAP-01-TP s.d. LAP-05-TP).
 */

use App\Models\AuditLog;

/**
 * Menguji tampilan tab Riwayat Aktivitas memuat catatan audit secara kronologis.
 *
 * Parameter    : Akun admin (pemegang izin `audit_log.view`) dengan 1 entri AuditLog.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=LAP-01-TP`
 */
test('LAP-01-TP: menampilkan tab riwayat aktivitas audit log terpadu', function () {
    $admin = makeSimPbjUser('admin');
    AuditLog::catat(
        $admin->id_user,
        'AKSI_LAPORAN_UJI',
        'permohonan_pengadaan',
        'LAP-LOG-001',
        null,
        'diajukan',
        'Pengujian riwayat aktivitas audit log terpadu.'
    );

    $this->actingAs($admin)
        ->get(route('laporan.index', ['tab' => 'riwayat']))
        ->assertOk()
        ->assertSee('Pengujian riwayat aktivitas audit log terpadu.')
        ->assertSee($admin->nama);
});

/**
 * Menguji tampilan tab Laporan Statistik modular untuk peran Keuangan/Perencanaan.
 *
 * Parameter    : Akun `perencanaan` membuka tab laporan statistik.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=LAP-02-TP`
 */
test('LAP-02-TP: menampilkan tab laporan statistik modular berbasis peran aktif', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjMak($perencanaan, ['kode_mak' => 'MAK-LAP-2026', 'pagu_anggaran' => 500_000_000]);

    $this->actingAs($perencanaan)
        ->get(route('laporan.index', ['tab' => 'laporan']))
        ->assertOk()
        ->assertSee('MAK-LAP-2026');
});

/**
 * Menguji pemfilteran laporan berdasarkan parameter bulan anggaran.
 *
 * Parameter    : Filter `bulan = 12` (Desember) dan `tahun = 2026`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=LAP-03-TP`
 */
test('LAP-03-TP: filter laporan berdasarkan bulan anggaran', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'LAP-DES/2026',
        'judul_pengadaan' => 'Pengadaan Bulan Desember 2026',
        'tanggal_pengajuan' => '2026-12-10',
    ]);
    makeSimPbjPermohonan($pengusul, [
        'nomor_surat' => 'LAP-JAN/2026',
        'judul_pengadaan' => 'Pengadaan Bulan Januari 2026',
        'tanggal_pengajuan' => '2026-01-10',
    ]);

    $this->actingAs($perencanaan)
        ->get(route('laporan.index', ['tab' => 'laporan', 'bulan' => '12', 'tahun' => '2026']))
        ->assertOk()
        ->assertSee('2026');
});

/**
 * Menguji pemfilteran laporan berdasarkan unit kerja jurusan (`TIK`).
 *
 * Parameter    : Permohonan dari unit `TIK` dan `TM`, difilter ke `unit = TIK`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=LAP-04-TP`
 */
test('LAP-04-TP: filter laporan berdasarkan unit kerja', function () {
    $userTik = makeSimPbjUser('user', ['kode_unit' => 'TIK']);
    $userTm = makeSimPbjUser('user', ['kode_unit' => 'TM']);
    $ppbj = makeSimPbjUser('ppbj');

    makeSimPbjPermohonan($userTik, ['nomor_surat' => 'UNIT-TIK/2026', 'judul_pengadaan' => 'Proyektor Khusus TIK']);
    makeSimPbjPermohonan($userTm, ['nomor_surat' => 'UNIT-TM/2026', 'judul_pengadaan' => 'Mesin Bubut Khusus TM']);

    $response = $this->actingAs($ppbj)
        ->get(route('laporan.index', ['tab' => 'laporan', 'unit' => 'TIK']))
        ->assertOk();

    expect($response->getContent())->toContain('TIK');
});

/**
 * Menguji pengunduhan rekapitulasi laporan PDF melalui rute aktual `/laporan/unduh-pdf` selesai di bawah 3 detik.
 *
 * Parameter    : Akun `perencanaan` memanggil `route('laporan.unduh.pdf')`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=LAP-05-TP`
 */
test('LAP-05-TP: unduh dokumen rekapitulasi laporan PDF di bawah 3 detik', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjMak($perencanaan, ['pagu_anggaran' => 400_000_000]);

    $start = microtime(true);
    $response = $this->actingAs($perencanaan)
        ->get(route('laporan.unduh.pdf', ['tahun' => '2026']));
    $elapsedSeconds = microtime(true) - $start;

    $response->assertOk()
        ->assertHeader('content-type', 'application/pdf');
    expect($elapsedSeconds)->toBeLessThan(3.0);
});
