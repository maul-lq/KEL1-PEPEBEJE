<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller tipis NotifikasiUserController ini mengelola endpoint feed kotak masuk notifikasi, jadwal pengingat, penandaan baca/dismiss, dan polling JSON real-time via NotifikasiFeedService.
 */

namespace App\Http\Controllers;

use App\Models\Reminder;
use App\Services\Notifikasi\ManageReminderScheduleService;
use App\Services\Notifikasi\NotifikasiFeedService;
use App\Services\ReminderSchedulerService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Feed Notifikasi & Jadwal Pengingat (NotifikasiUserController)
 *
 * mempertahankan seluruh route action `notifikasi.*` dan API `/api/notifikasi-terbaru` sambil
 * mendelegasikan penyusunan kueri feed dan mutasi baca ke `NotifikasiFeedService`.
 *
 * Parameter konstruktor: `$feedService` & `$scheduleManager` (opsional, disuntikkan via DI).
 * Nilai kembali         : Instance controller grup rute `notifikasi.*`.
 *
 * Contoh pemanggilan:
 * `Route::get('/notifikasi', [NotifikasiUserController::class, 'notifikasiIndex'])->name('notifikasi.index');`
 */
class NotifikasiUserController extends Controller
{
    public ?NotifikasiFeedService $feedService = null;

    public ?ManageReminderScheduleService $scheduleManager = null;

    public function __construct(
        ?NotifikasiFeedService $feedService = null,
        ?ManageReminderScheduleService $scheduleManager = null
    ) {
        $this->feedService = $feedService ?? new NotifikasiFeedService;
        $this->scheduleManager = $scheduleManager ?? new ManageReminderScheduleService;
    }

    /**
     * menampilkan halaman daftar notifikasi atau jadwal reminder aktif dengan filter tab, kata kunci, kategori, dan rentang waktu.
     *
     * @param  Request  $request  membaca query `tab`, `q`, `jenis`, dan `periode`.
     * @return View mengembalikan view `notifikasi.index`.
     */
    public function notifikasiIndex(Request $request): View
    {
        return view('notifikasi.index', $this->feedService->buildIndexData(Auth::user(), $request));
    }

    /**
     * menandai satu notifikasi milik pengguna aktif sebagai sudah dibaca.
     */
    public function markAsReadWeb(Request $request, int $id): RedirectResponse
    {
        $this->feedService->markAsRead(Auth::user(), $id);

        return back()->with('success', 'Notifikasi berhasil ditandai sebagai dibaca.');
    }

    /**
     * menandai seluruh notifikasi belum terbaca milik pengguna aktif sebagai telah dibaca.
     */
    public function markAllReadWeb(Request $request): RedirectResponse
    {
        $this->feedService->markAllAsRead(Auth::user());

        return back()->with('success', 'Semua notifikasi berhasil ditandai sebagai telah dibaca.');
    }

    /**
     * menyembunyikan (dismiss) notifikasi tertentu dari toast/pop-up sekaligus menandainya telah dibaca.
     */
    public function dismissNotificationWeb(Request $request, int $id): RedirectResponse
    {
        $this->feedService->dismiss(Auth::user(), $id);

        return back()->with('success', 'Pemberitahuan telah ditandai.');
    }

    /**
     * memperbarui konfigurasi tanggal pemicu, penerima RBAC, dan status aktif jadwal pengingat oleh pemegang izin `spk.create`.
     *
     * @param  Request  $request  payload pembaruan jadwal dari form tab Jadwal Pengingat.
     * @param  Reminder  $reminder  model jadwal induk target pembaruan.
     * @return RedirectResponse redirect kembali ke tab Jadwal Pengingat dengan pesan konfirmasi.
     *
     * Contoh pemanggilan:
     * `PATCH /notifikasi/jadwal/{reminder}`
     */
    public function updateJadwalWeb(Request $request, Reminder $reminder): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('spk.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk mengatur konfigurasi jadwal pengingat.');
        }

        $this->scheduleManager->updateSchedule($request, $reminder, $user);

        return redirect()->route('notifikasi.index', ['tab' => 'jadwal'])
            ->with('success', 'Konfigurasi jadwal pengingat berhasil diperbarui.');
    }

    /**
     * melayani polling JSON notifikasi terbaru bagi skrip JS header dan Service Worker.
     */
    public function notifikasiTerbaru(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (! $user) {
            return response()->json(['status' => 'unauthenticated', 'data' => []], 401);
        }

        // memicu pengecekan reminder terjadwal berjeda cache (2 menit) agar alarm jatuh tempo tetap muncul meski tab dibiarkan terbuka tanpa reload halaman.
        if (! app()->runningUnitTests()) {
            app(ReminderSchedulerService::class)->runIfDueCached();
        }

        // membedakan ketiadaan parameter since_id (bootstrap awal -> null) dari since_id=0 (pengguna mulai dari kotak masuk kosong) agar notifikasi perdana tetap terkirim.
        $rawSinceId = $request->query('since_id');
        $sinceId = ($rawSinceId !== null && $rawSinceId !== '' && is_numeric($rawSinceId))
            ? max(0, (int) $rawSinceId)
            : null;

        return response()->json($this->feedService->buildPollingPayload($user, $sinceId));
    }
}
