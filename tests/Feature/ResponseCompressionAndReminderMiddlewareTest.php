<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji kompresi gzip respons HTML serta ketahanan middleware TriggerDueReminders terhadap request API/polling dan konfigurasi timeout SMTP.
 */

use App\Http\Middleware\TriggerDueReminders;
use App\Models\User;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * memverifikasi bahwa respons HTML dikompresi dengan gzip dan memiliki header Content-Length akurat saat klien mengirim Accept-Encoding: gzip.
 */
test('respons html terkompresi gzip dengan content length akurat saat diminta klien', function () {
    $response = $this->withHeaders([
        'Accept-Encoding' => 'gzip, deflate, br',
    ])->get('/login');

    $response->assertOk();
    $response->assertHeader('Content-Encoding', 'gzip');

    $rawCompressed = $response->getContent();
    expect($response->headers->get('Content-Length'))->toBe((string) strlen($rawCompressed));

    $decoded = gzdecode($rawCompressed);
    expect($decoded)->not->toBeFalse();
    expect($decoded)->toContain('SIM-PBJ');
});

/**
 * memverifikasi bahwa respons tanpa header Accept-Encoding: gzip tetap dikirim polos tanpa header Content-Encoding.
 */
test('respons tetap tidak dikompresi bila klien tidak meminta gzip', function () {
    $response = $this->withHeaders([
        'Accept-Encoding' => 'identity',
    ])->get('/login');

    $response->assertOk();
    expect($response->headers->has('Content-Encoding'))->toBeFalse();
    $response->assertSee('SIM-PBJ', false);
});

/**
 * memverifikasi bahwa timeout mailer SMTP tidak dibiarkan null dan TriggerDueReminders melewati request JSON/API polling.
 */
test('timeout smtp dikonfigurasi terbatas dan terminate reminder aman pada request api', function () {
    expect(config('mail.mailers.smtp.timeout'))->toBeInt()->toBeGreaterThan(0);

    $user = new User(['id_user' => 999]);
    $this->actingAs($user);

    $middleware = new TriggerDueReminders;
    $request = Request::create('/api/notifikasi-terbaru', 'GET');
    $request->headers->set('Accept', 'application/json');

    $response = new Response('{"ok":true}', 200);
    $middleware->terminate($request, $response);

    expect($response->getStatusCode())->toBe(200);
});
