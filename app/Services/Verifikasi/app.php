<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Verifikasi pada app/Services/Verifikasi.
 */

namespace App\Services\Verifikasi;

return [
    'query_queues' => QueryVerifikasiQueuesService::class,
    'manage_mak' => ManageMakPerencanaanService::class,
    'sync_alokasi_mak' => SyncAlokasiMakService::class,
    'allocate_split_mak' => AllocateAndSplitMakService::class,
    'split_mak' => SplitPermohonanMakService::class,
    'paralel_decision' => ProcessParalelDecisionService::class,
];
