<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Permohonan pada app/Services/Permohonan
 *             yang memetakan layanan siklus, filter, penyimpanan, revisi, dan penghapusan berjenjang.
 */

namespace App\Services\Permohonan;

return [
    'siklus' => CalculatePermohonanSiklusStep::class,
    'workflow_permissions' => CheckPermohonanWorkflowPermissions::class,
    'cascade_delete' => CascadeDeletePermohonan::class,
    'media_lists' => NormalizePermohonanMediaLists::class,
    'query_filter' => QueryFilteredPermohonan::class,
    'store_usulan' => StorePermohonanUsulan::class,
    'revise_usulan' => RevisePermohonanUsulan::class,
    'sync_approval' => SyncParalelApprovalPermohonan::class,
];
