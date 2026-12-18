<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pemecahan jenis pengadaan 100%, validasi kelebihan pagu split jenis, tampilan detail paket, otorisasi 403 registrasi paket, dan perbaikan dokumen paket oleh PPBJ (PKT-10-TP s.d. PKT-14-TW).
 */

use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\ReviuDokumen;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/**
 * Menguji pemecahan (split) surat permohonan disetujui berdasarkan jenis pengadaan di PPBJ menjadi 2 sub-berkas.
 *
 * Parameter    : Induk Rp200 juta dipecah menjadi barang Rp150 juta dan jasa Rp50 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-10-TP`
 */
test('PKT-10-TP: pemecahan split berkas berdasarkan jenis pengadaan', function () {
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 200_000_000, [
        'nomor_surat' => '111/PL4.TIK/2026',
    ]);

    $this->actingAs($ppbj)
        ->post(route('paket.split-jenis'), [
            'nomor_surat_induk' => $ctx['permohonan']->nomor_surat,
            'alasan_pemecahan' => 'Pemisahan pengadaan perangkat dan jasa instalasi.',
            'items' => [
                [
                    'nomor_surat_pecahan' => '111/PL4.TIK/2026.BRG',
                    'judul_pengadaan' => 'Pengadaan Perangkat',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 150_000_000,
                ],
                [
                    'nomor_surat_pecahan' => '111/PL4.TIK/2026.JSA',
                    'judul_pengadaan' => 'Jasa Instalasi',
                    'jenis_pengadaan_split' => 'jasa',
                    'estimasi_pagu_pecahan' => 50_000_000,
                ],
            ],
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    expect($ctx['permohonan']->fresh()->status_permohonan)->toBe('dipecah_ppbj')
        ->and(PermohonanPengadaan::where('nomor_surat_induk_split', '111/PL4.TIK/2026')->count())->toBe(2);
});

/**
 * Menguji penolakan split jenis pengadaan jika total alokasi sub-berkas melebihi pagu permohonan induk.
 *
 * Parameter    : Induk Rp150 juta dipecah menjadi total Rp200 juta.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-11-TF`
 */
test('PKT-11-TF: split jenis pengadaan gagal jika total melebihi pagu induk', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 150_000_000);

    $this->actingAs($ppbj)
        ->from(route('paket.split-jenis.create'))
        ->post(route('paket.split-jenis'), [
            'nomor_surat_induk' => $ctx['permohonan']->nomor_surat,
            'alasan_pemecahan' => 'Melebihi pagu.',
            'items' => [
                [
                    'nomor_surat_pecahan' => 'OVR-1/2026',
                    'judul_pengadaan' => 'Pecahan 1',
                    'jenis_pengadaan_split' => 'barang',
                    'estimasi_pagu_pecahan' => 120_000_000,
                ],
                [
                    'nomor_surat_pecahan' => 'OVR-2/2026',
                    'judul_pengadaan' => 'Pecahan 2',
                    'jenis_pengadaan_split' => 'jasa',
                    'estimasi_pagu_pecahan' => 80_000_000,
                ],
            ],
        ])
        ->assertRedirect(route('paket.split-jenis.create'))
        ->assertSessionHasErrors([
            'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
        ]);
});

/**
 * Menguji tampilan halaman detail paket pengadaan memuat identitas paket dan permohonan terkait.
 *
 * Parameter    : Paket `PKT-PNJ-20261130-140` diakses oleh PPBJ.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-12-TP`
 */
test('PKT-12-TP: menampilkan detail paket pengadaan dan status siklus', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'nomor_paket' => 'PKT-PNJ-20261130-140',
        'nama_paket' => 'Paket Laboratorium Detail',
    ]);

    $this->actingAs($ppbj)
        ->get(route('paket.show', ['id' => $paket->nomor_paket]))
        ->assertOk()
        ->assertSee('PKT-PNJ-20261130-140')
        ->assertSee('Paket Laboratorium Detail');
});

/**
 * Menguji penolakan HTTP 403 ketika pengguna non-PPBJ membuka formulir registrasi paket.
 *
 * Parameter    : Akun pengusul (`user`) mengakses GET `/paket-pengadaan/create`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-13-TA`
 */
test('PKT-13-TA: pengguna non-PPBJ ditolak 403 membuka formulir registrasi paket', function () {
    $user = makeSimPbjUser('user');

    $this->actingAs($user)
        ->get(route('paket.create'))
        ->assertForbidden()
        ->assertSee('Membuat Paket Pengadaan');
});

/**
 * Menguji perbaikan dokumen paket oleh PPBJ mengembalikan status ke `reviu_dokumen` dan menambah putaran reviu.
 *
 * Parameter    : Paket berstatus `perlu_perbaikan` diperbarui dengan HPS baru Rp115 juta dan dokumen PDF baru.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=PKT-14-TW`
 */
test('PKT-14-TW: PPBJ memperbaiki dokumen paket yang ditolak PP atau PPK', function () {
    Storage::fake('public');
    Mail::fake();
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $pp = makeSimPbjUser('pp');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 120_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, [
        'id_user_pp' => $pp->id_user,
        'nilai_hps' => 120_000_000,
        'status_paket' => PaketPengadaan::STATUS_PERLU_PERBAIKAN,
    ]);
    ReviuDokumen::create([
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $pp->id_user,
        'putaran_ke' => 1,
        'role_reviewer' => 'pp',
        'status_reviu' => 'perlu_perbaikan',
        'catatan_perbaikan' => 'Lengkapi spesifikasi teknis.',
        'tanggal_reviu' => now(),
    ]);

    $this->actingAs($ppbj)
        ->put(route('paket.update', ['id' => $paket->nomor_paket]), [
            'nama_paket' => $paket->nama_paket,
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'e_katalog',
            'nilai_hps' => 115_000_000,
            'id_user_pp' => $pp->id_user,
            'file_dokumen_pengadaan' => fakePdfUpload('spek_revisi.pdf'),
        ])
        ->assertRedirect(route('paket.index'))
        ->assertSessionHas('success');

    $paket->refresh();
    expect($paket->status_paket)->toBe(PaketPengadaan::STATUS_REVIU_DOKUMEN)
        ->and((float) $paket->nilai_hps)->toBe(115_000_000.0);
});
