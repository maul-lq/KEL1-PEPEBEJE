<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun query daftar paket terisolasi RBAC, data formulir buat/edit paket, rincian paket, dan sinkronisasi status persetujuan paralel.
 */

namespace App\Services\Paket;

use App\Models\AuditLog;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Models\VerifikasiParalel;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Kueri & Persiapan Data Paket Pengadaan
 *
 * Menyediakan data untuk indeks paket, formulir pembuatan/perbaikan paket, detail paket, halaman split jenis,
 * halaman alih tugas PPK, serta penyelarasan status permohonan yang sudah lengkap persetujuan paralelnya.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Peta variabel view siap render untuk `PaketPengadaanController`.
 *
 * Contoh pemanggilan:
 * `$data = app(QueryPaketPengadaanService::class)->indexViewData($request, $user);`
 */
class QueryPaketPengadaanService
{
    /**
     * Menyiapkan daftar paket terfilter, statistik routing, surat siap paket, dan paket perlu perbaikan.
     *
     * @param  Request  $request  Query filter pencarian dan status/jalur paket.
     * @param  User  $user  Pengguna aktif yang menentukan isolasi scope `forUser`.
     * @return array<string, mixed> Array variabel untuk `paket.index`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->indexViewData($request, Auth::user());`
     */
    public function indexViewData(Request $request, User $user): array
    {
        $this->syncAllPermohonanDisetujuiParalel();

        $baseScopeQuery = PaketPengadaan::forUser($user);
        $stats = [
            'total_paket' => (clone $baseScopeQuery)->count(),
            'routing_langsung' => (clone $baseScopeQuery)->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)->count(),
            'routing_pp' => (clone $baseScopeQuery)->where('jalur_routing', PaketPengadaan::ROUTING_PP)->count(),
            'routing_ppk' => (clone $baseScopeQuery)->where('jalur_routing', PaketPengadaan::ROUTING_PPK)->count(),
        ];

        $query = PaketPengadaan::with(['permohonan.unit', 'ppkUser', 'ppUser', 'vendor', 'pelaksanaBelanja'])
            ->forUser($user);

        if ($request->filled('q') || $request->filled('search')) {
            $kw = trim((string) $request->input('q', $request->input('search')));
            if ($kw !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(function ($q) use ($kw, $likeOp) {
                    $q->where('nomor_paket', $likeOp, "%{$kw}%")
                        ->orWhere('nama_paket', $likeOp, "%{$kw}%")
                        ->orWhere('nomor_surat', $likeOp, "%{$kw}%")
                        ->orWhereHas('permohonan', fn ($pq) => $pq->where('judul_pengadaan', $likeOp, "%{$kw}%"))
                        ->orWhereHas('vendor', fn ($vq) => $vq->where('nama_vendor', $likeOp, "%{$kw}%"));
                });
            }
        }

        if ($request->filled('status')) {
            $query->where('status_paket', $request->input('status'));
        }

        if ($request->filled('jalur_routing')) {
            $query->where('jalur_routing', $request->input('jalur_routing'));
        }

        if ($request->filled('jenis_pengadaan')) {
            $query->where('jenis_pengadaan', $request->input('jenis_pengadaan'));
        }

        $paketList = $query->latest('tanggal_registrasi_paket')->paginate(15)->withQueryString();
        $ppkUsers = User::eligibleForPpk()->get();
        $riwayatPenugasan = $user->hasAnyPermission(['paket.reassign_ppk', 'paket.view_all', 'paket.create'])
            ? AuditLog::with('user')
                ->where('jenis_aksi', 'REASSIGN_PPK')
                ->latest('waktu_log')
                ->take(20)
                ->get()
            : collect();

