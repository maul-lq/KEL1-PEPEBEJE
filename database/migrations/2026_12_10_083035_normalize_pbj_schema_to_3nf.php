<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menormalisasi skema database SIM-PBJ ke bentuk 1NF, 2NF, dan 3NF murni serta menegakkan integritas relasi 1:1 dan FK fisik di PostgreSQL.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi Normalisasi Skema SIM-PBJ ke 1NF → 2NF → 3NF
 *
 * Memecah kolom JSON multi-nilai (`permohonan_pengadaan.dokumen_lampiran` dan `reminder.target_permissions`)
 * menjadi tabel relasional atomik, mengetatkan `users.kode_unit` menjadi `NOT NULL`, menghapus kolom redundan
 * 3NF dan salinan lintas-tabel pada `permohonan_pengadaan`, serta menegakkan constraint `UNIQUE` 1:1 dan FK fisik.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Tidak mengembalikan nilai.
 *
 * Contoh pemanggilan:
 * `php artisan migrate`
 */
return new class extends Migration
{
    /**
     * Menerapkan normalisasi 1NF/3NF, migrasi data eksisting tanpa kehilangan arsip, dan penguatan constraint FK/UNIQUE.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `php artisan migrate`
     */
    public function up(): void
    {
        // 1. Membuat tabel anak 1NF untuk lampiran berkas permohonan (maksimal 5 file per surat).
        if (! Schema::hasTable('permohonan_dokumen')) {
            Schema::create('permohonan_dokumen', function (Blueprint $table) {
                $table->id('id_dokumen');
                $table->string('nomor_surat', 100);
                $table->string('file_path', 255);
                $table->string('original_name', 255);
                $table->string('mime_type', 100)->nullable();
                $table->unsignedBigInteger('file_size')->nullable();
                $table->unsignedSmallInteger('urutan')->default(1);
                $table->timestamps();

                $table->foreign('nomor_surat')
                    ->references('nomor_surat')
                    ->on('permohonan_pengadaan')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');

                $table->index(['nomor_surat', 'urutan']);
            });
        }

        // memindahkan seluruh entri JSON dokumen_lampiran eksisting ke baris atomik permohonan_dokumen sebelum kolom JSON dihapus.
        if (Schema::hasColumn('permohonan_pengadaan', 'dokumen_lampiran')) {
            $now = now();
            DB::table('permohonan_pengadaan')
                ->whereNotNull('dokumen_lampiran')
                ->orderBy('nomor_surat')
                ->chunk(100, function ($rows) use ($now): void {
                    foreach ($rows as $row) {
                        $decoded = is_string($row->dokumen_lampiran)
                            ? json_decode($row->dokumen_lampiran, true)
                            : $row->dokumen_lampiran;

                        if (! is_array($decoded)) {
                            continue;
                        }

                        $urutan = 1;
                        foreach ($decoded as $doc) {
                            $path = is_string($doc) ? $doc : ($doc['path'] ?? null);
                            if (empty($path) || ! is_string($path)) {
                                continue;
                            }

                            $originalName = is_array($doc)
                                ? (string) ($doc['original_name'] ?? $doc['name'] ?? basename($path))
                                : basename($path);

                            $rawSize = is_array($doc) ? ($doc['size_bytes'] ?? $doc['size'] ?? null) : null;
                            $fileSize = is_numeric($rawSize) ? (int) $rawSize : null;

                            DB::table('permohonan_dokumen')->insert([
                                'nomor_surat' => $row->nomor_surat,
                                'file_path' => $path,
                                'original_name' => $originalName,
                                'mime_type' => is_array($doc) ? ($doc['mime'] ?? $doc['type'] ?? null) : null,
                                'file_size' => $fileSize,
                                'urutan' => $urutan++,
                                'created_at' => $row->created_at ?? $now,
                                'updated_at' => $row->updated_at ?? $now,
                            ]);
                        }
                    }
                });
        }

        // 2. Membuat tabel pivot M:N 1NF untuk target permission pengingat (menggantikan kolom JSON reminder.target_permissions).
        if (! Schema::hasTable('reminder_target_permissions')) {
            Schema::create('reminder_target_permissions', function (Blueprint $table) {
                $table->unsignedBigInteger('id_reminder');
                $table->unsignedBigInteger('id_permission');
                $table->timestamps();

                $table->primary(['id_reminder', 'id_permission']);
                $table->foreign('id_reminder')
                    ->references('id_reminder')
                    ->on('reminder')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');
                $table->foreign('id_permission')
                    ->references('id')
                    ->on('permissions')
                    ->onUpdate('cascade')
                    ->onDelete('cascade');
            });
        }

        if (Schema::hasColumn('reminder', 'target_permissions')) {
            $permissionMap = DB::table('permissions')->pluck('id', 'nama_permission')->all();
            $now = now();

            DB::table('reminder')
                ->whereNotNull('target_permissions')
                ->orderBy('id_reminder')
                ->chunk(100, function ($rows) use ($permissionMap, $now): void {
                    foreach ($rows as $row) {
                        $slugs = is_string($row->target_permissions)
                            ? json_decode($row->target_permissions, true)
                            : $row->target_permissions;

                        if (! is_array($slugs)) {
                            continue;
                        }

                        $inserted = [];
                        foreach ($slugs as $slug) {
                            if (! is_string($slug) || ! isset($permissionMap[$slug])) {
                                continue;
                            }

                            $permissionId = (int) $permissionMap[$slug];
                            if (isset($inserted[$permissionId])) {
                                continue;
                            }

                            $inserted[$permissionId] = true;
                            DB::table('reminder_target_permissions')->insertOrIgnore([
                                'id_reminder' => $row->id_reminder,
                                'id_permission' => $permissionId,
                                'created_at' => $row->created_at ?? $now,
                                'updated_at' => $row->updated_at ?? $now,
                            ]);
                        }
                    }
                });
        }

        // 3. Mengetatkan users.kode_unit menjadi NOT NULL (Mandatory One ||) dengan ON DELETE NO ACTION.
        $defaultUnitCode = DB::table('units')->orderBy('kode_unit')->value('kode_unit');
        if (empty($defaultUnitCode) && DB::table('users')->whereNull('kode_unit')->orWhere('kode_unit', '')->exists()) {
            $defaultUnitCode = 'PST';
            DB::table('units')->insert([
                'kode_unit' => $defaultUnitCode,
                'nama_unit' => 'Pusat Komputer & TI (Administrator)',
                'jenis_unit' => 'unit',
                'created_at' => now(),
                'updated_at' => now(),
            ]);
        }

        if (! empty($defaultUnitCode)) {
            DB::table('users')
                ->whereNull('kode_unit')
                ->orWhere('kode_unit', '')
                ->update(['kode_unit' => $defaultUnitCode]);
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['kode_unit']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('kode_unit', 20)->nullable(false)->change();
            $table->foreign('kode_unit')
                ->references('kode_unit')
                ->on('units')
                ->onUpdate('cascade')
                ->onDelete('no action');
        });

        // 4. Menyelamatkan data kode_mak dan memo Perencanaan yang mungkin belum tersalin ke alokasi_mak / verifikasi_paralel sebelum kolom dihapus.
        if (Schema::hasColumn('permohonan_pengadaan', 'kode_mak')) {
            $now = now();
            $rowsWithMak = DB::table('permohonan_pengadaan')
                ->whereNotNull('kode_mak')
                ->where('kode_mak', '!=', '')
                ->get(['nomor_surat', 'kode_mak', 'estimasi_total_pagu', 'created_at', 'updated_at']);

            foreach ($rowsWithMak as $row) {
                $existsAlokasi = DB::table('alokasi_mak')
                    ->where('nomor_surat', $row->nomor_surat)
                    ->exists();

                if (! $existsAlokasi) {
                    DB::table('alokasi_mak')->insert([
                        'nomor_surat' => $row->nomor_surat,
                        'kode_mak' => $row->kode_mak,
                        'nominal_alokasi' => $row->estimasi_total_pagu ?? 0,
                        'tanggal_alokasi' => $row->updated_at ?? $row->created_at ?? $now,
                        'created_at' => $row->created_at ?? $now,
                        'updated_at' => $row->updated_at ?? $now,
                    ]);
                }
            }
        }

        if (Schema::hasColumn('permohonan_pengadaan', 'nomor_memo_ketersediaan_mak')) {
            $now = now();
            $rowsWithMemo = DB::table('permohonan_pengadaan')
                ->where(function ($q): void {
                    $q->whereNotNull('nomor_memo_ketersediaan_mak')
                        ->orWhereNotNull('file_memo_ketersediaan_mak')
                        ->orWhereNotNull('catatan_memo_ketersediaan_mak');
                })
                ->get([
                    'nomor_surat',
                    'id_user',
                    'nomor_memo_ketersediaan_mak',
                    'file_memo_ketersediaan_mak',
                    'catatan_memo_ketersediaan_mak',
                    'created_at',
                    'updated_at',
                ]);

            foreach ($rowsWithMemo as $row) {
                $verif = DB::table('verifikasi_paralel')
                    ->where('nomor_surat', $row->nomor_surat)
                    ->where('role_verifikator', 'PERENCANAAN')
                    ->first();

                if ($verif) {
                    DB::table('verifikasi_paralel')
                        ->where('id', $verif->id)
                        ->update([
                            'nomor_memo' => $verif->nomor_memo ?: $row->nomor_memo_ketersediaan_mak,
                            'file_memo' => $verif->file_memo ?: $row->file_memo_ketersediaan_mak,
                            'catatan_alasan' => $verif->catatan_alasan ?: $row->catatan_memo_ketersediaan_mak,
                            'updated_at' => $now,
                        ]);
                } else {
                    DB::table('verifikasi_paralel')->insert([
                        'id_user' => $row->id_user,
                        'nomor_surat' => $row->nomor_surat,
                        'role_verifikator' => 'PERENCANAAN',
                        'status_keputusan' => 'disetujui',
                        'nomor_memo' => $row->nomor_memo_ketersediaan_mak,
                        'file_memo' => $row->file_memo_ketersediaan_mak,
                        'catatan_alasan' => $row->catatan_memo_ketersediaan_mak,
                        'tanggal_keputusan' => $row->updated_at ?? $now,
                        'created_at' => $row->created_at ?? $now,
                        'updated_at' => $row->updated_at ?? $now,
                    ]);
                }
            }
        }

        // menghapus FK dan 6 kolom redundan / pelanggaran 1NF-3NF dari permohonan_pengadaan.
        Schema::table('permohonan_pengadaan', function (Blueprint $table) {
            if (Schema::hasColumn('permohonan_pengadaan', 'kode_unit')) {
                $table->dropForeign(['kode_unit']);
            }
            if (Schema::hasColumn('permohonan_pengadaan', 'kode_mak')) {
                $table->dropForeign(['kode_mak']);
            }
        });

        $dropPermohonanCols = array_values(array_filter([
            'kode_unit',
            'kode_mak',
            'dokumen_lampiran',
            'nomor_memo_ketersediaan_mak',
            'catatan_memo_ketersediaan_mak',
            'file_memo_ketersediaan_mak',
        ], fn (string $col): bool => Schema::hasColumn('permohonan_pengadaan', $col)));

        if (! empty($dropPermohonanCols)) {
            Schema::table('permohonan_pengadaan', function (Blueprint $table) use ($dropPermohonanCols) {
                $table->dropColumn($dropPermohonanCols);
            });
        }

        // 5. Menegakkan integritas fisik 1:1 (UNIQUE) pada kontrak_spk.nomor_paket dan transaksi_pencairan.nomor_pembayaran.
        Schema::table('kontrak_spk', function (Blueprint $table) {
            $table->unique('nomor_paket');
        });

        Schema::table('transaksi_pencairan', function (Blueprint $table) {
            $table->unique('nomor_pembayaran');
        });

        // 6. Membersihkan referensi yatim lalu menegakkan FK fisik reminder.nomor_pembayaran & reminder.parent_reminder_id serta menghapus kolom JSON target_permissions.
        DB::table('reminder')
            ->whereNotNull('nomor_pembayaran')
            ->whereNotIn('nomor_pembayaran', DB::table('pembayaran')->select('nomor_pembayaran'))
            ->update(['nomor_pembayaran' => null]);

        DB::table('reminder')
            ->whereNotNull('parent_reminder_id')
            ->whereNotIn('parent_reminder_id', DB::table('reminder')->select('id_reminder'))
            ->update(['parent_reminder_id' => null]);

        Schema::table('reminder', function (Blueprint $table) {
            $table->string('nomor_pembayaran', 100)->nullable()->change();
            $table->foreign('nomor_pembayaran')
                ->references('nomor_pembayaran')
                ->on('pembayaran')
                ->onUpdate('cascade')
                ->onDelete('set null');
            $table->foreign('parent_reminder_id')
                ->references('id_reminder')
                ->on('reminder')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });

        if (Schema::hasColumn('reminder', 'target_permissions')) {
            Schema::table('reminder', function (Blueprint $table) {
                $table->dropColumn('target_permissions');
            });
        }
    }

    /**
     * Mengembalikan skema dan data ke kondisi pra-normalisasi 3NF secara aman di PostgreSQL maupun SQLite.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `php artisan migrate:rollback --step=1`
     */
    public function down(): void
    {
        // 1. Mengembalikan reminder.target_permissions dan melepas FK tambahan pada reminder.
        Schema::table('reminder', function (Blueprint $table) {
            $table->dropForeign(['nomor_pembayaran']);
            $table->dropForeign(['parent_reminder_id']);
            $table->string('nomor_pembayaran', 255)->nullable()->change();
            if (! Schema::hasColumn('reminder', 'target_permissions')) {
                $table->json('target_permissions')->nullable()->after('nomor_pembayaran');
            }
        });

        if (Schema::hasTable('reminder_target_permissions')) {
            $groupedPerms = DB::table('reminder_target_permissions as rtp')
                ->join('permissions as p', 'p.id', '=', 'rtp.id_permission')
                ->select(['rtp.id_reminder', 'p.nama_permission'])
                ->get()
                ->groupBy('id_reminder');

            foreach ($groupedPerms as $idReminder => $items) {
                DB::table('reminder')
                    ->where('id_reminder', $idReminder)
                    ->update([
                        'target_permissions' => json_encode($items->pluck('nama_permission')->values()->all()),
                    ]);
            }

            Schema::dropIfExists('reminder_target_permissions');
        }

        // 2. Melepas constraint UNIQUE 1:1 pada kontrak_spk dan transaksi_pencairan.
        Schema::table('transaksi_pencairan', function (Blueprint $table) {
            $table->dropUnique(['nomor_pembayaran']);
        });

        Schema::table('kontrak_spk', function (Blueprint $table) {
            $table->dropUnique(['nomor_paket']);
        });

        // 3. Menambahkan kembali kolom permohonan_pengadaan dan memulihkan datanya dari tabel relasional.
        Schema::table('permohonan_pengadaan', function (Blueprint $table) {
            if (! Schema::hasColumn('permohonan_pengadaan', 'kode_unit')) {
                $table->string('kode_unit', 20)->nullable()->after('tanggal_pengajuan');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'kode_mak')) {
                $table->string('kode_mak', 50)->nullable()->after('alasan_revisi');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'nomor_memo_ketersediaan_mak')) {
                $table->string('nomor_memo_ketersediaan_mak', 100)->nullable()->after('jenis_pengadaan_split');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'catatan_memo_ketersediaan_mak')) {
                $table->text('catatan_memo_ketersediaan_mak')->nullable()->after('nomor_memo_ketersediaan_mak');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'file_memo_ketersediaan_mak')) {
                $table->string('file_memo_ketersediaan_mak', 255)->nullable()->after('id_user_ppk_awal');
            }
            if (! Schema::hasColumn('permohonan_pengadaan', 'dokumen_lampiran')) {
                $table->json('dokumen_lampiran')->nullable()->after('file_memo_ketersediaan_mak');
            }
        });

        $permohonans = DB::table('permohonan_pengadaan')->get(['nomor_surat', 'id_user']);
        foreach ($permohonans as $p) {
            $userUnit = DB::table('users')->where('id_user', $p->id_user)->value('kode_unit');
            $alokasiMak = DB::table('alokasi_mak')->where('nomor_surat', $p->nomor_surat)->orderBy('id')->value('kode_mak');
            $verifPerencanaan = DB::table('verifikasi_paralel')
                ->where('nomor_surat', $p->nomor_surat)
                ->where('role_verifikator', 'PERENCANAAN')
                ->first();

            $docs = Schema::hasTable('permohonan_dokumen')
                ? DB::table('permohonan_dokumen')
                    ->where('nomor_surat', $p->nomor_surat)
                    ->orderBy('urutan')
                    ->orderBy('id_dokumen')
                    ->get()
                    ->map(fn ($d): array => [
                        'path' => $d->file_path,
                        'original_name' => $d->original_name,
                        'mime' => $d->mime_type,
                        'size' => $d->file_size,
                    ])
                    ->values()
                    ->all()
                : [];

            DB::table('permohonan_pengadaan')
                ->where('nomor_surat', $p->nomor_surat)
                ->update([
                    'kode_unit' => $userUnit ?: (DB::table('units')->value('kode_unit') ?? 'TIK'),
                    'kode_mak' => $alokasiMak,
                    'nomor_memo_ketersediaan_mak' => $verifPerencanaan?->nomor_memo,
                    'catatan_memo_ketersediaan_mak' => $verifPerencanaan?->catatan_alasan,
                    'file_memo_ketersediaan_mak' => $verifPerencanaan?->file_memo,
                    'dokumen_lampiran' => ! empty($docs) ? json_encode($docs) : null,
                ]);
        }

        Schema::table('permohonan_pengadaan', function (Blueprint $table) {
            $table->string('kode_unit', 20)->nullable(false)->change();
            $table->foreign('kode_unit')
                ->references('kode_unit')
                ->on('units')
                ->onUpdate('cascade')
                ->onDelete('no action');
            $table->foreign('kode_mak')
                ->references('kode_mak')
                ->on('anggaran_mak')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });

        Schema::dropIfExists('permohonan_dokumen');

        // 4. Mengembalikan users.kode_unit menjadi nullable dengan ON DELETE SET NULL.
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['kode_unit']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->string('kode_unit', 20)->nullable()->change();
            $table->foreign('kode_unit')
                ->references('kode_unit')
                ->on('units')
                ->onUpdate('cascade')
                ->onDelete('set null');
        });
    }
};
