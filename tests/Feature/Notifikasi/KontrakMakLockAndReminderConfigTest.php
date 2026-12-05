<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji BR 5 (FR 11 & FR 12): penguncian permanen per-alokasi MAK saat SPK terbit tanpa memblokir master MAK, penyelarasan Metode Pengadaan (Inaproc/SPSE), konfigurasi penerima & jadwal pengingat oleh PPBJ, serta pengingat berkala bulanan kontrak tahunan/termin bulanan.
 */

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\Reminder;
use App\Models\User;
use App\Services\ReminderSchedulerService;
use Carbon\Carbon;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(RefreshDatabase::class);

beforeEach(function (): void {
    $this->seed(DatabaseSeeder::class);
});

/**
 * Menyiapkan rekening MAK, permohonan disetujui, alokasi MAK, dan paket siap kontrak untuk pengujian BR 5.
 *
 * @param  string  $nomorSurat  Nomor surat permohonan pengadaan.
 * @param  string  $nomorPaket  Nomor paket pengadaan.
 * @param  string  $kodeMak  Kode master rekening MAK bersama.
 * @param  float  $nilaiHps  Nilai HPS paket.
 * @return PaketPengadaan Entitas paket siap terbit kontrak.
 *
 * Contoh pemanggilan:
 * `$paket = buatPaketBr5SiapKontrak('050/PL4.TIK/2026', 'PKT/2026/050', 'MAK-BR5-2026', 120000000);`
 */
function buatPaketBr5SiapKontrak(
    string $nomorSurat,
    string $nomorPaket,
    string $kodeMak = 'MAK-BR5-2026',
    float $nilaiHps = 120000000
): PaketPengadaan {
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    AnggaranMAK::firstOrCreate(
        ['kode_mak' => $kodeMak],
        [
            'uraian_mak' => 'Belanja Operasional '.$kodeMak,
            'sumber_dana' => 'RM',
            'tahun_anggaran' => 2026,
            'pagu_anggaran' => 1000000000,
            'sisa_pagu_mak' => 800000000,
            'is_locked' => false,
        ]
    );

    PermohonanPengadaan::create([
        'nomor_surat' => $nomorSurat,
        'judul_pengadaan' => 'Pengadaan Perangkat '.$nomorSurat,
        'estimasi_total_pagu' => $nilaiHps,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk1->id_user,
        'kode_mak' => $kodeMak,
    ]);

    AlokasiMAK::create([
        'nomor_surat' => $nomorSurat,
        'kode_mak' => $kodeMak,
        'nominal_alokasi' => $nilaiHps,
        'tanggal_alokasi' => now(),
    ]);

    return PaketPengadaan::create([
        'nomor_paket' => $nomorPaket,
        'nama_paket' => 'Paket Pengadaan '.$nomorPaket,
        'jenis_pengadaan' => 'barang',
        'platform_pengadaan' => 'Inaproc / E-Katalog',
        'mekanisme_pengadaan' => 'Non-Tender Inaproc',
        'jalur_routing' => $nilaiHps > 200000000 ? PaketPengadaan::ROUTING_PPK : PaketPengadaan::ROUTING_PP,
        'nilai_hps' => $nilaiHps,
        'alokasi_pagu_paket' => $nilaiHps,
        'status_paket' => PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
        'nomor_surat' => $nomorSurat,
        'tanggal_registrasi_paket' => now(),
        'id_user_ppbj' => $ppbj->id_user,
        'id_user_pp' => $nilaiHps > 200000000 ? null : $pp->id_user,
        'id_user_ppk' => $ppk1->id_user,
    ]);
}

/**
 * Memverifikasi FR 11.4: penerbitan kontrak mengunci permanen `alokasi_mak` paket terkait (menolak ubah/buka/hapus dan edit paket),
 * sedangkan master `anggaran_mak` tetap terbuka untuk usulan lain dan otoritas kunci master tetap di Perencanaan.
 */
