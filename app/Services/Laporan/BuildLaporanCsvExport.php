<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun data ekspor PDF/CSV terotorisasi RBAC dan menuliskan stream file CSV RAW
 *             berformat UTF-8 BOM + delimiter koma RFC-4180.
 */

namespace App\Services\Laporan;

use App\Models\User;

/**
 * Memproduksi struktur ekspor modul laporan serta merender konten biner CSV mentah.
 *
 * Tujuan: mengisolasi proses validasi otorisasi ekspor 403 dan penyusunan berkas CSV dari
 * penyusunan payload halaman utama laporan.
 *
 * Contoh pemanggilan:
 * `$csv = (new BuildLaporanCsvExport())->buildCsv($user, $exportData);`
 */
final class BuildLaporanCsvExport
{
    /**
     * Memvalidasi izin modul yang akan diekspor lalu mengembalikan seksi dan metadata ekspor.
     *
     * Tujuan: mencegah kebocoran data lintas bagian dengan menolak modul di luar izin aktif
     * menggunakan respons HTTP 403 sebelum membangun seksi PDF/CSV.
     *
     * @param  User  $user  Pengguna yang meminta ekspor laporan.
     * @param  array<int, string>  $activeKeys  Daftar key modul yang diizinkan untuk pengguna.
     * @param  string  $requestedModule  Nama modul target dari query filter.
     * @param  array<string, mixed>  $payload  Payload modular lengkap hasil `buildModularPayload`.
     * @return array<string, mixed> Data terstruktur siap render oleh PDF maupun CSV.
     *
     * Contoh pemanggilan:
     * `$export = $exporter->formatExportPayload($user, $activeKeys, $requested, $payload);`
     */
    public function formatExportPayload(User $user, array $activeKeys, string $requestedModule, array $payload): array
    {
        // tolak ekspor modul di luar izin aktif dengan 403 guna mencegah kebocoran data lintas bagian.
        if ($requestedModule !== '' && $requestedModule !== 'semua' && ! in_array($requestedModule, $activeKeys, true)) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk mengunduh laporan modul tersebut.');
        }

        $selectedModule = $payload['selected_module'];
        $sections = [];
        if ($selectedModule === 'semua') {
            foreach ($payload['modules'] as $mod) {
                $sections[] = $mod;
            }
        } elseif (isset($payload['modules'][$selectedModule])) {
            $sections[] = $payload['modules'][$selectedModule];
        }

        return [
            'user' => $user,
            'role_label' => $user->roleEntity?->label ?? 'Pengguna',
            'active_module_labels' => array_map(fn (array $m): string => $m['tab_label'], $payload['modules']),
            'selected_module' => $selectedModule,
            'sections' => $sections,
            'filters_applied' => $payload['filters_applied'],
            'filter_summary_text' => LaporanRowFormatter::formatFilterSummaryText($payload['filters_applied']),
        ];
    }

    /**
     * Menghasilkan konten file CSV RAW (UTF-8 BOM, delimiter koma RFC-4180, angka murni numerik).
     *
     * Tujuan: menulis stream CSV secara in-memory dengan BOM UTF-8 supaya karakter maupun
     * kolom nominal di Microsoft Excel terbaca rapi tanpa merusak tipe angka mentah.
     *
     * @param  User  $user  Pengguna pengunduh file CSV.
     * @param  array<string, mixed>  $export  Data seksi ekspor tervalidasi dari `formatExportPayload`.
     * @return array{filename: string, content: string} Nama file unik berstempel waktu dan isi CSV mentah.
     *
     * Contoh pemanggilan:
     * `$csv = $exporter->buildCsv($user, $export);`
     */
    public function buildCsv(User $user, array $export): array
    {
        $sections = $export['sections'];
        $filters = $export['filters_applied'];

        $handle = fopen('php://temp', 'r+');
        fwrite($handle, "\xEF\xBB\xBF"); // sisipkan UTF-8 BOM agar Excel Windows otomatis mengenali encoding UTF-8.

        fputcsv($handle, ['POLITEKNIK NEGERI JAKARTA - SIM-PBJ']);
        fputcsv($handle, ['DATA LAPORAN (CSV)']);
        fputcsv($handle, ['Pengguna', $user->nama, 'Peran', $export['role_label']]);
        fputcsv($handle, ['Cakupan Modul', $export['selected_module'] === 'semua' ? implode(' + ', $export['active_module_labels']) : ($sections[0]['tab_label'] ?? '-')]);
        fputcsv($handle, ['Filter Aktif', $export['filter_summary_text'], 'Waktu Unduh', now()->format('d/m/Y H:i:s')]);
        fputcsv($handle, []);

        if (count($sections) === 0) {
            fputcsv($handle, ['Keterangan']);
            fputcsv($handle, ['Belum ada modul laporan yang aktif pada hak akses akun ini.']);
        } elseif (count($sections) === 1) {
            $sec = $sections[0];
            fputcsv($handle, $sec['csv_columns']);
            foreach ($sec['csv_rows'] as $row) {
                fputcsv($handle, $row);
            }
        } else {
            foreach ($sections as $idx => $sec) {
                fputcsv($handle, ['=== SEKSI '.($idx + 1).': '.strtoupper($sec['tab_label']).' ===']);
                fputcsv($handle, ['Ringkasan KPI', ...array_map(fn (array $c): string => $c['label'].': '.$c['val'], $sec['cards'])]);
                fputcsv($handle, $sec['csv_columns']);
                if (count($sec['csv_rows']) === 0) {
                    fputcsv($handle, ['(Tidak ada data pada periode/filter terpilih)']);
                } else {
                    foreach ($sec['csv_rows'] as $row) {
                        fputcsv($handle, $row);
                    }
                }
                fputcsv($handle, []);
            }
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        $suffix = $export['selected_module'] === 'semua' ? 'Gabungan' : $export['selected_module'];
        $tahunTag = $filters['tahun'] !== '' ? $filters['tahun'] : 'SemuaTahun';
        $filename = 'Laporan_CSV_PNJ_'.$suffix.'_'.$tahunTag.'_'.now()->format('Ymd_His').'.csv';

        return [
            'filename' => $filename,
            'content' => $content,
        ];
    }
}
