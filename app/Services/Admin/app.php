<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Admin pada app/Services/Admin.
 */

namespace App\Services\Admin;

return [
    'query_users' => QueryAdminUsersService::class,
    'manage_user' => ManageAdminUserAccountService::class,
];
