<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis middleware ResolveViteHotFallback ini agar akses lewat port-forward/tunnel HTTPS otomatis memakai aset build ketika server HMR Vite hanya mengikat alamat lokal.
 */

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Vite;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware Fallback Aset Vite untuk Port Forward & Reverse Proxy (ResolveViteHotFallback)
 *
 * menjaga agar `composer run dev` tetap memakai Vite HMR di peramban lokal, namun otomatis beralih
 * ke `public/build/manifest.json` saat aplikasi dibuka lewat DevTunnels/reverse proxy HTTPS agar tidak
 * terblokir kebijakan Mixed Content, CORS, dan Local Network Access browser.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance middleware yang didaftarkan pada grup rute `web`.
 *
 * Contoh pemanggilan:
 * `$middleware->prependToGroup('web', ResolveViteHotFallback::class);`
 */
class ResolveViteHotFallback
{
    /**
     * menentukan apakah request aktif harus memakai Vite HMR (`public/hot`) atau fallback ke hasil build statis.
     *
     * @param  Request  $request  menerima request HTTP masuk setelah header reverse proxy diproses oleh TrustProxies.
     * @param  Closure(Request): (Response)  $next  meneruskan request ke middleware dan controller berikutnya.
     * @return Response mengembalikan respons HTTP dengan mode pemuatan aset Vite yang sesuai dengan origin akses.
     *
     * Contoh pemanggilan:
     * `$middleware->handle($request, $next);`
     */
    public function handle(Request $request, Closure $next): Response
    {
        $hotFilePath = public_path('/hot');

        // me-reset path hot file di setiap request supaya status fallback tidak bocor antar-request pada worker persisten.
        Vite::useHotFile($hotFilePath);

        if ($this->shouldFallbackToBuildManifest($request, $hotFilePath)) {
            // mengarahkan Vite ke path fiktif agar Laravel membaca public/build/manifest.json tanpa menghapus public/hot milik sesi dev lokal.
            Vite::useHotFile(storage_path('framework/vite-hot-disabled'));
        }

        return $next($request);
    }

    /**
     * mengevaluasi ketidakcocokan origin antara request masuk dengan URL dev server di `public/hot`.
     *
     * @param  Request  $request  request HTTP masuk yang skema dan host-nya sudah dinormalisasi oleh TrustProxies.
     * @param  string  $hotFilePath  lokasi berkas penanda Vite dev server (`public/hot`).
     * @return bool bernilai true jika pemuatan dari `public/hot` akan diblokir browser dan manifest build tersedia.
     */
    private function shouldFallbackToBuildManifest(Request $request, string $hotFilePath): bool
    {
        if (! is_file($hotFilePath) || ! is_file(public_path('build/manifest.json'))) {
            return false;
        }

        $hotUrl = trim((string) @file_get_contents($hotFilePath));
        $parsedHot = parse_url($hotUrl);

        if (! is_array($parsedHot) || empty($parsedHot['host'])) {
            return false;
        }

        $hotScheme = strtolower((string) ($parsedHot['scheme'] ?? 'http'));
        $hotHost = strtolower((string) $parsedHot['host']);
        $requestHost = strtolower($request->getHost());

        // memaksa fallback saat halaman dibuka via HTTPS (mis. DevTunnels) sementara HMR berjalan di HTTP karena browser memblokir Mixed Content.
        if ($request->isSecure() && $hotScheme !== 'https') {
            return true;
        }

        // memaksa fallback saat HMR hanya mengikat loopback lokal sedangkan pengguna mengakses lewat domain publik/tunnel atau IP lain.
        return $this->isLoopbackHost($hotHost) && ! $this->isLoopbackHost($requestHost);
    }

    /**
     * memeriksa apakah nama host menunjuk ke antarmuka loopback lokal mesin pengembang.
     *
     * @param  string  $host  nama host atau alamat IP dalam huruf kecil.
     * @return bool bernilai true untuk `127.0.0.1`, `localhost`, atau `::1`.
     */
    private function isLoopbackHost(string $host): bool
    {
        return in_array($host, ['127.0.0.1', 'localhost', '::1', '[::1]'], true);
    }
}
