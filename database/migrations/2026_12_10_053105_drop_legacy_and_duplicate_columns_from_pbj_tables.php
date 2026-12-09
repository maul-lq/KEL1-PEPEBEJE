<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menghapus 7 kolom warisan dan duplikat pada tiga tabel inti PBJ
 *             (`permohonan_pengadaan`, `penerimaan_barang`, dan `paket_pengadaan`) setelah menyatukan
 *             nilai nominal `paket_pengadaan` ke kolom kanonik `nilai_hps` dan `nominal_harga_akhir`.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi Pembersihan Kolom Legacy & Duplikat Lintas Tabel PBJ
 *
 * Menyatukan pasangan kolom nominal kembar pada `paket_pengadaan` (`nilai_hps` dan `nominal_harga_akhir`),
 * menghapus tiga kolom memo Bidang II yang sudah mati pada `permohonan_pengadaan`, serta menghapus
 * kolom surat jalan pihak ketiga yang tidak lagi digunakan pada `penerimaan_barang`.
 *
 * Contoh pemanggilan:
 * `php artisan migrate --path=database/migrations/2026_12_10_053105_drop_legacy_and_duplicate_columns_from_pbj_tables.php`
 */
return new class extends Migration
{
    /**
     * Menyatukan nilai nominal paket ke kolom kanonik lalu menghapus 7 kolom warisan secara idempoten.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->up();`
     */
    public function up(): void
    {
        if (Schema::hasTable('permohonan_pengadaan')) {
            Schema::table('permohonan_pengadaan', function (Blueprint $table): void {
                // hanya menghapus kolom yang masih eksis supaya migrasi tetap aman di lingkungan yang sudah bersih.
                $columnsToDrop = array_values(array_filter([
                    Schema::hasColumn('permohonan_pengadaan', 'nomor_memo_cek_mak') ? 'nomor_memo_cek_mak' : null,
                    Schema::hasColumn('permohonan_pengadaan', 'catatan_memo_cek_mak') ? 'catatan_memo_cek_mak' : null,
                    Schema::hasColumn('permohonan_pengadaan', 'file_memo_cek_mak') ? 'file_memo_cek_mak' : null,
                ]));

                if ($columnsToDrop !== []) {
                    $table->dropColumn($columnsToDrop);
                }
            });
        }

        if (Schema::hasTable('penerimaan_barang') && Schema::hasColumn('penerimaan_barang', 'file_penerimaan_pihak3')) {
            Schema::table('penerimaan_barang', function (Blueprint $table): void {
                $table->dropColumn('file_penerimaan_pihak3');
            });
        }

        if (Schema::hasTable('paket_pengadaan')) {
            $hasNilaiHps = Schema::hasColumn('paket_pengadaan', 'nilai_hps');
            $hasAlokasiPagu = Schema::hasColumn('paket_pengadaan', 'alokasi_pagu_paket');
            $hasHargaPerkiraan = Schema::hasColumn('paket_pengadaan', 'nominal_harga_perkiraan');
            $hasHargaAkhir = Schema::hasColumn('paket_pengadaan', 'nominal_harga_akhir');
            $hasNegosiasi = Schema::hasColumn('paket_pengadaan', 'nilai_hasil_negosiasi');

            // menyelamatkan nilai HPS/harga akhir dari kolom kembar pada data lama milik rekan tim sebelum kolom kembar dihapus.
            if ($hasNilaiHps && ($hasAlokasiPagu || $hasHargaPerkiraan)) {
                $selectCols = array_values(array_filter([
                    'nomor_paket',
                    'nilai_hps',
                    $hasAlokasiPagu ? 'alokasi_pagu_paket' : null,
                    $hasHargaPerkiraan ? 'nominal_harga_perkiraan' : null,
                    $hasHargaAkhir ? 'nominal_harga_akhir' : null,
                    $hasNegosiasi ? 'nilai_hasil_negosiasi' : null,
                ]));

                DB::table('paket_pengadaan')
                    ->select($selectCols)
                    ->orderBy('nomor_paket')
                    ->chunk(200, function ($rows) use ($hasAlokasiPagu, $hasHargaPerkiraan, $hasHargaAkhir, $hasNegosiasi): void {
                        foreach ($rows as $row) {
                            $updates = [];

                            $hpsVal = (float) ($row->nilai_hps ?? 0);
                            if ($hpsVal <= 0) {
                                $fallbackHps = 0.0;
                                if ($hasAlokasiPagu && (float) ($row->alokasi_pagu_paket ?? 0) > 0) {
                                    $fallbackHps = (float) $row->alokasi_pagu_paket;
                                } elseif ($hasHargaPerkiraan && (float) ($row->nominal_harga_perkiraan ?? 0) > 0) {
                                    $fallbackHps = (float) $row->nominal_harga_perkiraan;
                                }
                                if ($fallbackHps > 0) {
                                    $updates['nilai_hps'] = $fallbackHps;
                                }
                            }

                            if ($hasHargaAkhir && $hasNegosiasi && $row->nominal_harga_akhir === null && $row->nilai_hasil_negosiasi !== null) {
                                $updates['nominal_harga_akhir'] = $row->nilai_hasil_negosiasi;
                            }

                            if ($updates !== []) {
                                DB::table('paket_pengadaan')
                                    ->where('nomor_paket', $row->nomor_paket)
                                    ->update($updates);
                            }
                        }
                    });
            }

            Schema::table('paket_pengadaan', function (Blueprint $table) use ($hasAlokasiPagu, $hasHargaPerkiraan, $hasNegosiasi): void {
                $columnsToDrop = array_values(array_filter([
                    $hasAlokasiPagu ? 'alokasi_pagu_paket' : null,
                    $hasHargaPerkiraan ? 'nominal_harga_perkiraan' : null,
                    $hasNegosiasi ? 'nilai_hasil_negosiasi' : null,
                ]));

                if ($columnsToDrop !== []) {
                    $table->dropColumn($columnsToDrop);
                }
            });
        }
    }

    /**
     * Memulihkan kembali ketujuh kolom secara aman di PostgreSQL tanpa gagal pada baris data eksisting.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->down();`
     */
    public function down(): void
    {
        if (Schema::hasTable('permohonan_pengadaan')) {
            Schema::table('permohonan_pengadaan', function (Blueprint $table): void {
                if (! Schema::hasColumn('permohonan_pengadaan', 'nomor_memo_cek_mak')) {
                    $table->string('nomor_memo_cek_mak', 100)->nullable();
                }
                if (! Schema::hasColumn('permohonan_pengadaan', 'catatan_memo_cek_mak')) {
                    $table->text('catatan_memo_cek_mak')->nullable();
                }
                if (! Schema::hasColumn('permohonan_pengadaan', 'file_memo_cek_mak')) {
                    $table->string('file_memo_cek_mak', 255)->nullable();
                }
            });
        }

        if (Schema::hasTable('penerimaan_barang') && ! Schema::hasColumn('penerimaan_barang', 'file_penerimaan_pihak3')) {
            Schema::table('penerimaan_barang', function (Blueprint $table): void {
                $table->string('file_penerimaan_pihak3', 255)->nullable()->after('file_bast_signed');
            });
        }

        if (Schema::hasTable('paket_pengadaan')) {
            // menambahkan alokasi_pagu_paket sebagai nullable lebih dulu agar PostgreSQL menerima baris eksisting sebelum SET NOT NULL.
            Schema::table('paket_pengadaan', function (Blueprint $table): void {
                if (! Schema::hasColumn('paket_pengadaan', 'alokasi_pagu_paket')) {
                    $table->decimal('alokasi_pagu_paket', 15, 2)->nullable()->after('nilai_hps');
                }
                if (! Schema::hasColumn('paket_pengadaan', 'nominal_harga_perkiraan')) {
                    $table->decimal('nominal_harga_perkiraan', 15, 2)->nullable()->after('alokasi_pagu_paket');
                }
                if (! Schema::hasColumn('paket_pengadaan', 'nilai_hasil_negosiasi')) {
                    $table->decimal('nilai_hasil_negosiasi', 15, 2)->nullable()->after('alasan_pengalihan_ppk');
                }
            });

            DB::table('paket_pengadaan')
                ->select(['nomor_paket', 'nilai_hps', 'nominal_harga_akhir'])
                ->orderBy('nomor_paket')
                ->chunk(200, function ($rows): void {
                    foreach ($rows as $row) {
                        DB::table('paket_pengadaan')
                            ->where('nomor_paket', $row->nomor_paket)
                            ->update([
                                'alokasi_pagu_paket' => $row->nilai_hps ?? 0,
                                'nominal_harga_perkiraan' => $row->nilai_hps,
                                'nilai_hasil_negosiasi' => $row->nominal_harga_akhir,
                            ]);
                    }
                });

            DB::table('paket_pengadaan')
                ->whereNull('alokasi_pagu_paket')
                ->update(['alokasi_pagu_paket' => 0]);

            Schema::table('paket_pengadaan', function (Blueprint $table): void {
                $table->decimal('alokasi_pagu_paket', 15, 2)->nullable(false)->change();
            });
        }
    }
};
