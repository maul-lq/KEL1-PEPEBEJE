<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyediakan fungsi pemformatan baris, pencarian lokal, normalisasi angka CSV,
 *             ringkasan filter aktif, serta pemetaan kategori aksi log pada domain Laporan.
 */

namespace App\Services\Laporan;

/**
 * Memformat atribut baris tabel, nilai moneter CSV, teks ringkasan filter, dan kategori aktivitas.
 *
 * Tujuan: menghindari duplikasi logika pencocokan kata kunci, konversi angka bersih untuk
 * spreadsheet, dan pengelompokan jenis aksi di seluruh builder modul laporan.
 *
 * Contoh pemanggilan:
 * `$clean = LaporanRowFormatter::rawNumeric($nilai);`
 */
final class LaporanRowFormatter
{
    /**
     * Memeriksa kecocokan satu baris tabel laporan terhadap kata kunci pencarian.
     *
     * Tujuan: menyaring kolom-kolom teks utama secara case-insensitive agar pencarian bebas
     * menjangkau nomor surat, judul pengadaan, maupun kode unit tanpa kueri SQL tambahan.
     *
     * @param  array<string, mixed>  $row  Representasi satu baris data tabel laporan.
     * @param  string  $search  Kata kunci pencarian dari pengguna.
     * @return bool Bernilai true bila kata kunci kosong atau ditemukan pada kolom terindeks.
     *
     * Contoh pemanggilan:
     * `if (! LaporanRowFormatter::matchesSearch($row, $search)) { continue; }`
     */
    public static function matchesSearch(array $row, string $search): bool
    {
        if ($search === '') {
            return true;
        }
        $needle = mb_strtolower($search);
        foreach (['col1', 'col2', 'col3', 'col4', 'col5', 'nomor_surat', 'judul', 'kode_unit'] as $field) {
            if (str_contains(mb_strtolower((string) ($row[$field] ?? '')), $needle)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Menormalisasi nilai moneter menjadi angka murni bertipe int atau float untuk ekspor CSV.
     *
     * Tujuan: menghilangkan angka desimal `.00` pada nominal bulat agar spreadsheet dapat
     * langsung mengolah kolom nominal dengan fungsi SUM tanpa pembersihan format teks.
     *
     * @param  mixed  $value  Nilai nominal mentah dari database atau hasil agregasi.
     * @return int|float Nilai numerik bersih berpresisi maksimal 2 angka di belakang koma.
     *
     * Contoh pemanggilan:
     * `$cleanNumber = LaporanRowFormatter::rawNumeric($item->estimasi_total_pagu);`
     */
    public static function rawNumeric(mixed $value): int|float
    {
        $floatVal = (float) ($value ?? 0);

        // kembalikan tipe integer bila nilai tidak memiliki pecahan desimal agar output CSV lebih bersih.
        return floor($floatVal) === $floatVal ? (int) $floatVal : round($floatVal, 2);
    }

    /**
     * Merangkai ringkasan teks filter aktif untuk dicetak di header file ekspor CSV maupun PDF.
     *
     * Tujuan: memastikan setiap dokumen unduhan mencantumkan konteks filter persis seperti
     * yang diterapkan saat ekspor agar hasil audit atau pelaporan tidak ambigu.
     *
     * @param  array<string, string>  $filters  Daftar nilai filter aktif hasil normalisasi.
     * @return string Kalimat ringkasan filter dipisahkan karakter pipa (`|`).
     *
     * Contoh pemanggilan:
     * `$summary = LaporanRowFormatter::formatFilterSummaryText($payload['filters_applied']);`
     */
    public static function formatFilterSummaryText(array $filters): string
    {
        $parts = [];
        $parts[] = 'Tahun: '.($filters['tahun'] !== '' ? $filters['tahun'] : 'Semua Tahun');

        if ($filters['bulan'] !== '') {
            $bulanMap = [
                '1' => 'Januari', '2' => 'Februari', '3' => 'Maret', '4' => 'April',
                '5' => 'Mei', '6' => 'Juni', '7' => 'Juli', '8' => 'Agustus',
                '9' => 'September', '10' => 'Oktober', '11' => 'November', '12' => 'Desember',
            ];
            $parts[] = 'Bulan: '.($bulanMap[$filters['bulan']] ?? $filters['bulan']);
        }
        if ($filters['unit'] !== '') {
            $parts[] = 'Unit: '.$filters['unit'];
        }
        if ($filters['status'] !== '') {
            $parts[] = 'Status: '.$filters['status'];
        }
        if ($filters['role_filter'] !== '') {
            $parts[] = 'Role: '.$filters['role_filter'];
        }
        if ($filters['q'] !== '') {
            $parts[] = 'Cari: "'.$filters['q'].'"';
        }

        return implode(' | ', $parts);
    }

    /**
     * Mengelompokkan kode aksi audit log mentah menjadi label kategori aktivitas yang ramah dibaca.
     *
     * Tujuan: mengekstrak kata kunci dari nama aksi uppercase guna memudahkan penyaringan
     * jenis aktivitas (Pengajuan, Persetujuan, Penolakan, Anggaran, dll.) pada tab Riwayat.
     *
     * @param  string  $jenisAksi  Kode aksi yang tersimpan pada kolom `jenis_aksi` di tabel audit_log.
     * @return string Label kategori aktivitas terstandar.
     *
     * Contoh pemanggilan:
     * `$kategori = LaporanRowFormatter::resolveJenisAktivitas($log->jenis_aksi);`
     */
    public static function resolveJenisAktivitas(string $jenisAksi): string
    {
        $upper = strtoupper($jenisAksi);
        if (str_contains($upper, 'AJUKAN') || str_contains($upper, 'PERMOHONAN')) {
            return 'Pengajuan';
        }
        if (str_contains($upper, '_PP') || str_contains($upper, 'REVIEW_KELENGKAPAN_PP') || str_contains($upper, 'NEGOSIASI')) {
            return 'Pengadaan Langsung (PP)';
        }
        if (str_contains($upper, 'ACC') || str_contains($upper, 'SETUJU') || str_contains($upper, 'VERIFIKASI') || str_contains($upper, 'TELAAH')) {
            return 'Persetujuan';
        }
        if (str_contains($upper, 'TOLAK')) {
            return 'Penolakan';
        }
        if (str_contains($upper, 'REVISI')) {
            return 'Revisi';
        }
        if (str_contains($upper, 'MAK') || str_contains($upper, 'ANGGARAN')) {
            return 'Anggaran';
        }
        if (str_contains($upper, 'KONTRAK') || str_contains($upper, 'SPK') || str_contains($upper, 'BELANJA')) {
            return 'Kontrak';
        }
        if (str_contains($upper, 'BAST') || str_contains($upper, 'PENERIMAAN')) {
            return 'Penerimaan';
        }
        if (str_contains($upper, 'CAIR') || str_contains($upper, 'BAYAR') || str_contains($upper, 'SP2D')) {
            return 'Pembayaran';
        }

        return 'Sistem';
    }
}
