<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Pembayaran pada app/Services/Pembayaran.
 */

namespace App\Services\Pembayaran;

return [
    'query' => QueryPembayaranQueuesService::class,
    'process_flow' => ProcessPembayaranFlowService::class,
];
