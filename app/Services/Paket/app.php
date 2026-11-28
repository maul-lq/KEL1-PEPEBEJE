<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Paket pada app/Services/Paket.
 */

namespace App\Services\Paket;

return [
    'query' => QueryPaketPengadaanService::class,
    'store_update' => StoreAndUpdatePaketService::class,
    'workflow_actions' => ManagePaketWorkflowActionsService::class,
    'split_jenis' => SplitPermohonanJenisService::class,
    'reminder_schedule' => SyncPengadaanReminderScheduleService::class,
];