it('locks only the packet alokasi_mak permanently upon contract issuance while keeping master MAK open for other proposals', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $perencanaan = User::where('username', 'perencanaan')->firstOrFail();
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();

    $kodeMak = 'MAK-SHARED-2026';
    $paket = buatPaketBr5SiapKontrak('051/PL4.TIK/2026', 'PKT/2026/051', $kodeMak, 120000000);

    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Mitra Mandiri Jaya',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261205/051',
            'nilai_kontrak' => 115000000,
            'tipe_dokumen' => 'spk',
            'sifat_kontrak' => 'lump_sum',
            'tanggal_mulai' => '2026-12-05',
            'tanggal_selesai' => '2026-12-30',
            'file_spk' => UploadedFile::fake()->create('spk_051.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'))
        ->assertSessionHas('success');

    $alokasi = AlokasiMAK::where('nomor_surat', $paket->nomor_surat)->firstOrFail();
    $masterMak = AnggaranMAK::findOrFail($kodeMak);

    expect($alokasi->isLocked())->toBeTrue()
        ->and($alokasi->tanggal_kunci)->not->toBeNull()
        ->and((float) $alokasi->nominal_alokasi)->toBe(115000000.0)
        ->and($masterMak->isLocked())->toBeFalse()
        ->and((float) $masterMak->sisa_pagu_mak)->toBe(805000000.0)
        ->and(AuditLog::where('jenis_aksi', 'KUNCI_ALOKASI_MAK_SPK')->where('id_entitas', $paket->nomor_surat)->exists())->toBeTrue();

    // memastikan alokasi terkunci tidak dapat diubah, dibuka kuncinya, atau dihapus lewat Eloquent.
    expect(fn () => $alokasi->update(['nominal_alokasi' => 100000000]))->toThrow(Exception::class)
        ->and(fn () => $alokasi->update(['is_locked' => false]))->toThrow(Exception::class)
        ->and(fn () => $alokasi->delete())->toThrow(Exception::class);

    // memastikan pengubahan HPS/paket ditolak setelah alokasi MAK terkunci oleh kontrak.
    $this->actingAs($ppbj)
        ->from(route('paket.edit', $paket->nomor_paket))
        ->put(route('paket.update', $paket->nomor_paket), [
            'nama_paket' => 'Coba Ubah Setelah SPK',
            'jenis_pengadaan' => 'barang',
            'metode_pengadaan' => 'Non-Tender Inaproc',
            'nilai_hps' => 110000000,
        ])
        ->assertRedirect(route('paket.edit', $paket->nomor_paket))
        ->assertSessionHasErrors('nilai_hps');

    // memastikan usulan baru lain tetap dapat dialokasikan pada rekening master MAK yang sama.
    $usulanLain = PermohonanPengadaan::create([
        'nomor_surat' => '052/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Proyektor Ruang Kelas',
        'estimasi_total_pagu' => 40000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
        'status_anggaran' => 'pending',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
    ]);

    $this->actingAs($perencanaan)
        ->post(route('verifikasi.perencanaan.mak'), [
            'nomor_surat' => $usulanLain->nomor_surat,
            'kode_mak' => $kodeMak,
            'nominal_alokasi' => 40000000,
            'keputusan_anggaran' => 'setuju',
            'id_user_ppk_awal' => $ppk1->id_user,
        ])
        ->assertRedirect(route('verifikasi.perencanaan'))
        ->assertSessionHas('success');

    expect($usulanLain->fresh()->kode_mak)->toBe($kodeMak);
});

/**
 * Memverifikasi FR 11.3 (Opsi B): formulir paket menampilkan 2 metode seragam (`Non-Tender Inaproc` dan `Tender SPSE`)
 * untuk jalur > 50jt serta memetakan platform `Inaproc / E-Katalog` dan `SPSE` secara akurat.
 */
