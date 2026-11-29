<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis middleware TriggerDueReminders ini untuk memicu pemrosesan reminder berkala berjeda cache saat pengguna aktif mengakses web.
 */

namespace App\Http\Middleware;

use App\Services\ReminderSchedulerService;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * Middleware Pemicu Reminder Jatuh Tempo (TriggerDueReminders)
 *
 * menambahkan middleware ringan ini agar pengingat H-2 dan kontrak termin tetap terpicu otomatis
 * di lingkungan lokal/server yang belum menjalankan daemon cron `schedule:run`.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance middleware yang diproses oleh pipeline HTTP web.
 *
 * Contoh pemanggilan:
 * `$middleware->appendToGroup('web', TriggerDueReminders::class);`
 */
class TriggerDueReminders
{
    /**
     * meneruskan request ke controller tanpa memblokir rendering halaman oleh proses reminder.
     *
     * @param  Request  $request  menerima request HTTP masuk tanpa memodifikasinya.
     * @param  Closure(Request): (Response)  $next  selalu meneruskan request ke handler berikutnya.
     * @return Response mengembalikan respons HTTP dari lapisan pipeline selanjutnya.
     *
     * Contoh pemanggilan:
     * `$middleware->handle($request, $next);`
     */
    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * mengeksekusi pengecekan jadwal pengingat berjeda cache setelah respons halaman selesai disiapkan.
     *
     * @param  Request  $request  menerima request HTTP yang telah selesai diproses.
     * @param  Response  $response  menerima respons HTTP yang dikirim ke klien.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `// Dipanggil otomatis oleh Laravel TerminableMiddleware setelah response dikirim.`
     */
    public function terminate(Request $request, Response $response): void
    {
        // melewati eksekusi saat unit test, request JSON/AJAX, atau endpoint polling notifikasi agar request ringan tidak terbebani scheduler.
        if (app()->runningUnitTests() || $request->expectsJson() || $request->is('api/*')) {
            return;
        }

        if (Auth::check()) {
            app(ReminderSchedulerService::class)->runIfDueCached();
        }
    }
}
