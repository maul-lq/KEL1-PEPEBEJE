<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Barrel file satu pintu masuk domain DokumenPdf pada app/Services/DokumenPdf.
 */

namespace App\Services\DokumenPdf;

return [
    'stream' => AuthorizeAndStreamPdfService::class,
];