it('records uniform Non-Tender Inaproc and Tender SPSE procurement methods and maps platforms accurately', function (): void {
    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $pp = User::where('username', 'pp_user')->firstOrFail();

    AnggaranMAK::create([
        'kode_mak' => 'MAK-METODE-2026',
        'uraian_mak' => 'Belanja Pengadaan Metode',
        'sumber_dana' => 'RM',
        'tahun_anggaran' => 2026,
        'pagu_anggaran' => 1000000000,
        'sisa_pagu_mak' => 1000000000,
        'is_locked' => false,
    ]);

    $suratPp = PermohonanPengadaan::create([
        'nomor_surat' => '053/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Switch Jaringan',
        'estimasi_total_pagu' => 90000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk1->id_user,
        'kode_mak' => 'MAK-METODE-2026',
    ]);

    $suratPpk = PermohonanPengadaan::create([
        'nomor_surat' => '054/PL4.TIK/2026',
        'judul_pengadaan' => 'Pengadaan Server Utama',
        'estimasi_total_pagu' => 250000000,
        'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
        'status_anggaran' => 'tersedia',
        'tanggal_pengajuan' => now(),
        'kode_unit' => $pengaju->kode_unit,
        'id_user' => $pengaju->id_user,
        'id_user_ppk_awal' => $ppk1->id_user,
        'kode_mak' => 'MAK-METODE-2026',
    ]);

    $this->actingAs($ppbj)
        ->get(route('paket.create'))
        ->assertOk()
        ->assertSee('Non-Tender (Inaproc / E-Katalog)')
        ->assertSee('Tender (SPSE)');

    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/053',
            'nama_paket' => 'Paket Switch Jaringan',
            'nomor_surat' => $suratPp->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Non-Tender Inaproc',
            'nilai_hps' => 90000000,
            'id_user_pp' => $pp->id_user,
            'id_user_ppk' => $ppk1->id_user,
        ])
        ->assertRedirect(route('paket.index'));

    $this->actingAs($ppbj)
        ->post(route('paket.store'), [
            'kode_paket' => 'PKT/2026/054',
            'nama_paket' => 'Paket Server Utama',
            'nomor_surat' => $suratPpk->nomor_surat,
            'jenis_pengadaan' => 'Barang',
            'metode_pengadaan' => 'Tender SPSE',
            'nilai_hps' => 250000000,
            'id_user_ppk' => $ppk1->id_user,
        ])
        ->assertRedirect(route('paket.index'));

    $paketPp = PaketPengadaan::findOrFail('PKT/2026/053');
    $paketPpk = PaketPengadaan::findOrFail('PKT/2026/054');

    expect($paketPp->platform_pengadaan)->toBe('Inaproc / E-Katalog')
        ->and($paketPp->mekanisme_pengadaan)->toBe('Non-Tender Inaproc')
        ->and($paketPpk->platform_pengadaan)->toBe('SPSE')
        ->and($paketPpk->mekanisme_pengadaan)->toBe('Tender SPSE');
});

/**
 * Memverifikasi FR 12.1: PPBJ dapat memilih penerima pengingat saat terbit kontrak dan mengubah jadwal di `/notifikasi?tab=jadwal`,
 * pilihan penerima dihormati saat scheduler berjalan (termasuk isolasi PPK), serta role tanpa `spk.create` ditolak 403 (HTML & JSON).
 */
