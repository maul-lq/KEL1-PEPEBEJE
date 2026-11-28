<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload ringkasan terpadu lintas modul ('semua') beserta daftar descriptor tab
 *             untuk switcher sub-modul laporan di antarmuka pengguna.
 */

namespace App\Services\Laporan;

use App\Models\User;

/**
 * Menggabungkan kartu KPI dan ikhtisar tabel dari beberapa modul laporan aktif pengguna.
 *
 * Tujuan: memberi pengguna dengan multi-izin sebuah ikhtisar gabungan sekaligus descriptor filter
 * bagi switcher tab di frontend.
 *
 * Contoh pemanggilan:
 * `$semua = $summary->buildSemua($modules, $user);`
 */
final class BuildSemuaModulSummary
{
    /**
     * Membangun descriptor tab ringkas untuk switcher header Ringkasan dan Tabel di frontend.
     *
     * Tujuan: menyediakan daftar tab terstandar beserta konfigurasi filter masing-masing agar
     * komponen Alpine di frontend bisa mengganti kontrol filter secara dinamis.
     *
     * @param  array<string, array<string, mixed>>  $modules  Peta data modul aktif terindeks key modul.
     * @param  bool  $hasMultiple  Penanda apakah tab gabungan harus ditambahkan di posisi awal.
     * @param  array<string, mixed>|null  $semuaView  Payload ringkasan gabungan jika modul aktif >= 2.
     * @return array<int, array<string, mixed>> Daftar descriptor tab siap serialisasi JSON.
     *
     * Contoh pemanggilan:
     * `$tabs = $summary->buildTabs($modules, $hasMultiple, $semuaView);`
     */
    public function buildTabs(array $modules, bool $hasMultiple, ?array $semuaView): array
    {
        $tabs = [];
        if ($hasMultiple && $semuaView !== null) {
            $tabs[] = [
                'key' => 'semua',
                'label' => 'Semua Modul ('.count($modules).')',
                'count' => count($semuaView['rows']),
                'filters' => $semuaView['filters'],
            ];
        }

        foreach ($modules as $mod) {
            $tabs[] = [
                'key' => $mod['key'],
                'label' => $mod['tab_label'],
                'count' => count($mod['rows']),
                'filters' => $mod['filters'],
            ];
        }

        return $tabs;
    }

    /**
     * Membangun tampilan ringkasan terpadu saat tab 'Semua Modul' dipilih (untuk Role Gabungan).
     *
     * Tujuan: menggabungkan KPI utama tiap modul dan 15 baris teratas masing-masing ke satu
     * tabel ikhtisar supaya pimpinan atau pemegang multi-peran tidak perlu berpindah tab satu per satu.
     *
     * @param  array<string, array<string, mixed>>  $modules  Kumpulan payload modul yang aktif.
     * @param  User  $user  Pengguna pemilik sesi laporan.
     * @return array<string, mixed> Payload tampilan terpadu untuk tab 'semua'.
     *
     * Contoh pemanggilan:
     * `$semua = $summary->buildSemua($modules, $user);`
     */
    public function buildSemua(array $modules, User $user): array
    {
        $combinedCards = [];
        $combinedRows = [];
        $usesTahun = false;
        $usesBulan = false;
        $unitMode = 'none';

        foreach ($modules as $mod) {
            $primaryCard = $mod['cards'][0] ?? null;
            if ($primaryCard !== null) {
                $combinedCards[] = [
                    'label' => $mod['tab_label'].' — '.$primaryCard['label'],
                    'val' => $primaryCard['val'],
                    'icon' => $primaryCard['icon'] ?? 'chart-pie',
                    'sub' => ($mod['cards'][1]['label'] ?? 'Total Data').': '.($mod['cards'][1]['val'] ?? count($mod['rows'])),
                ];
            }

            if ($mod['filters']['tahun']) {
                $usesTahun = true;
            }
            if ($mod['filters']['bulan']) {
                $usesBulan = true;
            }
            // menaikkan mode filter unit ke 'all' jika salah satu modul mendukung pilihan seluruh unit.
            if ($mod['filters']['unit'] === 'all') {
                $unitMode = 'all';
            } elseif ($mod['filters']['unit'] === 'locked_own' && $unitMode === 'none') {
                $unitMode = 'locked_own';
            }

            // batasi 15 baris per modul pada mode gabungan agar payload tabel ikhtisar tetap ringan.
            foreach (array_slice($mod['rows'], 0, 15) as $r) {
                $combinedRows[] = [
                    'no' => count($combinedRows) + 1,
                    'col1' => $mod['tab_label'],
                    'col2' => ($r['col1'] ?? '-').' — '.($r['col2'] ?? '-'),
                    'col3' => $r['col3'] ?? '-',
                    'col4' => $r['col4'] ?? '-',
                    'col5' => $r['col5'] ?? '-',
                    'link' => $r['link'] ?? null,
                    'nomor_surat' => $r['nomor_surat'] ?? '',
                    'judul' => $r['judul'] ?? '',
                    'kode_unit' => $r['kode_unit'] ?? '',
                    'modul' => $mod['tab_label'],
                ];
            }
        }

        return [
            'key' => 'semua',
            'tab_label' => 'Semua Modul',
            'description' => 'Gabungan seluruh modul laporan sesuai hak akses akun Anda.',
            'ringkasan_title' => 'Ringkasan Terpadu ('.count($modules).' Modul Aktif)',
            'table_title' => 'Ikhtisar Data Lintas Modul Aktif ('.$user->nama.')',
            'filters' => [
                'tahun' => $usesTahun,
                'bulan' => $usesBulan,
                'unit' => $unitMode,
                'status_label' => null,
                'status_options' => [],
                'has_role_filter' => in_array('administrasi_rbac', array_keys($modules), true),
            ],
            'cards' => $combinedCards,
            'columns' => ['No.', 'Modul', 'Referensi & Uraian Utama', 'Keterangan / Tanggal', 'Nilai / Atribut', 'Status / Ringkas'],
            'rows' => $combinedRows,
            'csv_columns' => [],
            'csv_rows' => [],
        ];
    }
}
