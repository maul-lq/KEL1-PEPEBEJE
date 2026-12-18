<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menyediakan helper pembuatan entitas alur pengadaan SIM-PBJ (MAK, permohonan, alokasi, verifikasi paralel, paket, kontrak, BAST, pembayaran, dan reminder) untuk menjaga berkas tes tetap ringkas.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VerifikasiParalel;
use Illuminate\Http\UploadedFile;

/**
 * Membuat berkas PDF valid sintetis berheader %PDF untuk keperluan unggah form uji.
 *
 * Tujuan: memastikan validasi MIME server (`mimes:pdf`) lolos tanpa menulis berkas statis ke repo.
 *
 * @param  string  $filename  Nama berkas PDF yang disimulasikan.
 * @param  int  $kilobytes  Perkiraan ukuran berkas dalam KB.
 * @return UploadedFile Instans berkas unggahan palsu siap dikirim ke endpoint.
 *
 * Contoh pemanggilan:
 * `$pdf = fakePdfUpload('memo.pdf');`
 */
function fakePdfUpload(string $filename = 'dokumen.pdf', int $kilobytes = 120): UploadedFile
{
    $header = "%PDF-1.4\n% SIM-PBJ test document\n";
    $paddingSize = max(0, ($kilobytes * 1024) - strlen($header));

    return UploadedFile::fake()->createWithContent(
        $filename,
        $header.str_repeat('0', $paddingSize)
    );
}

/**
 * Membuat rekening Anggaran MAK DIPA aktif untuk skenario alokasi dan pagu.
 *
 * Tujuan: menyediakan pos anggaran siap pakai dengan saldo awal utuh dan status tidak terkunci.
 *
 * @param  User  $creator  Akun bagian perencanaan pemilik pos anggaran.
 * @param  array<string, mixed>  $overrides  Atribut penyesuaian (kode_mak, pagu_anggaran, dll.).
 * @return AnggaranMAK Rekening MAK tersimpan.
 *
 * Contoh pemanggilan:
 * `$mak = makeSimPbjMak($perencanaan, ['pagu_anggaran' => 500_000_000]);`
 */
function makeSimPbjMak(User $creator, array $overrides = []): AnggaranMAK
{
    $pagu = (float) ($overrides['pagu_anggaran'] ?? 500_000_000);

    return AnggaranMAK::create(array_merge([
        'kode_mak' => 'MAK-TIK-2026-'.random_int(100, 999),
        'uraian_mak' => 'Belanja Modal Peralatan Laboratorium',
        'pagu_anggaran' => $pagu,
        'sisa_pagu_mak' => $overrides['sisa_pagu_mak'] ?? $pagu,
        'sumber_dana' => 'APBN',
        'tahun_anggaran' => '2026',
        'is_locked' => false,
        'id_user' => $creator->id_user,
        'tanggal_penetapan' => now()->toDateString(),
    ], $overrides));
}

/**
 * Membuat satu permohonan pengadaan uji beserta opsi penugasan PPK awal.
 *
 * Tujuan: menyederhanakan persiapan skenario verifikasi, revisi, split, dan pembuatan paket.
 *
 * @param  User  $pengusul  Akun pemilik permohonan.
 * @param  array<string, mixed>  $overrides  Atribut penimpa (nomor_surat, status_permohonan, dll.).
 * @return PermohonanPengadaan Instans permohonan tersimpan.
 *
 * Contoh pemanggilan:
 * `$permohonan = makeSimPbjPermohonan($user, ['estimasi_total_pagu' => 120_000_000]);`
 */
function makeSimPbjPermohonan(User $pengusul, array $overrides = []): PermohonanPengadaan
{
    return PermohonanPengadaan::create(array_merge([
        'nomor_surat' => '001/PNJ/TIK/'.random_int(1000, 9999),
        'judul_pengadaan' => 'Pengadaan Komputer Laboratorium TIK',
        'tujuan_pengadaan_ringkas' => 'Pembaruan perangkat praktikum mahasiswa.',
        'estimasi_total_pagu' => 100_000_000,
        'status_permohonan' => 'cek_mak_perencanaan',
        'status_anggaran' => 'pending',
        'revisi_ke' => 0,
        'tanggal_pengajuan' => now()->toDateString(),
        'id_user' => $pengusul->id_user,
    ], $overrides));
}

