<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain Auth pada app/Services/Auth.
 */

namespace App\Services\Auth;

return [
    'register' => RegisterUserAccountService::class,
    'authenticate' => AuthenticateUserWithThrottleService::class,
    'password_recovery' => PasswordRecoveryResetService::class,
];
