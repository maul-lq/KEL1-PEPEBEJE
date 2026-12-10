<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun query daftar Kontrak/SPK, paket siap kontrak, antrean monitoring PP, dan persetujuan dokumen PPK berbasis isolasi RBAC.
 */

namespace App\Services\Kontrak;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\User;
use App\Models\Vendor;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Kueri Halaman Kontrak/SPK, Monitoring PP, & Persetujuan PPK
 *
 * Memisahkan pembangunan query berlingkup RBAC untuk `kontrak.index`, `pp.monitoring`, dan `ppk.persetujuan-dokumen`
 * dari `KontrakSPKController` tanpa mengubah struktur data view.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Peta array variabel siap render untuk ketiga view kontrak dan reviu.
 *
 * Contoh pemanggilan:
 * `$data = app(QueryKontrakAndReviuService::class)->kontrakIndexData($request, $user);`
 */
class QueryKontrakAndReviuService
{
    /**
     * Menyiapkan daftar kontrak aktif, paket > Rp50 juta siap kontrak, antrean reviu PP/PPK, dan statistik ringkas.
     *
     * @param  Request  $request  Query pencarian `q`/`search` dan filter `status_spk`.
     * @param  User  $user  Pengguna aktif yang dievaluasi izin dan isolasi kepemilikannya.
     * @return array<string, mixed> Array `paketSiapSpk`, `kontrakList`, `vendors`, `paketReviu`, `paketReviuAksi`, dan `stats`.
     *
     * Contoh pemanggilan:
     * `$data = $service->kontrakIndexData($request, Auth::user());`
     */
    public function kontrakIndexData(Request $request, User $user): array
    {
        $canReviuPp = $user->hasPermission('reviu.pp');
        $canReviuPpk = $user->hasPermission('reviu.ppk');
        $canMonitorPp = $user->canMonitorPp();
        $canCreateSpk = $user->hasPermission('spk.create');
        $canTabReviu = $canReviuPp || $canReviuPpk || $canMonitorPp;
        $hasViewAllPaket = $user->hasPermission('paket.view_all');

        $siapSpkStatuses = [
            PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
            'reviu_dokumen_disetujui',
            'disetujui',
        ];

        // hanya memuat relasi vendor yang dibaca saat prefill formulir kontrak, sehingga menghindari query relasi lain yang tidak ditampilkan.
        $paketSiapSpkQuery = PaketPengadaan::with(['vendor'])
            ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG)
            ->whereIn('status_paket', $siapSpkStatuses)
            ->doesntHave('kontrakSpk');
        $this->applyKontrakScope($paketSiapSpkQuery, $user);

        $paketSiapSpk = $paketSiapSpkQuery->get()
            ->filter(fn (PaketPengadaan $pkt) => (float) $pkt->nilai_hps > 50000000)
            ->values();

        $vendors = $canCreateSpk ? Vendor::orderBy('nama_vendor')->get() : collect();

