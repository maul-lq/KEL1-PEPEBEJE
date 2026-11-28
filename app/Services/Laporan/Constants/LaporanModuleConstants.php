<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Konstanta dan daftar opsi standar untuk seluruh modul laporan keuangan dan
 *             monitoring pengadaan berbasis RBAC pada SIM-PBJ.
 */

namespace App\Services\Laporan\Constants;

use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;

/**
 * Menyimpan konstanta urutan modul, payload kosong baku, serta opsi filter status laporan.
 *
 * Tujuan: memusatkan definisi statis modul laporan agar builder masing-masing modul maupun
 * komponen UI menerima struktur kunci dan pilihan status yang seragam.
 *
 * Contoh pemanggilan:
 * `$order = LaporanModuleConstants::MODULE_ORDER;`
 */
final class LaporanModuleConstants
{
    /**
     * Urutan kanonik 10 modul laporan independen berbasis kelompok izin RBAC.
     *
     * @var array<int, string>
     */
    public const MODULE_ORDER = [
        'administrasi_rbac',
        'rekapitulasi_dipa',
        'permohonan_sendiri',
        'verifikasi_usulan',
        'anggaran_mak',
        'pengadaan_ppbj',
        'penugasan_pp',
        'komitmen_ppk',
        'penerimaan_bmn',
        'pembayaran_sp2d',
    ];

    /**
     * Menghasilkan payload kosong aman ketika pengguna belum memiliki modul laporan aktif.
     *
     * Tujuan: mempertahankan struktur kunci standar supaya template Blade maupun komponen Alpine
     * tidak mengalami error akses properti saat daftar izin laporan kosong.
     *
     * @return array<string, mixed> Struktur payload modul kosong.
     *
     * Contoh pemanggilan:
     * `$empty = LaporanModuleConstants::emptyModulePayload();`
     */
    public static function emptyModulePayload(): array
    {
        return [
            'key' => 'kosong',
            'tab_label' => 'Belum Ada Modul Laporan',
            'description' => 'Akun Anda belum memiliki hak akses modul laporan aktif.',
            'ringkasan_title' => 'Ringkasan Laporan (Belum Ada Modul Aktif)',
            'table_title' => 'Data Laporan Tidak Tersedia untuk Izin Saat Ini',
            'filters' => [
                'tahun' => false,
                'bulan' => false,
                'unit' => 'none',
                'status_label' => null,
                'status_options' => [],
                'has_role_filter' => false,
            ],
            'cards' => [],
            'columns' => ['No.', 'Referensi', 'Uraian', 'Tanggal', 'Nilai', 'Status'],
            'rows' => [],
            'csv_columns' => ['Keterangan'],
            'csv_rows' => [['Tidak ada izin modul laporan aktif pada role ini.']],
        ];
    }

    /**
     * Menyediakan daftar opsi filter status usulan permohonan untuk dropdown frontend.
     *
     * Tujuan: memisahkan daftar opsi terpusat agar modul unit sendiri dan modul verifikasi
     * menampilkan label status yang konsisten.
     *
     * @return array<int, array{value: string, label: string}> Daftar pasangan nilai dan label opsi.
     *
     * Contoh pemanggilan:
     * `$options = LaporanModuleConstants::permohonanStatusOptions();`
     */
    public static function permohonanStatusOptions(): array
    {
        return [
            ['value' => PermohonanPengadaan::STATUS_DIAJUKAN, 'label' => 'Diajukan'],
            ['value' => PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2, 'label' => 'Usulan Masuk (Menunggu Pemrosesan)'],
            ['value' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN, 'label' => 'Cek Pos Anggaran Perencanaan'],
            ['value' => PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK, 'label' => 'Menunggu Persetujuan Wadir 2 / PPK'],
            ['value' => PermohonanPengadaan::STATUS_DISETUJUI, 'label' => 'Disetujui'],
            ['value' => PermohonanPengadaan::STATUS_DIPROSES_PPBJ, 'label' => 'Diproses Unit Pengadaan'],
            ['value' => 'revisi', 'label' => 'Perlu Revisi'],
            ['value' => PermohonanPengadaan::STATUS_DITOLAK, 'label' => 'Ditolak'],
            ['value' => PermohonanPengadaan::STATUS_SELESAI, 'label' => 'Selesai'],
        ];
    }

    /**
     * Menyediakan daftar opsi filter status paket pengadaan untuk dropdown frontend.
     *
     * Tujuan: menyeragamkan opsi status paket pada modul PPBJ, Pejabat Pengadaan, dan PPK.
     *
     * @return array<int, array{value: string, label: string}> Daftar opsi status paket pengadaan.
     *
     * Contoh pemanggilan:
     * `$options = LaporanModuleConstants::paketStatusOptions();`
     */
    public static function paketStatusOptions(): array
    {
        return [
            ['value' => PaketPengadaan::STATUS_TERDAFTAR, 'label' => 'Terdaftar'],
            ['value' => PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI, 'label' => 'Belanja Langsung Selesai'],
            ['value' => PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK, 'label' => 'Menunggu Persetujuan PPK'],
            ['value' => PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP, 'label' => 'Disetujui PPK (Siap Belanja)'],
            ['value' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ, 'label' => 'Siap Unggah Dokumen Kontrak'],
            ['value' => PaketPengadaan::STATUS_SPK_TERBIT, 'label' => 'Kontrak Terbit'],
            ['value' => PaketPengadaan::STATUS_SELESAI, 'label' => 'Selesai'],
        ];
    }
}
