<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menghapus kolom `is_locked` dan `tanggal_kunci` dari tabel `alokasi_mak` agar penguncian MAK
 *             kembali berada secara tunggal pada master `anggaran_mak` milik Bagian Perencanaan.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi Penghapusan Kolom Penguncian pada Tabel Alokasi MAK
 *
 * Membalikkan penambahan kolom `is_locked` dan `tanggal_kunci` pada `alokasi_mak` melalui migrasi maju
 * agar seluruh lingkungan PostgreSQL yang sudah menjalankan migrasi `2026_12_05_181749` dapat diselaraskan bersih.
 *
 * Contoh pemanggilan:
 * `php artisan migrate --path=database/migrations/2026_12_08_145241_drop_lock_columns_from_alokasi_mak_table.php`
 */
return new class extends Migration
{
    /**
     * Menghapus kolom `tanggal_kunci` dan `is_locked` dari `alokasi_mak` secara aman di PostgreSQL.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->up();`
     */
    public function up(): void
    {
        if (! Schema::hasTable('alokasi_mak')) {
            return;
        }

        Schema::table('alokasi_mak', function (Blueprint $table): void {
            // hanya menyertakan kolom yang masih eksis agar migrasi tetap idempoten pada basis data yang belum memiliki kolom tersebut.
            $columnsToDrop = array_values(array_filter([
                Schema::hasColumn('alokasi_mak', 'tanggal_kunci') ? 'tanggal_kunci' : null,
                Schema::hasColumn('alokasi_mak', 'is_locked') ? 'is_locked' : null,
            ]));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Memulihkan kembali kolom `is_locked` dan `tanggal_kunci` pada `alokasi_mak` jika migrasi di-rollback.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$migration->down();`
     */
    public function down(): void
    {
        if (! Schema::hasTable('alokasi_mak')) {
            return;
        }

        Schema::table('alokasi_mak', function (Blueprint $table): void {
            if (! Schema::hasColumn('alokasi_mak', 'is_locked')) {
                $table->boolean('is_locked')->default(false)->after('tanggal_alokasi');
            }
            if (! Schema::hasColumn('alokasi_mak', 'tanggal_kunci')) {
                $table->timestamp('tanggal_kunci')->nullable()->after('is_locked');
            }
        });
    }
};