/**
 * Menyiapkan permohonan yang telah dialokasikan MAK dan disetujui paralel Wadir II serta PPK.
 *
 * Tujuan: memangkas setup berulang pada pengujian Paket, Kontrak, Penerimaan, dan Pembayaran
 * agar fokus tetap pada perilaku tahap yang sedang diuji.
 *
 * @param  User  $pengusul  Akun pemohon.
 * @param  User  $perencanaan  Akun bagian perencanaan pengalokasi MAK.
 * @param  User  $wadir2  Akun Wakil Direktur II.
 * @param  User  $ppk  Akun PPK terpilih.
 * @param  float  $nominal  Nominal usulan dan alokasi MAK.
 * @param  array<string, mixed>  $overrides  Atribut tambahan permohonan.
 * @return array{permohonan: PermohonanPengadaan, mak: AnggaranMAK, alokasi: AlokasiMAK}
 *
 * Contoh pemanggilan:
 * `$ctx = makeApprovedPermohonanWithMak($user, $perencanaan, $wadir2, $ppk, 120_000_000);`
 */
function makeApprovedPermohonanWithMak(
    User $pengusul,
    User $perencanaan,
    User $wadir2,
    User $ppk,
    float $nominal = 120_000_000,
    array $overrides = [],
): array {
    $mak = makeSimPbjMak($perencanaan, [
        'pagu_anggaran' => max($nominal, 500_000_000),
        'sisa_pagu_mak' => max(0, max($nominal, 500_000_000) - $nominal),
    ]);

    $permohonan = makeSimPbjPermohonan($pengusul, array_merge([
        'estimasi_total_pagu' => $nominal,
        'status_permohonan' => 'disetujui',
        'status_anggaran' => 'tersedia',
        'id_user_ppk_awal' => $ppk->id_user,
    ], $overrides));

    $alokasi = AlokasiMAK::create([
        'nomor_surat' => $permohonan->nomor_surat,
        'kode_mak' => $mak->kode_mak,
        'nominal_alokasi' => $nominal,
        'tanggal_alokasi' => now()->toDateString(),
    ]);

    // mencatat dua baris persetujuan paralel agar guard dual-approval pada modul hilir terpenuhi.
    VerifikasiParalel::create([
        'id_user' => $wadir2->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'nomor_memo' => 'MEMO/W2/'.random_int(100, 999),
        'file_memo' => 'memo/wadir2-uji.pdf',
        'tanggal_keputusan' => now(),
    ]);

    VerifikasiParalel::create([
        'id_user' => $ppk->id_user,
        'nomor_surat' => $permohonan->nomor_surat,
        'role_verifikator' => VerifikasiParalel::ROLE_PPK,
        'status_keputusan' => VerifikasiParalel::STATUS_DISETUJUI,
        'nomor_memo' => 'MEMO/PPK/'.random_int(100, 999),
        'file_memo' => 'memo/ppk-uji.pdf',
        'tanggal_keputusan' => now(),
    ]);

    return compact('permohonan', 'mak', 'alokasi');
}

/**
 * Membuat entitas vendor minimal untuk skenario perikatan SPK atau belanja langsung.
 *
 * Tujuan: menyediakan rekanan sah tanpa kolom usang NPWP/NIB sesuai aturan penyederhanaan vendor.
 *
 * @param  string  $namaVendor  Nama badan usaha atau toko rekanan.
 * @return Vendor Instans vendor tersimpan.
 *
 * Contoh pemanggilan:
 * `$vendor = makeSimPbjVendor('PT Teknologi Edukasi');`
 */
function makeSimPbjVendor(string $namaVendor = 'PT Mitra Teknologi PNJ'): Vendor
{
    return Vendor::create([
        'nama_vendor' => $namaVendor,
        'file_dokumen_legalitas' => 'vendor/legalitas-uji.pdf',
    ]);
}

