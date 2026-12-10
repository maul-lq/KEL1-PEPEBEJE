<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan ini memisahkan seluruh kueri feed kotak masuk notifikasi personal, jadwal pengingat RBAC, penandaan baca/dismiss, serta payload JSON polling dari controller.
 */

namespace App\Services\Notifikasi;

use App\Models\NotifikasiUser;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;

/**
 * Layanan Feed & Jadwal Notifikasi (NotifikasiFeedService)
 *
 * menangani penyaringan tab notifikasi, pencarian kata kunci, pemfilteran jadwal pengingat
 * sesuai izin RBAC pengguna, serta mutasi status baca/tutup per akun (anti-IDOR).
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance layanan feed kotak masuk dan pengingat.
 *
 * Contoh pemanggilan:
 * `$data = $this->feedService->buildIndexData($user, $request);`
 */
class NotifikasiFeedService
{
    /**
     * menyiapkan daftar notifikasi atau jadwal pengingat beserta hitungan badge tiap tab sesuai filter request.
     *
     * @param  User  $user  pengguna aktif yang sedang membuka kotak masuk notifikasi.
     * @param  Request  $request  memuat parameter query `tab`, `q`, `jenis`, dan `periode`.
     * @return array<string, mixed> array `['notifikasiList', 'jadwalList', 'tabCounts', 'currentTab']` untuk view.
     *
     * Contoh pemanggilan:
     * `return view('notifikasi.index', $this->feedService->buildIndexData($user, $request));`
     */
    public function buildIndexData(User $user, Request $request): array
    {
        $scheduledTypes = array_merge(Reminder::SCHEDULED_TYPES, ['bulanan_tahunan']);
        $jadwalBaseQuery = $this->buildJadwalQueryForUser($user);

        $tabCounts = [
            'semua' => NotifikasiUser::where('id_user', $user->id_user)->count(),
            'belum_dibaca' => NotifikasiUser::where('id_user', $user->id_user)->where('is_read', false)->count(),
            'perlu_tindakan' => $this->applyPerluTindakanFilter(NotifikasiUser::where('id_user', $user->id_user))->count(),
            'pengingat' => NotifikasiUser::where('id_user', $user->id_user)
                ->whereHas('reminder', function ($q) use ($scheduledTypes): void {
                    $q->whereIn('tipe_reminder', $scheduledTypes)
                        ->orWhere('judul_alert', 'like', '%pengingat%')
                        ->orWhere('judul_alert', 'like', '%jatuh tempo%');
                })->count(),
            'jadwal' => (clone $jadwalBaseQuery)->where('is_active', true)->count(),
        ];

        $currentTab = (string) $request->query('tab', 'semua');

        if ($currentTab === 'jadwal') {
            return $this->buildJadwalTabData($user, $request, $jadwalBaseQuery, $tabCounts, $currentTab);
        }

        $query = NotifikasiUser::where('id_user', $user->id_user)
            ->with(['reminder.paket.permohonan']);

        $this->applyTabFilter($query, $currentTab, $scheduledTypes);
        $this->applyKeywordFilter($query, $request);
        $this->applyJenisFilter($query, $request, $scheduledTypes);
        $this->applyPeriodeFilter($query, $request);

        return [
            'notifikasiList' => $query->latest('id')->paginate(10)->withQueryString(),
            'jadwalList' => null,
            'tabCounts' => $tabCounts,
            'currentTab' => $currentTab,
        ];
    }

    /**
     * menandai satu notifikasi milik pengguna sebagai telah dibaca beserta stempel waktunya.
     *
     * @param  User  $user  pengguna pemilik notifikasi.
     * @param  int  $id  ID record NotifikasiUser.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->feedService->markAsRead($user, $id);`
     */
    public function markAsRead(User $user, int $id): void
    {
        // selalu mengunci query ke id_user pengguna login supaya penandaan ID acak tidak memengaruhi kotak masuk user lain (anti IDOR).
        $notif = NotifikasiUser::where('id', $id)->where('id_user', $user->id_user)->firstOrFail();
        $notif->is_read = true;
        $notif->waktu_dibaca = now();
        $notif->save();
    }

