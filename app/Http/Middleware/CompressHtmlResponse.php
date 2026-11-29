<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis middleware CompressHtmlResponse ini untuk mengompresi respons HTML/teks dengan gzip dan menyetel Content-Length akurat agar transfer via DevTunnels dan php artisan serve cepat serta bebas error partial transfer.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Middleware Kompresi Gzip Respons Web (CompressHtmlResponse)
 *
 * memangkas ukuran payload HTML halaman daftar data (yang dapat mencapai ratusan kilobyte) menjadi
 * ukuran transfer puluhan kilobyte dan memastikan header `Content-Length` konsisten dengan panjang
 * body terkompresi sehingga reverse proxy (DevTunnels) tidak menunggu hingga timeout 100 detik.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance middleware yang dipasang pada lapisan terluar grup rute `web`.
 *
 * Contoh pemanggilan:
 * `$middleware->prependToGroup('web', CompressHtmlResponse::class);`
 */
class CompressHtmlResponse
{
    /**
     * mengompresi konten respons berbasis teks/HTML dengan gzip bila didukung klien dan belum dikompresi server.
     *
     * @param  Request  $request  menerima request HTTP masuk untuk memeriksa header Accept-Encoding klien.
     * @param  Closure(Request): (Response)  $next  meneruskan request hingga respons penuh terbentuk.
     * @return Response mengembalikan respons asli atau respons terkompresi gzip beserta Content-Length akurat.
     *
     * Contoh pemanggilan:
     * `$middleware->handle($request, $next);`
     */
    public function handle(Request $request, Closure $next): Response
    {
        $response = $next($request);

        if (! $this->shouldCompress($request, $response)) {
            return $response;
        }

        $content = $response->getContent();
        if (! is_string($content) || strlen($content) < 1024) {
            return $response;
        }

        $compressed = gzencode($content, 6);
        if ($compressed === false) {
            return $response;
        }

        $response->setContent($compressed);
        $response->headers->set('Content-Encoding', 'gzip');
        $response->headers->set('Vary', 'Accept-Encoding');
        // menyetel Content-Length secara eksplisit agar DevTunnels/reverse proxy mengetahui batas akhir transfer dan tidak menggantung hingga timeout.
        $response->headers->set('Content-Length', (string) strlen($compressed));

        return $response;
    }

    /**
     * memeriksa kelayakan kompresi agar file unduhan, streaming, atau respons yang sudah dikompresi tidak rusak.
     *
     * @param  Request  $request  request HTTP masuk dari browser atau klien.
     * @param  Response  $response  respons HTTP yang dihasilkan pipeline aplikasi.
     * @return bool bernilai true hanya jika klien mendukung gzip, zlib tersedia, dan tipe konten berupa teks/HTML/JSON.
     */
    private function shouldCompress(Request $request, Response $response): bool
    {
        if (! function_exists('gzencode')) {
            return false;
        }

        if ($response instanceof BinaryFileResponse || $response instanceof StreamedResponse) {
            return false;
        }

        if ($response->headers->has('Content-Encoding')) {
            return false;
        }

        $acceptEncoding = strtolower((string) $request->headers->get('Accept-Encoding', ''));
        if (! str_contains($acceptEncoding, 'gzip')) {
            return false;
        }

        $contentType = strtolower((string) $response->headers->get('Content-Type', 'text/html'));

        return str_contains($contentType, 'text/')
            || str_contains($contentType, 'application/json')
            || str_contains($contentType, 'application/javascript');
    }
}
