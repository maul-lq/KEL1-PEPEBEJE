<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk untuk seluruh layanan domain Notifikasi (`App\Services\Notifikasi`).
 */

namespace App\Services\Notifikasi;

return [
    'recipients' => ResolveNotificationRecipientsService::class,
    'dispatcher' => NotificationChannelDispatcher::class,
    'permohonan_notifier' => PermohonanLifecycleNotifier::class,
    'execution_notifier' => PengadaanExecutionNotifier::class,
    'feed' => NotifikasiFeedService::class,
    'schedule_manager' => ManageReminderScheduleService::class,
];