    /**
     * menandai seluruh notifikasi belum terbaca milik pengguna aktif sebagai telah dibaca dalam satu query massal.
     *
     * @param  User  $user  pengguna pemilik kotak masuk.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->feedService->markAllAsRead($user);`
     */
    public function markAllAsRead(User $user): void
    {
        NotifikasiUser::where('id_user', $user->id_user)
            ->where('is_read', false)
            ->update([
                'is_read' => true,
                'waktu_dibaca' => now(),
            ]);
    }

    /**
     * menyembunyikan notifikasi tertentu dari toast/pop-up sekaligus menandainya terbaca secara idempoten.
     *
     * @param  User  $user  pengguna pemilik notifikasi.
     * @param  int  $id  ID record NotifikasiUser.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->feedService->dismiss($user, $id);`
     */
    public function dismiss(User $user, int $id): void
    {
        $notif = NotifikasiUser::where('id', $id)->where('id_user', $user->id_user)->first();
        if ($notif) {
            $notif->is_read = true;
            $notif->is_dismissed = true;
            $notif->waktu_dibaca = now();
            $notif->save();
        }
    }

    /**
     * menyusun payload polling JSON notifikasi terbaru untuk lonceng header dan toast desktop browser.
     *
     * @param  User  $user  pengguna aktif.
     * @param  int|null  $sinceId  kursor ID terakhir yang sudah diterima browser (`null` untuk inisialisasi awal, `>= 0` untuk polling lanjutan termasuk pengguna yang mulai dari 0 notifikasi).
     * @return array<string, mixed> payload JSON siap dikirim oleh NotifikasiUserController.
     *
     * Contoh pemanggilan:
     * `$payload = $this->feedService->buildPollingPayload($user, $sinceId);`
     */
    public function buildPollingPayload(User $user, ?int $sinceId = null): array
    {
        $baseQuery = NotifikasiUser::where('id_user', $user->id_user)
            ->with(['reminder.paket.permohonan', 'user.roleEntity.permissions']);

        $latestId = (int) (NotifikasiUser::where('id_user', $user->id_user)->max('id') ?? 0);
        // menyelaraskan perhitungan badge belum dibaca dengan topbar SSR (is_dismissed = false) agar angka lonceng tidak meloncat saat polling.
        $unreadCount = NotifikasiUser::where('id_user', $user->id_user)
            ->where('is_dismissed', false)
            ->where('is_read', false)
            ->count();

        $newItems = collect();
        // mengizinkan since_id = 0 pada polling lanjutan agar pengguna yang awalnya memiliki 0 notifikasi tetap menerima notifikasi baru (id > 0); hanya bootstrap awal (null) yang mengembalikan data kosong.
        if ($sinceId !== null && $sinceId >= 0) {
            $newItems = (clone $baseQuery)
                ->where('is_read', false)
                ->where('is_dismissed', false)
                ->where('id', '>', $sinceId)
                ->orderBy('id')
                ->take(10)
                ->get()
                ->map(fn (NotifikasiUser $n) => $n->toApiPayload());
        }

        $recentNotifications = (clone $baseQuery)
            ->where('is_dismissed', false)
            ->latest('id')
            ->take(8)
            ->get()
            ->map(fn (NotifikasiUser $n) => $n->toApiPayload());

        return [
            'status' => 'success',
            'latest_id' => $latestId,
            'unread_count' => $unreadCount,
            'data' => $newItems->values(),
            'recent' => $recentNotifications->values(),
        ];
    }