it('allows PPBJ to configure reminder recipients and schedules while blocking unauthorized roles with 403', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();
    $perlengkapan = User::where('username', 'perlengkapan')->firstOrFail();
    $pengaju = User::where('username', 'user_pengaju')->firstOrFail();

    $paket = buatPaketBr5SiapKontrak('055/PL4.TIK/2026', 'PKT/2026/055', 'MAK-REM-2026', 130000000);

    // PPBJ memilih hanya PPBJ & Keuangan sebagai penerima pengingat saat menerbitkan kontrak.
    $this->actingAs($ppbj)
        ->post(route('kontrak.store'), [
            'kode_paket' => $paket->nomor_paket,
            'nama_vendor' => 'PT Nusantara Abadi',
            'nomor_kontrak_spk' => 'SPK-PNJ/20261205/055',
            'nilai_kontrak' => 125000000,
            'tipe_dokumen' => 'spk',
            'sifat_kontrak' => 'lump_sum',
            'tanggal_mulai' => '2026-12-01',
            'tanggal_selesai' => '2026-12-10',
            'jadwal_pengiriman' => now()->subDay()->format('Y-m-d'),
            'reminder_targets_configured' => '1',
            'reminder_targets' => ['ppbj', 'keuangan'],
            'file_spk' => UploadedFile::fake()->create('spk_055.pdf', 120, 'application/pdf'),
        ])
        ->assertRedirect(route('kontrak.index'));

    $jadwalPengiriman = Reminder::where('nomor_paket', $paket->nomor_paket)
        ->where('tipe_reminder', Reminder::TIPE_PENGIRIMAN)
        ->whereNull('parent_reminder_id')
        ->firstOrFail();

    expect($jadwalPengiriman->target_penerima_keys)->toBe(['ppbj', 'keuangan']);

    // memproses jadwal jatuh tempo dan memastikan hanya PPBJ & Keuangan yang menerima notifikasi (bukan PPK atau Perlengkapan).
    app(ReminderSchedulerService::class)->processDueReminders();

    $occurrenceIds = Reminder::where('parent_reminder_id', $jadwalPengiriman->id_reminder)->pluck('id_reminder');
    expect($occurrenceIds)->not->toBeEmpty();

    expect(NotifikasiUser::whereIn('id_reminder', $occurrenceIds)->where('id_user', $ppbj->id_user)->exists())->toBeTrue()
        ->and(NotifikasiUser::whereIn('id_reminder', $occurrenceIds)->where('id_user', $keuangan->id_user)->exists())->toBeTrue()
        ->and(NotifikasiUser::whereIn('id_reminder', $occurrenceIds)->where('id_user', $ppk1->id_user)->exists())->toBeFalse()
        ->and(NotifikasiUser::whereIn('id_reminder', $occurrenceIds)->where('id_user', $perlengkapan->id_user)->exists())->toBeFalse();

    // PPBJ memperbarui jadwal di tab Jadwal agar aktif kembali dan ditujukan khusus ke PPK Penanggung Jawab.
    $this->actingAs($ppbj)
        ->patch(route('notifikasi.jadwal.update', $jadwalPengiriman->id_reminder), [
            'waktu_trigger' => now()->subDay()->format('Y-m-d'),
            'is_active' => '1',
            'reminder_targets' => ['ppk'],
        ])
        ->assertRedirect(route('notifikasi.index', ['tab' => 'jadwal']))
        ->assertSessionHas('success');

    $jadwalPengiriman->refresh();
    expect($jadwalPengiriman->is_active)->toBeTrue()
        ->and($jadwalPengiriman->target_penerima_keys)->toBe(['ppk'])
        ->and(AuditLog::where('jenis_aksi', 'UBAH_KONFIGURASI_REMINDER')->where('id_entitas', (string) $jadwalPengiriman->id_reminder)->exists())->toBeTrue();

    // menjalankan scheduler ulang: hanya ppk_1 (PPK penanggung jawab) menerima notifikasi, sementara ppk_2 tetap terisolasi.
    $existingCount = Reminder::where('parent_reminder_id', $jadwalPengiriman->id_reminder)->count();
    app(ReminderSchedulerService::class)->processDueReminders();
    $latestOccurrence = Reminder::where('parent_reminder_id', $jadwalPengiriman->id_reminder)->latest('id_reminder')->firstOrFail();

    expect(Reminder::where('parent_reminder_id', $jadwalPengiriman->id_reminder)->count())->toBe($existingCount + 1)
        ->and(NotifikasiUser::where('id_reminder', $latestOccurrence->id_reminder)->where('id_user', $ppk1->id_user)->exists())->toBeTrue()
        ->and(NotifikasiUser::where('id_reminder', $latestOccurrence->id_reminder)->where('id_user', $ppk2->id_user)->exists())->toBeFalse()
        ->and(NotifikasiUser::where('id_reminder', $latestOccurrence->id_reminder)->where('id_user', $keuangan->id_user)->exists())->toBeFalse();

    // non-PPBJ (tanpa izin spk.create) tidak melihat tombol Atur dan ditolak 403 baik HTML maupun JSON.
    $this->actingAs($keuangan)
        ->get(route('notifikasi.index', ['tab' => 'jadwal']))
        ->assertOk()
        ->assertDontSee('name="editing_reminder_id"', false);

    $this->actingAs($pengaju)
        ->patch(route('notifikasi.jadwal.update', $jadwalPengiriman->id_reminder), [
            'waktu_trigger' => now()->addDay()->format('Y-m-d'),
            'is_active' => '1',
            'reminder_targets' => ['ppbj'],
        ])
        ->assertForbidden();

    $this->actingAs($keuangan)
        ->patchJson(route('notifikasi.jadwal.update', $jadwalPengiriman->id_reminder), [
            'waktu_trigger' => now()->addDay()->format('Y-m-d'),
            'is_active' => '1',
            'reminder_targets' => ['keuangan'],
        ])
        ->assertForbidden();
});

/**
 * Memverifikasi FR 12.2 & FR 12.3:
 * - Kontrak bertipe `kontrak_tahunan` dan `termin_bulanan` keduanya memakai interval bulanan (`interval_bulan = 1`),
 *   memulai dari `tanggal_mulai + 1 bulan` bila `jadwal_pengiriman` kosong, dan otomatis nonaktif setelah melewati `tanggal_selesai`.
 * - Jadwal H-2 pembayaran termin menyertakan PPBJ, Keuangan, dan PPK penanggung jawab secara terisolasi.
 */
