<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji perbaikan polling notifikasi browser (`since_id=0` bagi akun baru/kosong, keselarasan hitungan unread tidak ter-dismiss, serta ketersediaan ikon notifikasi ringan).
 */

use App\Models\NotifikasiUser;
use App\Models\Reminder;
use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Memastikan pengguna yang memulai dari 0 notifikasi (`since_id=0`) tetap menerima notifikasi baru pada polling berikutnya
 * serta memastikan hitungan `unread_count` mengecualikan item `is_dismissed = true` agar selaras dengan topbar SSR.
 */
it('returns newly created notifications when polling with since_id=0 and excludes dismissed alerts from unread_count', function (): void {
    $pengaju = User::factory()->withRole(User::ROLE_USER)->create([
        'username' => 'baim_notif_test',
        'email' => 'baim.notif.test@example.test',
        'reminder_email_aktif' => false,
    ]);

    // 1. Bootstrap awal (tanpa since_id) untuk akun kosong mengembalikan latest_id = 0 & data = [].
    $this->actingAs($pengaju)
        ->getJson(route('notifikasi.terbaru'))
        ->assertOk()
        ->assertJsonPath('status', 'success')
        ->assertJsonPath('latest_id', 0)
        ->assertJsonPath('unread_count', 0)
        ->assertJsonCount(0, 'data');

    // 2. Satu notifikasi baru masuk ke akun yang sebelumnya kosong.
    $reminder = Reminder::create([
        'tipe_reminder' => 'verifikasi',
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'judul_alert' => 'Usulan Diterima Perencanaan',
        'pesan_alert' => 'Berkas usulan Anda telah memasuki pemeriksaan anggaran.',
    ]);

    $notif1 = NotifikasiUser::create([
        'id_user' => $pengaju->id_user,
        'id_reminder' => $reminder->id_reminder,
        'is_read' => false,
        'is_dismissed' => false,
    ]);

    // 3. Polling dengan ?since_id=0 HARUS mengembalikan notifikasi baru (memperbaiki bug bisu permanen saat kursor = 0).
    $this->actingAs($pengaju)
        ->getJson(route('notifikasi.terbaru', ['since_id' => 0]))
        ->assertOk()
        ->assertJsonPath('latest_id', $notif1->id)
        ->assertJsonPath('unread_count', 1)
        ->assertJsonCount(1, 'data')
        ->assertJsonPath('data.0.id', $notif1->id);

    // 4. Polling lanjutan dengan ?since_id=<latest_id> tidak mengulang item lama.
    $this->actingAs($pengaju)
        ->getJson(route('notifikasi.terbaru', ['since_id' => $notif1->id]))
        ->assertOk()
        ->assertJsonCount(0, 'data');

    // 5. Notifikasi yang di-dismiss tetapi belum dibaca tidak boleh ikut menghitung badge unread_count (selaras dengan topbar SSR).
    $reminderDismissed = Reminder::create([
        'tipe_reminder' => 'verifikasi',
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'judul_alert' => 'Notifikasi Sudah Ditutup',
        'pesan_alert' => 'Pemberitahuan ini telah di-dismiss oleh pengguna.',
    ]);

    NotifikasiUser::create([
        'id_user' => $pengaju->id_user,
        'id_reminder' => $reminderDismissed->id_reminder,
        'is_read' => false,
        'is_dismissed' => true,
    ]);

    $this->actingAs($pengaju)
        ->getJson(route('notifikasi.terbaru', ['since_id' => $notif1->id]))
        ->assertOk()
        ->assertJsonPath('unread_count', 1);

    // 6. Aset ikon notifikasi ringan PNG tersedia dan ukurannya jauh di bawah batas aman OS (< 100 KB).
    $iconPath = public_path('images/notification-icon.png');
    expect(file_exists($iconPath))->toBeTrue()
        ->and(filesize($iconPath))->toBeGreaterThan(0)
        ->and(filesize($iconPath))->toBeLessThan(100 * 1024);
});

/**
 * Memverifikasi NOTIF-01-TP hingga NOTIF-06-TP:
 * feed notifikasi personal, tab belum_dibaca, tab perlu_tindakan, mark-all-read yang menyelaraskan counter polling menjadi 0,
 * serta tab jadwal pengingat dan pencarian kata kunci.
 */
it('renders notification feed tabs, marks all notifications as read, and filters reminder schedules (NOTIF-01-TP to NOTIF-06-TP)', function (): void {
    $ppbj = User::where('username', 'ppbj')->firstOrFail();

    $remAction = Reminder::create([
        'tipe_reminder' => 'verifikasi',
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'judul_alert' => 'Tindakan Revisi Dokumen Paket',
        'pesan_alert' => 'Mohon tindak lanjut revisi berkas paket.',
    ]);

    $remRead = Reminder::create([
        'tipe_reminder' => 'info',
        'waktu_trigger' => now()->subHour(),
        'is_recurring' => false,
        'is_active' => false,
        'judul_alert' => 'Informasi Arsip Lama',
        'pesan_alert' => 'Notifikasi informasi yang sudah dibaca.',
    ]);

    Reminder::create([
        'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
        'waktu_trigger' => now()->addDays(5),
        'is_recurring' => false,
        'is_active' => true,
        'judul_alert' => 'Pengingat Jadwal Kontrak Server',
        'pesan_alert' => 'Jadwal pengiriman barang kontrak mendekati tenggat.',
    ]);

    NotifikasiUser::create([
        'id_user' => $ppbj->id_user,
        'id_reminder' => $remAction->id_reminder,
        'is_read' => false,
        'is_dismissed' => false,
    ]);

    NotifikasiUser::create([
        'id_user' => $ppbj->id_user,
        'id_reminder' => $remRead->id_reminder,
        'is_read' => true,
        'is_dismissed' => false,
    ]);

    // NOTIF-01-TP, NOTIF-02-TP, NOTIF-03-TP: feed utama, belum_dibaca, dan perlu_tindakan.
    $this->actingAs($ppbj)
        ->get(route('notifikasi.index'))
        ->assertOk()
        ->assertSee('Tindakan Revisi Dokumen Paket');

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'belum_dibaca']))
        ->assertOk()
        ->assertSee('Tindakan Revisi Dokumen Paket')
        ->assertViewHas('notifikasiList', fn ($paginator): bool => collect($paginator->items())->every(fn (NotifikasiUser $n): bool => ! $n->is_read));

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'perlu_tindakan']))
        ->assertOk()
        ->assertSee('Tindakan Revisi Dokumen Paket');

    // NOTIF-05-TP & NOTIF-06-TP: tab jadwal dan pencarian kata kunci Kontrak.
    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'jadwal', 'q' => 'Kontrak']))
        ->assertOk()
        ->assertSee('Pengingat Jadwal Kontrak Server');

    // NOTIF-04-TP: Tandai Semua Dibaca menyetel counter unread_count polling menjadi 0.
    $this->actingAs($ppbj)
        ->post(route('notifikasi.mark-all-read'))
        ->assertRedirect();

    $this->actingAs($ppbj)
        ->getJson(route('notifikasi.terbaru'))
        ->assertOk()
        ->assertJsonPath('unread_count', 0);
});