    /**
     * menyusun query jadwal reminder induk (`parent_reminder_id IS NULL`) yang disaring sesuai cakupan izin RBAC pengguna aktif.
     *
     * @param  User  $user  pengguna yang diperiksa cakupannya.
     * @return Builder<Reminder> query builder Reminder siap difilter dan dipaginasi.
     *
     * Contoh pemanggilan:
     * `$jadwalQuery = $this->feedService->buildJadwalQueryForUser($user);`
     */
    public function buildJadwalQueryForUser(User $user): Builder
    {
        $query = Reminder::query()
            ->with(['paket', 'pembayaran'])
            ->whereNull('parent_reminder_id')
            ->whereIn('tipe_reminder', Reminder::SCHEDULED_TYPES);

        $canSeeAll = $user->hasAnyPermission([
            'paket.view_all',
            'spk.create',
            'penerimaan.view',
            'penerimaan.bast_create',
            'pembayaran.pencairan_sp2d',
            'pembayaran.spp_terbitkan',
            'pembayaran.pengajuan',
            'verifikasi.bidang_2_view',
            'verifikasi.wadir_2_view',
            'anggaran.mak_view',
        ]);

        if ($canSeeAll) {
            return $query;
        }

        // membatasi pemegang akses sempit (PPK/PP/Pemohon) agar hanya melihat jadwal pengingat dari paket yang terkait langsung dengannya.
        return $query->whereHas('paket', function ($pq) use ($user): void {
            $pq->where('id_user_ppk', $user->id_user)
                ->orWhere('id_user_pp', $user->id_user)
                ->orWhere('id_user_ppbj', $user->id_user)
                ->orWhereHas('permohonan', function ($prq) use ($user): void {
                    $prq->where('id_user', $user->id_user);
                });
        });
    }

    /**
     * menyusun hasil paginasi khusus tab `jadwal` beserta paginator kosong berstruktur valid untuk tab utama.
     */
    private function buildJadwalTabData(
        User $user,
        Request $request,
        Builder $jadwalBaseQuery,
        array $tabCounts,
        string $currentTab
    ): array {
        $jadwalQuery = clone $jadwalBaseQuery;

        if ($request->filled('q')) {
            $keyword = trim((string) $request->query('q'));
            $jadwalQuery->where(function ($q) use ($keyword): void {
                $q->where('judul_alert', 'like', "%{$keyword}%")
                    ->orWhere('pesan_alert', 'like', "%{$keyword}%")
                    ->orWhere('nomor_paket', 'like', "%{$keyword}%")
                    ->orWhere('nomor_pembayaran', 'like', "%{$keyword}%")
                    ->orWhereHas('paket', function ($pq) use ($keyword): void {
                        $pq->where('nama_paket', 'like', "%{$keyword}%")
                            ->orWhere('nomor_surat', 'like', "%{$keyword}%");
                    });
            });
        }

        $jadwalList = $jadwalQuery
            ->with('targetPermissionEntities')
            ->orderByDesc('is_active')
            ->orderBy('waktu_trigger')
            ->paginate(10)
            ->withQueryString();

        // mengembalikan paginator kosong berstruktur valid (`1 = 0`) agar komponen Blade notifikasi tidak perlu memeriksa null pada metadata paginasi.
        $notifikasiList = NotifikasiUser::where('id_user', $user->id_user)->whereRaw('1 = 0')->paginate(10);

        return compact('notifikasiList', 'jadwalList', 'tabCounts', 'currentTab');
    }

    private function applyTabFilter(Builder $query, string $currentTab, array $scheduledTypes): void
    {
        if ($currentTab === 'belum_dibaca') {
            $query->where('is_read', false);
        } elseif ($currentTab === 'perlu_tindakan') {
            $this->applyPerluTindakanFilter($query);
        } elseif ($currentTab === 'pengingat') {
            $query->whereHas('reminder', function ($q) use ($scheduledTypes): void {
                $q->whereIn('tipe_reminder', $scheduledTypes)
                    ->orWhere('judul_alert', 'like', '%pengingat%')
                    ->orWhere('judul_alert', 'like', '%jatuh tempo%');
            });
        }
    }

    private function applyKeywordFilter(Builder $query, Request $request): void
    {
        if (! $request->filled('q')) {
            return;
        }

        $keyword = trim((string) $request->query('q'));
        $query->where(function ($q) use ($keyword): void {
            $q->whereHas('reminder', function ($rq) use ($keyword): void {
                $rq->where('judul_alert', 'like', "%{$keyword}%")
                    ->orWhere('pesan_alert', 'like', "%{$keyword}%")
                    ->orWhere('nomor_paket', 'like', "%{$keyword}%")
                    ->orWhere('nomor_pembayaran', 'like', "%{$keyword}%")
                    ->orWhereHas('paket', function ($pq) use ($keyword): void {
                        $pq->where('nama_paket', 'like', "%{$keyword}%")
                            ->orWhere('nomor_surat', 'like', "%{$keyword}%")
                            ->orWhereHas('permohonan', function ($prq) use ($keyword): void {
                                $prq->where('judul_pengadaan', 'like', "%{$keyword}%");
                            });
                    });
            });
        });
    }

