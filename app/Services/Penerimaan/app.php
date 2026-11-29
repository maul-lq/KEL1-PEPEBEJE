<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Penerimaan Barang pada app/Services/Penerimaan.
 */

namespace App\Services\Penerimaan;

return [
    'query' => QueryPenerimaanBarangService::class,
    'process_bast' => ProcessPenerimaanBastService::class,
];
