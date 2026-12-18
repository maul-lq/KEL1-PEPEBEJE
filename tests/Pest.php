<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : mengonfigurasi bootstrap pengujian Pest SIM-PBJ dengan RefreshDatabase pada seluruh Feature test serta memuat helper fixture domain di tests/Support.
 */

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

require_once __DIR__.'/Support/AuthFixtures.php';
require_once __DIR__.'/Support/WorkflowFixtures.php';

// mengaktifkan RefreshDatabase pada seluruh pengujian Feature agar setiap skenario terisolasi penuh pada basis data memori SQLite.
pest()->extend(TestCase::class)
    ->use(RefreshDatabase::class)
    ->in('Feature');