    private function applyJenisFilter(Builder $query, Request $request, array $scheduledTypes): void
    {
        if (! $request->filled('jenis') || $request->query('jenis') === 'semua') {
            return;
        }

        $jenis = (string) $request->query('jenis');
        if ($jenis === 'pengingat') {
            $query->whereHas('reminder', function ($q) use ($scheduledTypes): void {
                $q->whereIn('tipe_reminder', $scheduledTypes)
                    ->orWhere('judul_alert', 'like', '%pengingat%');
            });
        } elseif ($jenis === 'perlu_tindakan') {
            $this->applyPerluTindakanFilter($query);
        } elseif ($jenis === 'verifikasi') {
            $query->whereHas('reminder', function ($q): void {
                $q->where('tipe_reminder', 'verifikasi')
                    ->orWhere('judul_alert', 'like', '%verifikasi%')
                    ->orWhere('judul_alert', 'like', '%telaah%');
            });
        } elseif ($jenis === 'pembayaran') {
            $query->whereHas('reminder', function ($q): void {
                $q->whereIn('tipe_reminder', [
                    Reminder::TIPE_PEMBAYARAN,
                    Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2,
                    Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN,
                ])
                    ->orWhere('judul_alert', 'like', '%pembayaran%')
                    ->orWhere('judul_alert', 'like', '%jatuh tempo%')
                    ->orWhere('judul_alert', 'like', '%termin%')
                    ->orWhere('judul_alert', 'like', '%sp2d%');
            });
        } elseif ($jenis === 'pengiriman') {
            $query->whereHas('reminder', function ($q): void {
                $q->where('tipe_reminder', 'pengiriman')
                    ->orWhere('judul_alert', 'like', '%pengiriman%');
            });
        } elseif ($jenis === 'spk') {
            $query->whereHas('reminder', function ($q): void {
                $q->whereIn('tipe_reminder', ['spk', 'tembusan_spk'])
                    ->orWhere('judul_alert', 'like', '%spk%')
                    ->orWhere('judul_alert', 'like', '%kontrak%');
            });
        }
    }

    private function applyPeriodeFilter(Builder $query, Request $request): void
    {
        if (! $request->filled('periode') || $request->query('periode') === 'semua') {
            return;
        }

        $periode = (string) $request->query('periode');
        if ($periode === 'hari_ini') {
            $query->whereDate('created_at', now()->today());
        } elseif ($periode === '7_hari') {
            $query->where('created_at', '>=', now()->subDays(7));
        } elseif ($periode === '30_hari') {
            $query->where('created_at', '>=', now()->subDays(30));
        } elseif ($periode === 'bulan_ini') {
            $query->whereMonth('created_at', now()->month)->whereYear('created_at', now()->year);
        }
    }

    /**
     * menyaring kueri NotifikasiUser agar hanya memuat pemberitahuan yang benar-benar membutuhkan tindak lanjut aktif dari pengguna.
     */
    private function applyPerluTindakanFilter(Builder $query): Builder
    {
        // mengeluarkan pemberitahuan penolakan permanen Wadir II dan pemantauan baca-saja agar tidak bercampur di tab Perlu Tindakan.
        return $query->whereHas('reminder', function ($q): void {
            $q->whereRaw('LOWER(judul_alert) NOT LIKE ?', ['%ditolak wadir 2%'])
                ->whereRaw('LOWER(judul_alert) NOT LIKE ?', ['pemantauan %'])
                ->where(function ($actionQ): void {
                    $actionQ->where('tipe_reminder', 'verifikasi')
                        ->orWhereRaw('LOWER(judul_alert) LIKE ?', ['%revisi%'])
                        ->orWhereRaw('LOWER(judul_alert) LIKE ?', ['%tindakan%'])
                        ->orWhereRaw('LOWER(pesan_alert) LIKE ?', ['%tindak lanjut%'])
                        ->orWhereRaw('LOWER(pesan_alert) LIKE ?', ['%revisi%']);
                });
        });
    }
}