        $kontrakBaseQuery = KontrakSPK::with(['paket.vendor', 'paket.ppkUser'])
            ->whereHas('paket', function (Builder $q) use ($user): void {
                $q->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG);
                $this->applyKontrakScope($q, $user);
            });

        $totalSpkStats = (clone $kontrakBaseQuery)->count();
        $totalNilaiStats = (float) (clone $kontrakBaseQuery)->sum('nilai_kontrak');

        $kontrakQuery = clone $kontrakBaseQuery;

        if ($request->filled('q') || $request->filled('search')) {
            $kw = trim((string) $request->input('q', $request->input('search')));
            if ($kw !== '') {
                $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $kontrakQuery->where(function ($q) use ($kw, $likeOp) {
                    $q->where('nomor_spk', $likeOp, "%{$kw}%")
                        ->orWhere('nomor_paket', $likeOp, "%{$kw}%")
                        ->orWhereHas('vendor', function ($vq) use ($kw, $likeOp) {
                            $vq->where('nama_vendor', $likeOp, "%{$kw}%");
                        });
                });
            }
        }

        if ($request->filled('status_spk')) {
            $kontrakQuery->where('status_spk', $request->input('status_spk'));
        }

        $kontrakList = $kontrakQuery->latest()->paginate(15)->withQueryString();

        $paketReviu = collect();
        $paketReviuAksi = collect();

        if ($canTabReviu) {
            $reviuQuery = PaketPengadaan::with(['permohonan.unit', 'permohonan.user', 'permohonan.dokumen', 'ppkUser', 'ppUser', 'reviuDokumen'])
                ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG);
            $this->applyKontrakScope($reviuQuery, $user);

            // tampilkan hanya jalur PP bila pengguna cuma memiliki izin monitoring PP tanpa reviu/paket.view_all.
            if ($canMonitorPp && ! $canReviuPp && ! $canReviuPpk && ! $hasViewAllPaket) {
                $reviuQuery->where('jalur_routing', PaketPengadaan::ROUTING_PP);
            }

            $paketReviu = $reviuQuery->whereIn('status_paket', [
                'terdaftar',
                'reviu_dokumen',
                'perlu_perbaikan',
                PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
                PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                'reviu_dokumen_disetujui',
                PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            ])->get();

            if ($canReviuPp || $canReviuPpk) {
                $paketReviuAksi = $paketReviu->filter(function (PaketPengadaan $pkt) use ($user, $canReviuPp, $canReviuPpk, $hasViewAllPaket): bool {
                    $eligiblePp = $canReviuPp
                        && in_array($pkt->status_paket, ['terdaftar', 'reviu_dokumen'], true)
                        && ($pkt->jalur_routing === PaketPengadaan::ROUTING_PP || (int) $pkt->id_user_pp === (int) $user->id_user);

                    $eligiblePpk = $canReviuPpk
                        && $pkt->status_paket === PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK
                        && ($hasViewAllPaket || (int) $pkt->id_user_ppk === (int) $user->id_user);

                    return $eligiblePp || $eligiblePpk;
                })->values();
            }
        }

        $stats = [
            'total_spk' => $totalSpkStats,
            'antrean_reviu' => ($canReviuPp || $canReviuPpk) ? $paketReviuAksi->count() : $paketReviu->count(),
            'siap_spk' => $paketSiapSpk->count(),
            'total_nilai' => $totalNilaiStats,
        ];

        return compact(
            'paketSiapSpk',
            'kontrakList',
            'vendors',
            'paketReviu',
            'paketReviuAksi',
            'stats'
        );
    }

    /**
     * Menyiapkan dashboard pemantauan aktivitas Pejabat Pengadaan (PP) khusus jalur Rp50jt-200jt lengkap dengan KPI.
     *
     * @param  Request  $request  Filter pencarian `q`/`keyword` dan `status`.
     * @return array<string, mixed> Array variabel untuk `pp.monitoring`.
     *
     * Contoh pemanggilan:
     * `$data = $service->monitorPpData($request);`
     */
    public function monitorPpData(Request $request): array
    {
        $query = PaketPengadaan::with([
            'permohonan.unit',
            'ppUser',
            'ppkUser',
            'vendor',
            'reviuDokumen',
        ])->where('jalur_routing', PaketPengadaan::ROUTING_PP);

        $searchKw = trim((string) ($request->filled('q') ? $request->input('q') : $request->input('keyword', '')));
        if ($searchKw !== '') {
            $likeOp = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($searchKw, $likeOp) {
                $q->where('nomor_paket', $likeOp, "%{$searchKw}%")
                    ->orWhere('nama_paket', $likeOp, "%{$searchKw}%")
                    ->orWhereHas('vendor', fn ($vq) => $vq->where('nama_vendor', $likeOp, "%{$searchKw}%"))
                    ->orWhereHas('ppUser', fn ($pq) => $pq->where('nama', $likeOp, "%{$searchKw}%"));
            });
        }

        if ($request->filled('status')) {
            $query->where('status_paket', $request->status);
        }

        $paketPpList = $query->latest('tanggal_registrasi_paket')->paginate(15)->withQueryString();
        $totalPaketPp = PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)->count();
        $paketMenungguReviu = PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)
            ->whereIn('status_paket', ['terdaftar', 'reviu_dokumen', 'perlu_perbaikan'])
            ->count();
        $paketSelesaiReviu = PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)
            ->whereIn('status_paket', [
                PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
                PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                'spk_terbit',
                'penerimaan_selesai',
                'selesai',
            ])->count();
        $totalPaguPp = (float) PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)->sum('nilai_hps');
        $totalNegosiasiPp = (float) PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)->whereNotNull('nominal_harga_akhir')->sum('nominal_harga_akhir');

        return compact(
            'paketPpList',
            'totalPaketPp',
            'paketMenungguReviu',
            'paketSelesaiReviu',
            'totalPaguPp',
            'totalNegosiasiPp'
        );
    }

    /**
     * Menyiapkan antrean dan riwayat persetujuan dokumen pengadaan PPK terisolasi per akun PPK.
     *
     * @param  User  $user  Akun PPK aktif pemegang izin `reviu.ppk`.
     * @return array<string, mixed> Array berisi `paketAntrean`, `riwayatDisetujui`, dan `riwayatDitolak`.
     *
     * Contoh pemanggilan:
     * `$data = $service->persetujuanDokumenPpkData(Auth::user());`
     */
    public function persetujuanDokumenPpkData(User $user): array
    {
        $baseQuery = PaketPengadaan::query();

        if (! $user->hasPermission('paket.view_all')) {
            $baseQuery->where('id_user_ppk', $user->id_user);
        }

        // memuat relasi lengkap (termasuk ppbjUser & reviuDokumen.user) khusus kartu antrean agar tidak memicu N+1 tanpa membebani tabel riwayat.
        $paketAntrean = (clone $baseQuery)
            ->with([
                'permohonan.unit',
                'permohonan.user',
                'permohonan.dokumen',
                'ppUser',
                'ppkUser',
                'ppbjUser',
                'reviuDokumen.user',
            ])
            ->where('status_paket', PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
            ->latest('tanggal_registrasi_paket')
            ->get();

        // menyertakan seluruh status hilir pasca-persetujuan PPK agar paket yang sedang diperiksa fisik atau dibayar tetap tercatat pada riwayat disetujui.
        $riwayatDisetujui = (clone $baseQuery)
            ->with(['permohonan.unit'])
            ->whereIn('status_paket', [
                PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
                'spk_terbit',
                'pemeriksaan_fisik',
                'penerimaan_pending',
                'penerimaan_tidak_sesuai',
                'penerimaan_selesai',
                'pengajuan_pembayaran',
                'perintah_bayar',
                'selesai',
            ])
            ->latest('updated_at')
            ->take(15)
            ->get();

        $riwayatDitolak = (clone $baseQuery)
            ->with(['permohonan.unit'])
            ->where('status_paket', 'perlu_perbaikan')
            ->latest('updated_at')
            ->take(15)
            ->get();

        return compact('paketAntrean', 'riwayatDisetujui', 'riwayatDitolak');
    }

    /**
     * Menerapkan isolasi query `PaketPengadaan` secara kumulatif dari izin RBAC pengguna.
     *
     * @param  Builder  $query  Query builder paket yang dimodifikasi di tempat.
     * @param  User  $user  Pengguna aktif yang diperiksa izinnya.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->applyKontrakScope($query, $user);`
     */
    public function applyKontrakScope(Builder $query, User $user): void
    {
        if ($user->hasPermission('paket.view_all')) {
            return;
        }

        $canReviuPpk = $user->hasPermission('reviu.ppk');
        $canReviuPp = $user->hasPermission('reviu.pp');
        $canMonitorPp = $user->canMonitorPp();
        $canCreateSpk = $user->hasPermission('spk.create');

        $query->where(function (Builder $q) use ($user, $canReviuPpk, $canReviuPp, $canMonitorPp, $canCreateSpk): void {
            if ($canReviuPpk) {
                $q->orWhere(function (Builder $sub) use ($user): void {
                    $sub->where('id_user_ppk', $user->id_user)
                        ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG);
                });
            }

            if ($canReviuPp || $canMonitorPp) {
                $q->orWhere('jalur_routing', PaketPengadaan::ROUTING_PP);
                if ($canReviuPp) {
                    $q->orWhere('id_user_pp', $user->id_user);
                }
            }

            if ($canCreateSpk) {
                $q->orWhere('id_user_ppbj', $user->id_user);
            }

            if (! $canReviuPpk && ! $canReviuPp && ! $canMonitorPp && ! $canCreateSpk) {
                $q->whereRaw('1 = 0');
            }
        });
    }
}
