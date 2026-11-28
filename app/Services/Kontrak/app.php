<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Kontrak pada app/Services/Kontrak.
 */

namespace App\Services\Kontrak;

return [
    'query' => QueryKontrakAndReviuService::class,
    'store_kontrak' => StoreKontrakSpkService::class,
    'process_reviu' => ProcessReviuDokumenService::class,
];
