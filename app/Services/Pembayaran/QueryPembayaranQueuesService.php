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
     * @return array<string, mixed> Array `bastSiapBayar`, `pembayaranList`, `memoMenungguReview`, `siapTerbitkanSpp`, `siapCairKeuangan`, `transaksiList`, `pembayaranDitolakList`, dan `user`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->indexViewData(Auth::user());`
     */
    public function indexViewData(?User $user): array
    {
        // 1. paket dengan BAST selesai yang siap diajukan berkas pembayaran oleh PPBJ.
        $bastSiapBayar = PenerimaanBarang::with(['paket.kontrakSpk.vendor', 'paket.kontrak.vendor', 'paket.vendor', 'paket.permohonan.unit', 'fotoDokumentasi'])
            ->where('status_fisik', 'terima')
            ->whereDoesntHave('paket.pembayaran')
            ->latest('tanggal_penerimaan')
            ->get();

        // 2. daftar pengajuan pembayaran SPP lengkap.
        $pembayaranList = Pembayaran::with(['paket.kontrakSpk', 'paket.kontrak.vendor', 'paket.vendor', 'pengaju', 'memoBayar.user', 'transaksiPencairan'])
            ->latest('tanggal_pengajuan')
            ->paginate(15);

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
                    'pembayaran.memoBayar',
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
        $siapTerbitkanSpp = Pembayaran::with(['paket.kontrakSpk', 'paket.kontrak.vendor', 'memoBayar'])
            ->where('status_pembayaran', 'reviu_memo')
            ->get()
            ->filter(function ($p) {
                return $p->memoBayar->count() >= 2 && $p->memoBayar->where('status_memo', '!=', 'disetujui')->count() === 0;
            });

        // 5. pembayaran dengan SPP terbit yang siap dicairkan oleh Keuangan.
        $siapCairKeuangan = Pembayaran::with([
            'paket.kontrakSpk.vendor',
            'paket.kontrak.vendor',
            'paket.vendor',
            'paket.penerimaanBarang.fotoDokumentasi',
            'memoBayar.user',
            'pengaju.unit',
        ])
            ->where('status_pembayaran', 'perintah_bayar')
            ->get();

        // 6. daftar transaksi SP2D yang telah dicairkan oleh Keuangan.
        $transaksiList = TransaksiPencairan::with(['pembayaran.paket', 'user'])->latest('tanggal_transfer')->paginate(15);

        // 7. berkas pembayaran yang ditolak untuk diperbaiki oleh PPBJ.
        $pembayaranDitolakList = Pembayaran::with(['paket.kontrakSpk', 'paket.kontrak.vendor', 'paket.vendor', 'memoBayar.user'])
            ->where('status_pembayaran', 'ditolak')
            ->latest('updated_at')
            ->get();

        return compact(
            'bastSiapBayar',
            'pembayaranList',
            'memoMenungguReview',
            'siapTerbitkanSpp',
            'siapCairKeuangan',
            'transaksiList',
            'pembayaranDitolakList',
            'user'
        );
    }
}
