<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji pemuatan aset Vite dan resolusi URL aset/favicon agar berfungsi baik saat diakses lokal maupun lewat port-forward/tunnel HTTPS.
 */

use Illuminate\Support\Facades\Vite;

/**
 * memverifikasi bahwa akses melalui reverse proxy HTTPS (DevTunnels) menghasilkan URL aset HTTPS
 * dan beralih ke manifest build meski `public/hot` menunjuk ke `127.0.0.1:5173`.
 */
test('akses via port forward https memakai host tunnel dan fallback ke manifest build', function () {
    $hotPath = public_path('hot');
    $hadHotFile = is_file($hotPath);
    $previousHotContent = $hadHotFile ? file_get_contents($hotPath) : null;

    file_put_contents($hotPath, 'http://127.0.0.1:5173');

    try {
        $response = $this->withHeaders([
            'Host' => 'localhost:8000',
            'X-Forwarded-Proto' => 'https',
            'X-Forwarded-Host' => '5384d9bx-8000.asse.devtunnels.ms',
            'X-Forwarded-Port' => '443',
            'X-Forwarded-For' => '203.0.113.10',
        ])->get('/login');

        $response->assertOk();
        $response->assertSee('https://5384d9bx-8000.asse.devtunnels.ms/favicon.ico', false);
        $response->assertSee('https://5384d9bx-8000.asse.devtunnels.ms/build/assets/', false);
        $response->assertDontSee('http://127.0.0.1:5173', false);
        $response->assertDontSee('http://localhost:8000/favicon.ico', false);
    } finally {
        Vite::useHotFile($hotPath);

        if ($hadHotFile && $previousHotContent !== null) {
            file_put_contents($hotPath, $previousHotContent);
        } elseif (is_file($hotPath)) {
            @unlink($hotPath);
        }
    }
});

/**
 * memverifikasi bahwa akses langsung dari peramban lokal saat `composer run dev` tetap mempertahankan HMR Vite.
 */
test('akses lokal tetap memakai vite dev server saat hot file aktif', function () {
    $hotPath = public_path('hot');
    $hadHotFile = is_file($hotPath);
    $previousHotContent = $hadHotFile ? file_get_contents($hotPath) : null;

    file_put_contents($hotPath, 'http://127.0.0.1:5173');

    try {
        $response = $this->get('http://127.0.0.1:8000/login');

        $response->assertOk();
        $response->assertSee('http://127.0.0.1:5173/@vite/client', false);
    } finally {
        Vite::useHotFile($hotPath);

        if ($hadHotFile && $previousHotContent !== null) {
            file_put_contents($hotPath, $previousHotContent);
        } elseif (is_file($hotPath)) {
            @unlink($hotPath);
        }
    }
});