it('schedules monthly recurring reminders for both annual and monthly contracts, stops after contract end date, and includes PPK on H-2 payment reminders', function (): void {
    Storage::fake('public');

    $ppbj = User::where('username', 'ppbj')->firstOrFail();
    $keuangan = User::where('username', 'keuangan')->firstOrFail();
    $ppk1 = User::where('username', 'ppk_1')->firstOrFail();
    $ppk2 = User::where('username', 'ppk_2')->firstOrFail();

    Carbon::setTestNow(Carbon::parse('2026-02-01 09:00:00'));

    try {
        $paketTahunan = buatPaketBr5SiapKontrak('056/PL4.TIK/2026', 'PKT/2026/056', 'MAK-TAHUNAN-2026', 180000000);

        // membuat kontrak tahunan tanpa jadwal_pengiriman eksplisit agar pemicu pertama dihitung otomatis dari tanggal_mulai + 1 bulan (2026-02-01).
        $this->actingAs($ppbj)
            ->post(route('kontrak.store'), [
                'kode_paket' => $paketTahunan->nomor_paket,
                'nama_vendor' => 'PT Layanan Pemeliharaan Kampus',
                'nomor_kontrak_spk' => 'KTR-PNJ/20260101/056',
                'nilai_kontrak' => 180000000,
                'tipe_dokumen' => 'surat_kontrak',
                'sifat_kontrak' => 'kontrak_tahunan',
                'tanggal_mulai' => '2026-01-01',
                'tanggal_selesai' => '2026-03-15',
                'file_spk' => UploadedFile::fake()->create('kontrak_tahunan_056.pdf', 120, 'application/pdf'),
            ])
            ->assertRedirect(route('kontrak.index'));

        $jadwalTahunan = Reminder::where('nomor_paket', $paketTahunan->nomor_paket)
            ->where('tipe_reminder', Reminder::TIPE_PENGIRIMAN)
            ->whereNull('parent_reminder_id')
            ->firstOrFail();

        expect($jadwalTahunan->is_recurring)->toBeTrue()
            ->and($jadwalTahunan->interval_bulan)->toBe(1)
            ->and($jadwalTahunan->waktu_trigger->format('Y-m-d'))->toBe('2026-02-01')
            ->and($jadwalTahunan->is_active)->toBeTrue();

        // siklus 1 (2026-02-01): memicu notifikasi lalu memajukan jadwal ke 2026-03-01 (masih <= tanggal_selesai 2026-03-15).
        app(ReminderSchedulerService::class)->processDueReminders();
        $jadwalTahunan->refresh();

        expect($jadwalTahunan->waktu_trigger->format('Y-m-d'))->toBe('2026-03-01')
            ->and($jadwalTahunan->is_active)->toBeTrue();

        // siklus 2 (2026-03-01): memicu notifikasi lalu karena siklus berikutnya (2026-04-01) melewati tanggal_selesai (2026-03-15), otomatis nonaktif.
        Carbon::setTestNow(Carbon::parse('2026-03-01 09:00:00'));
        app(ReminderSchedulerService::class)->processDueReminders();
        $jadwalTahunan->refresh();

        expect($jadwalTahunan->is_active)->toBeFalse();

        // memverifikasi FR 12.2: jadwal H-2 jatuh tempo pembayaran termin menyertakan PPBJ, Keuangan, dan PPK penanggung jawab (terisolasi dari PPK 2).
        $pembayaran = Pembayaran::create([
            'nomor_pembayaran' => 'BYR-H2-056',
            'nomor_paket' => $paketTahunan->nomor_paket,
            'id_user_pengaju' => $ppbj->id_user,
            'tahap_termin' => 1,
            'nominal_pengajuan' => 60000000,
            'tanggal_pengajuan' => '2026-02-20',
            'jatuh_tempo' => '2026-03-03',
            'status_pembayaran' => 'reviu_memo',
        ]);

        $jadwalH2Bayar = Reminder::where('nomor_pembayaran', $pembayaran->nomor_pembayaran)
            ->where('tipe_reminder', Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2)
            ->whereNull('parent_reminder_id')
            ->firstOrFail();

        expect($jadwalH2Bayar->waktu_trigger->format('Y-m-d'))->toBe('2026-03-01')
            ->and($jadwalH2Bayar->target_penerima_keys)->toBe(['ppbj', 'keuangan', 'ppk']);

        app(ReminderSchedulerService::class)->processDueReminders();

        $occH2Bayar = Reminder::where('parent_reminder_id', $jadwalH2Bayar->id_reminder)->firstOrFail();
        expect(NotifikasiUser::where('id_reminder', $occH2Bayar->id_reminder)->where('id_user', $ppbj->id_user)->exists())->toBeTrue()
            ->and(NotifikasiUser::where('id_reminder', $occH2Bayar->id_reminder)->where('id_user', $keuangan->id_user)->exists())->toBeTrue()
            ->and(NotifikasiUser::where('id_reminder', $occH2Bayar->id_reminder)->where('id_user', $ppk1->id_user)->exists())->toBeTrue()
            ->and(NotifikasiUser::where('id_reminder', $occH2Bayar->id_reminder)->where('id_user', $ppk2->id_user)->exists())->toBeFalse();
    } finally {
        Carbon::setTestNow();
    }
});