/**
 * Membuat paket pengadaan dengan penugasan PPBJ, PPK, dan opsional PP.
 *
 * Tujuan: mempercepat pembuatan prasyarat pada tes Kontrak, Penerimaan, dan Pembayaran.
 *
 * @param  PermohonanPengadaan  $permohonan  Permohonan induk berstatus disetujui.
 * @param  User  $ppbj  Akun Koordinator PPBJ pembuat paket.
 * @param  User  $ppk  Akun PPK penanggung jawab paket.
 * @param  array<string, mixed>  $overrides  Atribut tambahan paket.
 * @return PaketPengadaan Instans paket tersimpan.
 *
 * Contoh pemanggilan:
 * `$paket = makeSimPbjPaket($permohonan, $ppbj, $ppk, ['nilai_hps' => 120_000_000]);`
 */
function makeSimPbjPaket(PermohonanPengadaan $permohonan, User $ppbj, User $ppk, array $overrides = []): PaketPengadaan
{
    $hps = (float) ($overrides['nilai_hps'] ?? $permohonan->estimasi_total_pagu);
    $jalur = $overrides['jalur_routing'] ?? ($hps <= 50_000_000
        ? 'langsung_sd_50jt'
        : ($hps <= 200_000_000 ? 'pp_50jt_sd_200jt' : 'ppk_diatas_200jt'));

    return PaketPengadaan::create(array_merge([
        'nomor_paket' => 'PKT-2026-'.random_int(1000, 9999),
        'nama_paket' => 'Paket '.$permohonan->judul_pengadaan,
        'jenis_pengadaan' => PaketPengadaan::JENIS_BARANG,
        'platform_pengadaan' => 'inaproc',
        'mekanisme_pengadaan' => $hps <= 50_000_000 ? PaketPengadaan::METODE_BELANJA_LANGSUNG : PaketPengadaan::METODE_NON_TENDER,
        'jalur_routing' => $jalur,
        'nilai_hps' => $hps,
        'file_dokumen_pengadaan' => 'paket/dokumen-uji.pdf',
        'status_paket' => PaketPengadaan::STATUS_REVIU_DOKUMEN,
        'nomor_surat' => $permohonan->nomor_surat,
        'tanggal_registrasi_paket' => now()->toDateString(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_ppk' => $ppk->id_user,
    ], $overrides));
}

/**
 * Membuat kontrak/SPK aktif untuk paket pengadaan bernilai di atas Rp50 juta.
 *
 * Tujuan: menyiapkan basis data perikatan untuk skenario pencarian kontrak, penerimaan, dan pembayaran.
 *
 * @param  PaketPengadaan  $paket  Paket pengadaan terkait.
 * @param  User  $ppbj  Akun PPBJ pengunggah dokumen perikatan.
 * @param  array<string, mixed>  $overrides  Atribut tambahan kontrak SPK.
 * @return KontrakSPK Instans kontrak tersimpan.
 *
 * Contoh pemanggilan:
 * `$spk = makeSimPbjKontrak($paket, $ppbj, ['nilai_kontrak' => 115_000_000]);`
 */
function makeSimPbjKontrak(PaketPengadaan $paket, User $ppbj, array $overrides = []): KontrakSPK
{
    return KontrakSPK::create(array_merge([
        'nomor_spk' => 'SPK/2026/'.random_int(1000, 9999),
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $ppbj->id_user,
        'tipe_dokumen' => KontrakSPK::DOKUMEN_SPK,
        'sifat_kontrak' => KontrakSPK::TIPE_SEKALI_SELESAI,
        'status_spk' => 'terbit',
        'tanggal_spk' => now()->toDateString(),
        'tanggal_mulai' => now()->toDateString(),
        'tanggal_selesai' => now()->addDays(30)->toDateString(),
        'jadwal_pengiriman' => now()->addDays(14)->toDateString(),
        'nilai_kontrak' => (float) $paket->nilai_hps,
        'file_spk' => 'kontrak/spk-uji.pdf',
    ], $overrides));
}

/**
 * Membuat catatan penerimaan barang/BAST sah agar paket siap masuk tahap pembayaran.
 *
 * Tujuan: menghilangkan pengulangan pembuatan BAST bertanda tangan HMAC pada pengujian modul pembayaran.
 *
 * @param  PaketPengadaan  $paket  Paket pengadaan terkait.
 * @param  User  $perlengkapan  Akun petugas perlengkapan pemeriksa.
 * @param  array<string, mixed>  $overrides  Atribut tambahan penerimaan barang.
 * @return PenerimaanBarang Instans penerimaan tersimpan.
 *
 * Contoh pemanggilan:
 * `$bast = makeSimPbjBast($paket, $perlengkapan);`
 */
function makeSimPbjBast(PaketPengadaan $paket, User $perlengkapan, array $overrides = []): PenerimaanBarang
{
    $nomorBast = $overrides['nomor_bast'] ?? 'BAST/2026/'.random_int(1000, 9999);
    $waktuInspeksi = $overrides['waktu_selesai_inspeksi'] ?? now()->format('Y-m-d H:i:s');

    $record = PenerimaanBarang::create(array_merge([
        'nomor_bast' => $nomorBast,
        'nomor_paket' => $paket->nomor_paket,
        'id_user' => $perlengkapan->id_user,
        'tanggal_penerimaan' => now()->toDateString(),
        'status_fisik' => PenerimaanBarang::STATUS_TERIMA,
        'kategori_belanja' => PenerimaanBarang::KATEGORI_BELANJA_BARANG,
        'file_bast_signed' => 'penerimaan/bast-uji.pdf',
        'catatan_pemeriksaan' => 'Barang sesuai spesifikasi dan jumlah lengkap.',
        'waktu_selesai_inspeksi' => $waktuInspeksi,
    ], $overrides));

    if ($record->status_fisik === PenerimaanBarang::STATUS_TERIMA && empty($overrides['ttd_digital_bast'])) {
        $record->update([
            'ttd_digital_bast' => $record->computeSignatureToken(),
        ]);
    }

    return $record->fresh();
}

/**
 * Membuat pengajuan pembayaran dasar untuk keperluan pengujian Memo Bayar, SPP, dan SP2D.
 *
 * Tujuan: mempersingkat setup baris pembayaran tanpa melewati controller pengajuan pada tiap tes hilir.
 *
 * @param  PaketPengadaan  $paket  Paket pengadaan terkait.
 * @param  User  $ppbj  Akun pengaju pembayaran.
 * @param  array<string, mixed>  $overrides  Atribut tambahan pembayaran.
 * @return Pembayaran Instans pembayaran tersimpan.
 *
 * Contoh pemanggilan:
 * `$bayar = makeSimPbjPembayaran($paket, $ppbj, ['nominal_pengajuan' => 110_000_000]);`
 */
function makeSimPbjPembayaran(PaketPengadaan $paket, User $ppbj, array $overrides = []): Pembayaran
{
    return Pembayaran::create(array_merge([
        'nomor_pembayaran' => 'PAY/2026/'.random_int(1000, 9999),
        'nomor_paket' => $paket->nomor_paket,
        'id_user_pengaju' => $ppbj->id_user,
        'tahap_termin' => 'Termin 1 / Lunas',
        'nominal_pengajuan' => (float) ($paket->nominal_harga_akhir ?? $paket->nilai_hps),
        'tanggal_pengajuan' => now()->toDateString(),
        'jatuh_tempo' => now()->addDays(14)->toDateString(),
        'status_pembayaran' => Pembayaran::STATUS_PENGAJUAN,
        'file_dokumen_penunjang' => 'pembayaran/penunjang-uji.pdf',
        'nomor_kwitansi' => 'KW/'.random_int(100, 999),
        'file_kwitansi' => 'pembayaran/kwitansi-uji.pdf',
        'nomor_invoice' => 'INV/'.random_int(100, 999),
        'file_invoice' => 'pembayaran/invoice-uji.pdf',
    ], $overrides));
}
