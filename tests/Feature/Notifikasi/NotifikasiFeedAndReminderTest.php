<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menguji feed notifikasi personal, tab belum dibaca dan perlu tindakan, mark all as read, tab jadwal pengingat berkala, serta pencarian jadwal pengingat (NOTIF-01-TP s.d. NOTIF-06-TP).
 */

use App\Models\NotifikasiUser;
use App\Models\Reminder;

/**
 * Menguji tampilan feed notifikasi personal pengguna memuat judul dan pesan alert.
 *
 * Parameter    : Akun PPBJ dengan 1 notifikasi belum dibaca.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-01-TP`
 */
test('NOTIF-01-TP: menampilkan seluruh feed notifikasi personal pengguna', function () {
    $ppbj = makeSimPbjUser('ppbj');
    $reminder = Reminder::create([
        'tipe_reminder' => Reminder::TIPE_VERIFIKASI,
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'last_triggered_at' => now(),
        'judul_alert' => 'Usulan Baru Masuk PPBJ',
        'pesan_alert' => 'Segera tindak lanjuti pembuatan paket pengadaan.',
    ]);
    NotifikasiUser::createQuietly([
        'id_user' => $ppbj->id_user,
        'id_reminder' => $reminder->id_reminder,
        'is_read' => false,
        'is_dismissed' => false,
    ]);

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index'))
        ->assertOk()
        ->assertSee('Usulan Baru Masuk PPBJ')
        ->assertSee('Segera tindak lanjuti pembuatan paket pengadaan.');
});

/**
 * Menguji filter tab `belum_dibaca` hanya menampilkan notifikasi yang belum dibuka.
 *
 * Parameter    : Satu notifikasi belum dibaca dan satu notifikasi sudah dibaca.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-02-TP`
 */
test('NOTIF-02-TP: pemfilteran tab notifikasi belum dibaca', function () {
    $ppbj = makeSimPbjUser('ppbj');
    $unreadReminder = Reminder::create([
        'tipe_reminder' => Reminder::TIPE_VERIFIKASI,
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'last_triggered_at' => now(),
        'judul_alert' => 'Alert Belum Dibaca Uji',
        'pesan_alert' => 'Harus muncul di tab belum dibaca.',
    ]);
    $readReminder = Reminder::create([
        'tipe_reminder' => Reminder::TIPE_VERIFIKASI,
        'waktu_trigger' => now()->subDay(),
        'is_recurring' => false,
        'is_active' => false,
        'last_triggered_at' => now()->subDay(),
        'judul_alert' => 'Alert Sudah Dibaca Arsip',
        'pesan_alert' => 'Tidak boleh masuk daftar belum dibaca.',
    ]);
    NotifikasiUser::createQuietly(['id_user' => $ppbj->id_user, 'id_reminder' => $unreadReminder->id_reminder, 'is_read' => false]);
    NotifikasiUser::createQuietly(['id_user' => $ppbj->id_user, 'id_reminder' => $readReminder->id_reminder, 'is_read' => true, 'waktu_dibaca' => now()]);

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'belum_dibaca']))
        ->assertOk()
        ->assertViewHas('notifikasiList', fn ($paginator): bool => collect($paginator->items())->every(fn (NotifikasiUser $n): bool => ! $n->is_read));
});

/**
 * Menguji filter tab `perlu_tindakan` hanya menyaring notifikasi bertipe tindak lanjut.
 *
 * Parameter    : Satu notifikasi pengingat pengiriman (perlu tindakan) dan satu info akun.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-03-TP`
 */
test('NOTIF-03-TP: pemfilteran tab notifikasi perlu tindakan', function () {
    $ppbj = makeSimPbjUser('ppbj');
    $actionReminder = Reminder::create([
        'tipe_reminder' => Reminder::TIPE_VERIFIKASI,
        'waktu_trigger' => now(),
        'is_recurring' => false,
        'is_active' => false,
        'last_triggered_at' => now(),
        'judul_alert' => 'Tindak Lanjut Verifikasi Paket',
        'pesan_alert' => 'Perlu segera diproses.',
    ]);
    NotifikasiUser::createQuietly(['id_user' => $ppbj->id_user, 'id_reminder' => $actionReminder->id_reminder, 'is_read' => false]);

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'perlu_tindakan']))
        ->assertOk()
        ->assertSee('Tindak Lanjut Verifikasi Paket');
});

