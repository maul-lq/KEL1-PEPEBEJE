<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun daftar 7 antrean pembayaran pengadaan (siap bayar BAST, reviu memo paralel, siap terbit SPP, siap cair SP2D, ditolak, dan transaksi lunas).
 */

namespace App\Services\Pembayaran;

use App\Models\MemoBayar;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\TransaksiPencairan;
use App\Models\User;

/**
 * Layanan Kueri Antrean Pembayaran & Pencairan SP2D
 *
 * Memisahkan pembangunan ketujuh antrean tahap pembayaran dari `PembayaranController` agar visibilitas
 * berkas Wadir II/PPK, PPBJ, dan Keuangan tetap konsisten dan terisolasi.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Peta variabel view untuk `pembayaran.index`.
 *
 * Contoh pemanggilan:
 * `$data = app(QueryPembayaranQueuesService::class)->indexViewData($user);`
 */
class QueryPembayaranQueuesService
{
    /**
     * Mengumpulkan seluruh antrean pengajuan, memo bayar paralel, SPP siap terbit, antrean SP2D, dan riwayat lunas.
     *
     * @param  User|null  $user  Pengguna aktif yang menentukan antrean memo Wadir II dan/atau PPK miliknya.
     * @return array<string, mixed> Array `bastSiapBayar`, `totalTagihan`, `memoMenungguReview`, `siapTerbitkanSpp`, `siapCairKeuangan`, `transaksiList`, dan `pembayaranDitolakList`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->indexViewData(Auth::user());`
     */
    public function indexViewData(?User $user): array
    {
        // 1. paket dengan BAST selesai yang masih memiliki sisa plafon pembayaran (mendukung multi-termin hingga 100% nilai kontrak).
        $bastSiapBayar = PenerimaanBarang::with(['paket.kontrakSpk.vendor', 'paket.vendor', 'paket.pembayaran', 'fotoDokumentasi'])
            ->where('status_fisik', 'terima')
            ->latest('tanggal_penerimaan')
            ->get()
            ->unique('nomor_paket')
            ->map(function (PenerimaanBarang $bast): PenerimaanBarang {
                $pkt = $bast->paket;
                $batasTotal = round((float) ($pkt?->kontrakSpk?->nilai_kontrak ?: ($pkt?->nominal_harga_akhir ?: ($pkt?->nilai_hps ?: 0))), 2);
                $pembayaranAktif = $pkt
                    ? $pkt->pembayaran->where('status_pembayaran', '!=', Pembayaran::STATUS_DITOLAK)
                    : collect();
                $sudahDiajukan = round((float) $pembayaranAktif->sum('nominal_pengajuan'), 2);
                $sisaBatas = max(0.0, round($batasTotal - $sudahDiajukan, 2));
                $nextTermin = ((int) ($pembayaranAktif->max('tahap_termin') ?? 0)) + 1;

                $bast->setAttribute('batas_total_paket', $batasTotal);
                $bast->setAttribute('sudah_diajukan_nominal', $sudahDiajukan);
                $bast->setAttribute('sisa_batas_nominal', $sisaBatas);
                $bast->setAttribute('tahap_termin_berikutnya', $nextTermin);

                return $bast;
            })
            ->filter(function (PenerimaanBarang $bast): bool {
                if ($bast->paket === null || (float) $bast->getAttribute('sisa_batas_nominal') < 0.01) {
                    return false;
                }

                // menyembunyikan paket dari Panel 1 selama masih ada berkas pembayaran berstatus ditolak agar PPBJ memperbaikinya di Panel Ditolak tanpa membuat pengajuan ganda.
                return ! $bast->paket->pembayaran->contains('status_pembayaran', Pembayaran::STATUS_DITOLAK);
            })
            ->values();

        // 2. jumlah seluruh pengajuan pembayaran untuk kartu KPI tanpa memuat relasi berat yang tidak dirender.
        $totalTagihan = Pembayaran::count();

        // 3. disposisi memo menunggu persetujuan paralel Wadir II & PPK.
        $memoMenungguReview = collect();
        if ($user) {
            $canWadir = $user->hasPermission('pembayaran.memo_wadir2');
            $canPpk = $user->hasPermission('pembayaran.memo_ppk');

            if ($canWadir || $canPpk) {
                $memoMenungguReview = MemoBayar::with([
                    'pembayaran.paket.kontrakSpk',
                    'pembayaran.paket.penerimaanBarang',
                    'pembayaran.paket.vendor',
                ])
                    ->where('status_memo', 'menunggu')
                    ->where(function ($query) use ($canWadir, $canPpk, $user) {
                        if ($canWadir) {
                            $query->orWhere(function ($sub) {
                                $sub->where('role_approver', 'wadir_2');
                            });
                        }
                        if ($canPpk) {
                            $query->orWhere(function ($sub) use ($user) {
                                $sub->where('role_approver', 'ppk')
                                    ->where(function ($idQ) use ($user) {
                                        $idQ->where('id_user', $user->id_user)->orWhereNull('id_user');
                                    });
                            });
                        }
                    })
                    ->get();
            }
        }

        // 4. pembayaran yang seluruh memo-nya sudah disetujui dan siap diterbitkan SPP oleh PPBJ.
        $siapTerbitkanSpp = Pembayaran::with(['paket.kontrakSpk.vendor', 'paket.vendor', 'paket.penerimaanBarang', 'memoBayar'])
            ->where('status_pembayaran', 'reviu_memo')
            ->get()
            ->filter(function ($p) {
                return $p->memoBayar->count() >= 2 && $p->memoBayar->where('status_memo', '!=', 'disetujui')->count() === 0;
            });

        // 5. pembayaran dengan SPP terbit yang siap dicairkan oleh Keuangan.
        $siapCairKeuangan = Pembayaran::with([
            'paket.kontrakSpk.vendor',
            'paket.vendor',
            'paket.penerimaanBarang',
            'memoBayar',
        ])
            ->where('status_pembayaran', 'perintah_bayar')
            ->get();

        // 6. daftar transaksi SP2D yang telah dicairkan oleh Keuangan.
        $transaksiList = TransaksiPencairan::with(['pembayaran'])->latest('tanggal_transfer')->paginate(15);

        // 7. berkas pembayaran yang ditolak untuk diperbaiki oleh PPBJ.
        $pembayaranDitolakList = Pembayaran::with(['paket.vendor', 'memoBayar'])
            ->where('status_pembayaran', 'ditolak')
            ->latest('updated_at')
            ->get();

        return compact(
            'bastSiapBayar',
            'totalTagihan',
            'memoMenungguReview',
            'siapTerbitkanSpp',
            'siapCairKeuangan',
            'transaksiList',
            'pembayaranDitolakList'
        );
    }
}
