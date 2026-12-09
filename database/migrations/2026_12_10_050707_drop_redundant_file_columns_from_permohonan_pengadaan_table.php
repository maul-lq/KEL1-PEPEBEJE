<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Memigrasikan berkas nyata dari kolom lawas `file_permohonan`, `file_kak`, dan
 *             `file_spesifikasi_teknis` ke kolom JSON tunggal `dokumen_lampiran`, lalu menghapus
 *             ketiga kolom redundan tersebut dari tabel `permohonan_pengadaan`.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi Penghapusan Kolom Berkas Redundan pada Tabel Permohonan Pengadaan
 *
 * Menjadikan kolom JSON `dokumen_lampiran` sebagai satu-satunya sumber kebenaran unggahan
 * lampiran permohonan (maksimal 5 berkas) serta menghapus kolom berkas tunggal terdahulu
 * tanpa menghilangkan berkas fisik yang sudah tersimpan pada data eksisting.
 *
 * Contoh pemanggilan:
 * `php artisan migrate --path=database/migrations/2026_12_10_050707_drop_redundant_file_columns_from_permohonan_pengadaan_table.php`
 */
return new class extends Migration
{
    /**
     * Memindahkan path berkas nyata dari tiga kolom lawas ke `dokumen_lampiran` lalu menghapus ketiganya.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->up();`
     */
    public function up(): void
    {
        if (! Schema::hasTable('permohonan_pengadaan')) {
            return;
        }

        $hasFilePermohonan = Schema::hasColumn('permohonan_pengadaan', 'file_permohonan');
        $hasFileKak = Schema::hasColumn('permohonan_pengadaan', 'file_kak');
        $hasFileSpek = Schema::hasColumn('permohonan_pengadaan', 'file_spesifikasi_teknis');
        $hasDokumenLampiran = Schema::hasColumn('permohonan_pengadaan', 'dokumen_lampiran');

        if ($hasDokumenLampiran && ($hasFilePermohonan || $hasFileKak || $hasFileSpek)) {
            $selectColumns = array_values(array_filter([
                'nomor_surat',
                'dokumen_lampiran',
                $hasFilePermohonan ? 'file_permohonan' : null,
                $hasFileKak ? 'file_kak' : null,
                $hasFileSpek ? 'file_spesifikasi_teknis' : null,
            ]));

            // menyalin path berkas nyata dari kolom lama ke dokumen_lampiran sebelum kolom dihapus agar arsip terdahulu tidak hilang.
            DB::table('permohonan_pengadaan')
                ->select($selectColumns)
                ->orderBy('nomor_surat')
                ->chunk(200, function ($rows) use ($hasFilePermohonan, $hasFileKak, $hasFileSpek): void {
                    foreach ($rows as $row) {
                        $rawDocs = is_string($row->dokumen_lampiran)
                            ? json_decode($row->dokumen_lampiran, true)
                            : $row->dokumen_lampiran;

                        $docs = [];
                        $existingPaths = [];

                        if (is_array($rawDocs)) {
                            foreach ($rawDocs as $doc) {
                                if (! is_array($doc)) {
                                    continue;
                                }

                                $path = trim((string) ($doc['path'] ?? ''));
                                // menyaring placeholder dummy lama supaya daftar lampiran hanya memuat berkas unggahan asli.
                                if ($path === '' || $path === 'permohonan/dummy.pdf' || in_array($path, $existingPaths, true)) {
                                    continue;
                                }

                                $docs[] = $doc;
                                $existingPaths[] = $path;
                            }
                        }

                        $legacyPaths = array_filter([
                            $hasFilePermohonan ? ($row->file_permohonan ?? null) : null,
                            $hasFileKak ? ($row->file_kak ?? null) : null,
                            $hasFileSpek ? ($row->file_spesifikasi_teknis ?? null) : null,
                        ]);

                        $changed = count($docs) !== (is_array($rawDocs) ? count($rawDocs) : 0);

                        foreach ($legacyPaths as $legacyPath) {
                            $path = trim((string) $legacyPath);
                            if ($path === '' || $path === 'permohonan/dummy.pdf' || in_array($path, $existingPaths, true)) {
                                continue;
                            }

                            $fileName = basename($path);
                            $ext = strtoupper(pathinfo($path, PATHINFO_EXTENSION) ?: 'PDF');

                            $docs[] = [
                                'name' => $fileName,
                                'path' => $path,
                                'url' => asset('storage/'.$path),
                                'type' => $ext,
                                'size' => 'Berkas',
                                'label' => $fileName,
                            ];
                            $existingPaths[] = $path;
                            $changed = true;
                        }

                        if ($changed) {
                            DB::table('permohonan_pengadaan')
                                ->where('nomor_surat', $row->nomor_surat)
                                ->update(['dokumen_lampiran' => json_encode($docs, JSON_UNESCAPED_SLASHES)]);
                        }
                    }
                });
        }

        Schema::table('permohonan_pengadaan', function (Blueprint $table) use ($hasFilePermohonan, $hasFileKak, $hasFileSpek): void {
            // hanya menyertakan kolom yang masih ada agar migrasi tetap idempoten di semua lingkungan.
            $columnsToDrop = array_values(array_filter([
                $hasFilePermohonan ? 'file_permohonan' : null,
                $hasFileKak ? 'file_kak' : null,
                $hasFileSpek ? 'file_spesifikasi_teknis' : null,
            ]));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Memulihkan kembali kolom `file_permohonan`, `file_kak`, dan `file_spesifikasi_teknis` secara aman di PostgreSQL.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->down();`
     */
    public function down(): void
    {
        if (! Schema::hasTable('permohonan_pengadaan')) {
            return;
        }

        // menambahkan kolom secara nullable lebih dulu agar PostgreSQL tidak gagal saat tabel sudah berisi baris data.
        Schema::table('permohonan_pengadaan', function (Blueprint $table): void {
            if (! Schema::hasColumn('permohonan_pengadaan', 'file_permohonan')) {
                $table->string('file_permohonan', 255)->nullable()->after('tujuan_pengadaan_ringkas');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'file_kak')) {
                $table->string('file_kak', 255)->nullable()->after('file_permohonan');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'file_spesifikasi_teknis')) {
                $table->string('file_spesifikasi_teknis', 255)->nullable()->after('file_kak');
            }
        });

        if (Schema::hasColumn('permohonan_pengadaan', 'dokumen_lampiran')) {
            DB::table('permohonan_pengadaan')
                ->select(['nomor_surat', 'dokumen_lampiran'])
                ->orderBy('nomor_surat')
                ->chunk(200, function ($rows): void {
                    foreach ($rows as $row) {
                        $docs = is_string($row->dokumen_lampiran)
                            ? json_decode($row->dokumen_lampiran, true)
                            : $row->dokumen_lampiran;

                        $docs = is_array($docs) ? array_values($docs) : [];

                        DB::table('permohonan_pengadaan')
                            ->where('nomor_surat', $row->nomor_surat)
                            ->update([
                                'file_permohonan' => ($docs[0]['path'] ?? null) ?: 'permohonan/dummy.pdf',
                                'file_kak' => $docs[1]['path'] ?? null,
                                'file_spesifikasi_teknis' => $docs[2]['path'] ?? null,
                            ]);
                    }
                });
        }

        // mengisi nilai fallback pada baris tersisa yang masih NULL sebelum mengaktifkan kembali constraint NOT NULL di PostgreSQL.
        DB::table('permohonan_pengadaan')
            ->whereNull('file_permohonan')
            ->update(['file_permohonan' => 'permohonan/dummy.pdf']);

        Schema::table('permohonan_pengadaan', function (Blueprint $table): void {
            $table->string('file_permohonan', 255)->nullable(false)->change();
        });
    }
};