/**
 * Menguji aksi tandai seluruh notifikasi telah dibaca (mark all as read) sekaligus.
 *
 * Parameter    : POST `/notifikasi/mark-all-read` oleh pengguna yang memiliki 2 notifikasi belum dibaca.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-04-TP`
 */
test('NOTIF-04-TP: menandai seluruh notifikasi telah dibaca sekaligus', function () {
    $ppbj = makeSimPbjUser('ppbj');
    foreach (['Alert Satu', 'Alert Dua'] as $judul) {
        $reminder = Reminder::create([
            'tipe_reminder' => Reminder::TIPE_VERIFIKASI,
            'waktu_trigger' => now(),
            'is_recurring' => false,
            'is_active' => false,
            'last_triggered_at' => now(),
            'judul_alert' => $judul,
            'pesan_alert' => 'Pesan uji mark all read.',
        ]);
        NotifikasiUser::createQuietly([
            'id_user' => $ppbj->id_user,
            'id_reminder' => $reminder->id_reminder,
            'is_read' => false,
        ]);
    }

    $this->actingAs($ppbj)
        ->from(route('notifikasi.index'))
        ->post(route('notifikasi.mark-all-read'))
        ->assertRedirect(route('notifikasi.index'))
        ->assertSessionHas('success');

    expect(NotifikasiUser::where('id_user', $ppbj->id_user)->where('is_read', false)->count())->toBe(0);
});

/**
 * Menguji tampilan tab jadwal pengingat berkala dan jatuh tempo.
 *
 * Parameter    : Jadwal pengiriman aktif dan termin bulanan pada tab `jadwal`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-05-TP`
 */
test('NOTIF-05-TP: menampilkan tab jadwal pengingat berkala dan jatuh tempo', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'spk_terbit']);

    Reminder::create([
        'nomor_paket' => $paket->nomor_paket,
        'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
        'waktu_trigger' => now()->addDays(5),
        'interval_bulan' => 1,
        'is_recurring' => true,
        'is_active' => true,
        'judul_alert' => 'Jadwal Pengiriman Kontrak Server',
        'pesan_alert' => 'Pengingat pengiriman perangkat.',
    ]);

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'jadwal']))
        ->assertOk()
        ->assertSee('Jadwal Pengiriman Kontrak Server');
});

/**
 * Menguji pencarian jadwal pengingat berdasarkan kata kunci `Kontrak`.
 *
 * Parameter    : Dua jadwal berbeda pada tab `jadwal` difilter `q = Kontrak`.
 * Nilai kembali: void
 * Contoh pemanggilan:
 * `php artisan test --filter=NOTIF-06-TP`
 */
test('NOTIF-06-TP: pencarian jadwal pengingat berdasarkan kata kunci', function () {
    $pengusul = makeSimPbjUser('user');
    $perencanaan = makeSimPbjUser('perencanaan');
    $wadir2 = makeSimPbjUser('wadir_2');
    $ppk = makeSimPbjUser('ppk');
    $ppbj = makeSimPbjUser('ppbj');
    $ctx = makeApprovedPermohonanWithMak($pengusul, $perencanaan, $wadir2, $ppk, 100_000_000);
    $paket = makeSimPbjPaket($ctx['permohonan'], $ppbj, $ppk, ['status_paket' => 'spk_terbit']);

    Reminder::create([
        'nomor_paket' => $paket->nomor_paket,
        'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
        'waktu_trigger' => now()->addDays(5),
        'is_recurring' => false,
        'is_active' => true,
        'judul_alert' => 'Pengiriman Barang Kontrak Tahunan',
        'pesan_alert' => 'Cocok kata kunci.',
    ]);
    Reminder::create([
        'nomor_paket' => $paket->nomor_paket,
        'tipe_reminder' => Reminder::TIPE_H_MINUS_2_TERMIN,
        'waktu_trigger' => now()->addDays(10),
        'is_recurring' => false,
        'is_active' => true,
        'judul_alert' => 'Pengingat Belanja Bahan Lain',
        'pesan_alert' => 'Tidak cocok kata kunci.',
    ]);

    $this->actingAs($ppbj)
        ->get(route('notifikasi.index', ['tab' => 'jadwal', 'q' => 'Kontrak']))
        ->assertOk()
        ->assertSee('Pengiriman Barang Kontrak Tahunan')
        ->assertDontSee('Pengingat Belanja Bahan Lain');
});
