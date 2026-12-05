<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menambahkan kolom `is_locked` dan `tanggal_kunci` pada tabel `alokasi_mak` agar alokasi MAK tiap paket terkunci permanen setelah kontrak/SPK terbit tanpa memblokir master rekening MAK.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Migrasi Penambahan Kolom Penguncian Permanen Alokasi MAK
 *
 * Memisahkan status penguncian permanen per-alokasi transaksi paket (`alokasi_mak.is_locked`) dari kunci manual
 * master rekening MAK milik Bagian Perencanaan (`anggaran_mak.is_locked`), sehingga usulan lain pada MAK sama tetap berjalan.
 *
 * Contoh pemanggilan:
 * `php artisan migrate --path=database/migrations/2026_12_05_181749_add_lock_columns_to_alokasi_mak_table.php`
 */
return new class extends Migration
{
    /**
     * Menambahkan kolom `is_locked` dan `tanggal_kunci` ke `alokasi_mak` serta menyelaraskan paket berkontrak eksisting.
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
            if (! Schema::hasColumn('alokasi_mak', 'is_locked')) {
                $table->boolean('is_locked')->default(false)->after('tanggal_alokasi');
            }
            if (! Schema::hasColumn('alokasi_mak', 'tanggal_kunci')) {
                $table->timestamp('tanggal_kunci')->nullable()->after('is_locked');
            }
        });

        // menyelaraskan data historis: menandai alokasi MAK milik paket yang sudah memiliki kontrak/SPK aktif agar langsung berstatus terkunci permanen.
        if (Schema::hasTable('paket_pengadaan') && Schema::hasTable('kontrak_spk')) {
            $lockedNomorSurats = DB::table('paket_pengadaan')
                ->join('kontrak_spk', 'kontrak_spk.nomor_paket', '=', 'paket_pengadaan.nomor_paket')
                ->whereIn('kontrak_spk.status_spk', ['terbit', 'aktif', 'selesai'])
                ->whereNotNull('paket_pengadaan.nomor_surat')
                ->distinct()
                ->pluck('paket_pengadaan.nomor_surat');

            if ($lockedNomorSurats->isNotEmpty()) {
                DB::table('alokasi_mak')
                    ->whereIn('nomor_surat', $lockedNomorSurats->all())
                    ->where('is_locked', false)
                    ->update([
                        'is_locked' => true,
                        'tanggal_kunci' => now(),
                    ]);
            }
        }
    }

    /**
     * Menghapus kolom `tanggal_kunci` dan `is_locked` dari `alokasi_mak` secara aman di PostgreSQL.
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
            $columnsToDrop = array_values(array_filter([
                Schema::hasColumn('alokasi_mak', 'tanggal_kunci') ? 'tanggal_kunci' : null,
                Schema::hasColumn('alokasi_mak', 'is_locked') ? 'is_locked' : null,
            ]));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }
};