        $permohonanDisetujui = $user->hasAnyPermission(['paket.create', 'paket.view_all', 'permohonan.split_jenis'])
            ? PermohonanPengadaan::with([
                'unit',
                'ppkAwal',
                'indukSplit',
                'anggaranMak',
                'alokasiMak.anggaranMak',
                'verifikasiParalel.user',
            ])
                ->withoutArchived()
                ->whereIn('status_permohonan', [
                    PermohonanPengadaan::STATUS_DISETUJUI,
                    PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
                ])
                ->where('estimasi_total_pagu', '>', 0)
                ->whereDoesntHave('paketPengadaan')
                ->latest('tanggal_pengajuan')
                ->get()
            : collect();

        $vendors = Vendor::all();

        $paketPerluPerbaikan = PaketPengadaan::with([
            'permohonan.unit',
            'ppkUser',
            'ppUser',
            'vendor',
            'reviuDokumen.user',
        ])
            ->forUser($user)
            ->where('status_paket', 'perlu_perbaikan')
            ->latest()
            ->get();

        return compact('paketList', 'stats', 'ppkUsers', 'riwayatPenugasan', 'permohonanDisetujui', 'vendors', 'paketPerluPerbaikan');
    }

    /**
     * Menyiapkan data permohonan disetujui, kandidat PPK/PP, dan daftar vendor untuk formulir registrasi paket.
     *
     * @return array<string, mixed> Array `permohonanDisetujui`, `ppkUsers`, `ppUsers`, dan `vendors`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->createViewData();`
     */
    public function createViewData(): array
    {
        $this->syncAllPermohonanDisetujuiParalel();

        $permohonanDisetujui = PermohonanPengadaan::with([
            'unit',
            'ppkAwal',
            'indukSplit',
            'anggaranMak',
            'alokasiMak.anggaranMak',
            'verifikasiParalel.user',
        ])
            ->withoutArchived()
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_DISETUJUI,
                PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
            ])
            ->where('estimasi_total_pagu', '>', 0)
            ->whereDoesntHave('paketPengadaan')
            ->get();

        $ppkUsers = User::eligibleForPpk()->get();
        $ppUsers = User::eligibleForPermissions(['reviu.pp'], User::ROLE_PP)->get();
        $vendors = Vendor::orderBy('nama_vendor')->get();

        return compact('permohonanDisetujui', 'ppkUsers', 'ppUsers', 'vendors');
    }

    /**
     * Memuat paket yang hendak disunting beserta daftar PPK, PP, dan vendor aktif.
     *
     * @param  string  $nomorPaket  Primary key `nomor_paket`.
     * @return array<string, mixed> Array `paket`, `ppkUsers`, `ppUsers`, dan `vendors`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->editViewData($nomorPaket);`
     */
    public function editViewData(string $nomorPaket): array
    {
        $paket = PaketPengadaan::with([
            'permohonan.unit',
            'permohonan.anggaranMak',
            'permohonan.verifikasiParalel.user',
            'reviuDokumen.user',
            'ppkUser',
            'ppUser',
            'vendor',
        ])->where('nomor_paket', $nomorPaket)->firstOrFail();

        $ppkUsers = User::eligibleForPpk()->get();
        $ppUsers = User::eligibleForPermissions(['reviu.pp'], User::ROLE_PP)->get();
        $vendors = Vendor::orderBy('nama_vendor')->get();

        return compact('paket', 'ppkUsers', 'ppUsers', 'vendors');
    }

    /**
     * Memuat rincian lengkap paket pengadaan beserta otorisasi `PaketPengadaanPolicy::view`.
     *
     * @param  string  $nomorPaket  Nomor paket pengadaan target.
     * @param  User|null  $user  Pengguna aktif yang diperiksa izin lihatnya.
     * @return array<string, mixed> Array berisi `paket` dan `ppkUsers`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->showViewData($nomorPaket, Auth::user());`
     */
    public function showViewData(string $nomorPaket, ?User $user): array
    {
        $paket = PaketPengadaan::with([
            'permohonan.unit',
            'permohonan.ppkAwal',
            'permohonan.verifikasiParalel.user',
            'ppbjUser',
            'ppkUser',
            'ppUser',
            'vendor',
            'riwayatPpk.ppkLama',
            'riwayatPpk.ppkBaru',
            'riwayatPpk.user',
            'kontrakSpk',
            'penerimaanBarang',
            'pembayaran.memoBayar.user',
            'reviuDokumen.user',
        ])->where('nomor_paket', $nomorPaket)->firstOrFail();

        if ($user && $user->cannot('view', $paket)) {
            abort(403, 'Akses Ditolak: Paket pengadaan ini ditugaskan kepada PPK lain.');
        }

        $ppkUsers = User::eligibleForPpk()->get();

        return compact('paket', 'ppkUsers');
    }

    /**
     * Memuat daftar paket terotorisasi dan daftar kandidat PPK untuk halaman alih tugas PPK.
     *
     * @param  User  $user  Pengguna aktif pemegang izin `paket.reassign_ppk`.
     * @return array<string, mixed> Array `paketList` dan `ppkUsers`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->reassignViewData(Auth::user());`
     */
    public function reassignViewData(User $user): array
    {
        $paketList = PaketPengadaan::with(['ppkUser'])->forUser($user)->get();
        $ppkUsers = User::eligibleForPpk()->get();

        return compact('paketList', 'ppkUsers');
    }

    /**
     * Menyiapkan daftar surat permohonan induk yang telah disetujui dan belum dipaketkan untuk halaman split jenis.
     *
     * @return array<string, mixed> Array `permohonanDisetujui`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->splitJenisViewData();`
     */
    public function splitJenisViewData(): array
    {
        $this->syncAllPermohonanDisetujuiParalel();

        $permohonanDisetujui = PermohonanPengadaan::with(['unit', 'anggaranMak'])
            ->withoutArchived()
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_DISETUJUI,
                PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
            ])
            ->where('estimasi_total_pagu', '>', 0)
            ->whereDoesntHave('paketPengadaan')
            ->latest('tanggal_pengajuan')
            ->get();

        return compact('permohonanDisetujui');
    }

    /**
     * Menyelaraskan status permohonan yang sudah memiliki MAK serta persetujuan Wadir 2 dan PPK agar otomatis muncul di antrean PPBJ.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$queryService->syncAllPermohonanDisetujuiParalel();`
     */
    public function syncAllPermohonanDisetujuiParalel(): void
    {
        // mengecualikan arsip terpecah, berkas revisi, dan berkas berpagu 0 agar induk yang telah dipecah tidak pernah kembali menjadi disetujui.
        $kandidat = PermohonanPengadaan::with(['verifikasiParalel'])
            ->withoutArchived()
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->where('estimasi_total_pagu', '>', 0)
            ->whereNotNull('kode_mak')
            ->where('kode_mak', '!=', '')
            ->get();

        foreach ($kandidat as $p) {
            $verif = $p->verifikasiParalel;
            $perencanaanAcc = $verif->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty() || $p->status_anggaran === 'tersedia';

            $wadirAcc = $verif->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty();

            $ppkAcc = ! empty($p->id_user_ppk_awal) && $verif->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty();

            if ($perencanaanAcc && $wadirAcc && $ppkAcc) {
                $statusLama = $p->status_permohonan;
                $p->status = PermohonanPengadaan::STATUS_DISETUJUI;
                $p->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
                $p->save();

                AuditLog::catat(
                    Auth::id() ?? 1,
                    'AUTO_SYNC_PERSETUJUAN_PARALEL',
                    'permohonan_pengadaan',
                    $p->nomor_surat,
                    $statusLama,
                    PermohonanPengadaan::STATUS_DISETUJUI,
                    'Status permohonan disinkronkan otomatis menjadi Disetujui karena MAK, Wadir 2, dan PPK telah lengkap disetujui.'
                );
            }
        }
    }
}
