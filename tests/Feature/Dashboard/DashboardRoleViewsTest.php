<?php

use App\Models\User;

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji tampilan dashboard berbasis izin RBAC untuk seluruh 9 peran operasional SIM-PBJ (DASH-01-TP s.d. DASH-09-TP).
 */

/**
 * Menguji dashboard khusus Pengusul menampilkan ringkasan usulan miliknya sendiri.
 *
 * Parameter    : Akun role `user` yang memiliki 1 permohonan pengadaan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-01-TP`
 */
test('DASH-01-TP: tampilan dashboard khusus role pengusul', function () {
    $user = makeSimPbjUser('user');
    makeSimPbjPermohonan($user, ['judul_pengadaan' => 'Laptop Laboratorium User DASH']);

    $this->actingAs($user)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Laptop Laboratorium User DASH');
});

/**
 * Menguji dashboard khusus Staf Bidang II menampilkan pintasan pemantauan baca-saja.
 *
 * Parameter    : Akun role `staff_bidang_2`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-02-TP`
 */
test('DASH-02-TP: tampilan dashboard khusus role staf bidang II', function () {
    $staff = makeSimPbjUser('staff_bidang_2');
    $pengusul = makeSimPbjUser('user');
    makeSimPbjPermohonan($pengusul, ['judul_pengadaan' => 'Usulan Masuk Bidang II']);

    $this->actingAs($staff)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('verifikasi.bidang-2'), false);
});

/**
 * Menguji dashboard khusus Perencanaan menampilkan informasi pagu MAK dan pintasan alokasi.
 *
 * Parameter    : Akun role `perencanaan` dengan 1 pos MAK aktif.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-03-TP`
 */
test('DASH-03-TP: tampilan dashboard khusus role perencanaan', function () {
    $perencanaan = makeSimPbjUser('perencanaan');
    makeSimPbjMak($perencanaan, ['kode_mak' => 'MAK-DASH-2026', 'pagu_anggaran' => 450_000_000]);

    $this->actingAs($perencanaan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('verifikasi.perencanaan'), false)
        ->assertSee('MAK');
});

/**
 * Menguji dashboard khusus Koordinator PPBJ menampilkan statistik paket dan pintasan pendaftaran paket.
 *
 * Parameter    : Akun role `ppbj`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-04-TP`
 */
test('DASH-04-TP: tampilan dashboard khusus role koordinator PPBJ', function () {
    $ppbj = makeSimPbjUser('ppbj');

    $this->actingAs($ppbj)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('paket.index'), false);
});

/**
 * Menguji dashboard khusus Pejabat Pengadaan (PP) menampilkan antrean paket penugasannya.
 *
 * Parameter    : Akun role `pp` yang ditugaskan pada paket jalur 50-200 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-05-TP`
 */
test('DASH-05-TP: tampilan dashboard khusus role pejabat pengadaan PP', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $pp = makeSimPbjUser('pp');

    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'id_user_pp' => $pp->id_user,
        'nama_paket' => 'Paket Antrean PP Dash',
        'nilai_hps' => 120_000_000,
    ]);

    $this->actingAs($pp)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee('Paket Antrean PP Dash');
});

/**
 * Menguji dashboard khusus PPK menampilkan tautan persetujuan awal usulan dan reviu dokumen pengadaan.
 *
 * Parameter    : Akun role `ppk`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-06-TP`
 */
test('DASH-06-TP: tampilan dashboard khusus role PPK', function () {
    $ppk = makeSimPbjUser('ppk');

    $this->actingAs($ppk)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('verifikasi.ppk'), false)
        ->assertSee(route('ppk.persetujuan-dokumen.index'), false);
});

/**
 * Menguji dashboard khusus Perlengkapan menampilkan tautan antrean pemeriksaan fisik dan BAST.
 *
 * Parameter    : Akun role `perlengkapan`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-07-TP`
 */
test('DASH-07-TP: tampilan dashboard khusus role perlengkapan', function () {
    $perlengkapan = makeSimPbjUser('perlengkapan');

    $this->actingAs($perlengkapan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('penerimaan.index'), false);
});

/**
 * Menguji dashboard khusus Keuangan menampilkan tautan antrean pembayaran dan pencairan SP2D.
 *
 * Parameter    : Akun role `keuangan`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-08-TP`
 */
test('DASH-08-TP: tampilan dashboard khusus role keuangan', function () {
    $keuangan = makeSimPbjUser('keuangan');

    $this->actingAs($keuangan)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('pembayaran.index'), false);
});

/**
 * Menguji dashboard khusus Administrator menampilkan statistik pengguna dan tautan persetujuan registrasi.
 *
 * Parameter    : Akun role `admin` beserta 1 pendaftar berstatus menunggu persetujuan.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=DASH-09-TP`
 */
test('DASH-09-TP: tampilan dashboard khusus role administrator sistem', function () {
    $admin = makeSimPbjUser('admin');
    makeSimPbjUser('user', [
        'status_aktif' => false,
        'status_registrasi' => User::STATUS_REGISTRASI_MENUNGGU,
    ]);

    $this->actingAs($admin)
        ->get(route('dashboard'))
        ->assertOk()
        ->assertSee(route('admin.persetujuan-registrasi.index'), false)
        ->assertSee(route('admin.users.index'), false);
});
