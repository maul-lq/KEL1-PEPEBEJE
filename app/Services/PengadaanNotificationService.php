<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Fasade PengadaanNotificationService ini mengorkestrasi pengiriman notifikasi personal dan email otomatis via layanan modular domain `App\Services\Notifikasi`.
 */

namespace App\Services;

use App\Models\AnggaranMAK;
use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Services\Notifikasi\NotificationChannelDispatcher;
use App\Services\Notifikasi\PengadaanExecutionNotifier;
use App\Services\Notifikasi\PermohonanLifecycleNotifier;
use App\Services\Notifikasi\ResolveNotificationRecipientsService;
use Illuminate\Support\Collection;

/**
 * Layanan Orkestrasi Notifikasi Pengadaan (PengadaanNotificationService)
 *
 * menyediakan satu fasad kompatibel bagi seluruh controller dan observer agar pemanggilan metode
 * semantik per peristiwa tidak berubah sementara logika internal dipecah ke modul domain Notifikasi.
 *
 * Parameter konstruktor: `$dispatcher`, `$permohonanNotifier`, `$executionNotifier` (opsional via DI).
 * Nilai kembali         : Instance fasad layanan notifikasi pengadaan.
 *
 * Contoh pemanggilan:
 * `$this->notificationService->notifyPengajuanBaru($permohonan);`
 */
class PengadaanNotificationService
{
    public const ROLE_PERMISSION_MAP = ResolveNotificationRecipientsService::ROLE_PERMISSION_MAP;

    private NotificationChannelDispatcher $dispatcher;

    private PermohonanLifecycleNotifier $permohonanNotifier;

    private PengadaanExecutionNotifier $executionNotifier;

    public function __construct(
        ?NotificationChannelDispatcher $dispatcher = null,
        ?PermohonanLifecycleNotifier $permohonanNotifier = null,
        ?PengadaanExecutionNotifier $executionNotifier = null
    ) {
        $this->dispatcher = $dispatcher ?? new NotificationChannelDispatcher;
        $this->permohonanNotifier = $permohonanNotifier ?? new PermohonanLifecycleNotifier($this->dispatcher);
        $this->executionNotifier = $executionNotifier ?? new PengadaanExecutionNotifier($this->dispatcher);
    }

    /**
     * mencari seluruh akun pengguna aktif yang mengemban peran logis tertentu atau memiliki permission RBAC padanannya.
     *
     * @param  string|array<int, string>  $roles  menerima satu slug peran atau array slug peran sasaran notifikasi.
     * @return Collection<int, User> mengembalikan koleksi model User aktif.
     */
    public static function resolveActiveUsersByLogicalRoles(string|array $roles): Collection
    {
        return ResolveNotificationRecipientsService::byLogicalRoles($roles);
    }

    public function kirimKeUser(User|int $user, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): NotifikasiUser
    {
        return $this->dispatcher->kirimKeUser($user, $judul, $pesan, $tipe, $nomorPaket);
    }

    public function kirimKePeran(string|array $roles, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): Collection
    {
        return $this->dispatcher->kirimKePeran($roles, $judul, $pesan, $tipe, $nomorPaket);
    }

    public function kirimKeIzin(string|array $permissions, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): Collection
    {
        return $this->dispatcher->kirimKeIzin($permissions, $judul, $pesan, $tipe, $nomorPaket);
    }

    public function notifyPengajuanBaru(PermohonanPengadaan $permohonan): void
    {
        $this->permohonanNotifier->notifyPengajuanBaru($permohonan);
    }

    public function notifyPengajuanRevisi(PermohonanPengadaan $permohonan): void
    {
        $this->permohonanNotifier->notifyPengajuanRevisi($permohonan);
    }

    public function notifyRevisiKePerencanaan(PermohonanPengadaan $permohonan): void
    {
        $this->permohonanNotifier->notifyRevisiKePerencanaan($permohonan);
    }

    public function notifyMemoCekMak(PermohonanPengadaan $permohonan, ?string $nomorMemo = null, ?string $catatan = null): void
    {
        $this->permohonanNotifier->notifyMemoCekMak($permohonan, $nomorMemo, $catatan);
    }

    public function notifyDiteruskanStaffB2(PermohonanPengadaan $permohonan, ?string $catatan = null): void
    {
        $this->permohonanNotifier->notifyMemoCekMak($permohonan, $permohonan->nomor_memo_cek_mak, $catatan);
    }

    public function notifyKeputusanWadir2(PermohonanPengadaan $permohonan, string $keputusan, ?string $catatan = null): void
    {
        $this->permohonanNotifier->notifyKeputusanWadir2($permohonan, $keputusan, $catatan);
    }

    public function notifyKeputusanPpkAwal(PermohonanPengadaan $permohonan, string $keputusan, ?string $catatan = null): void
    {
        $this->permohonanNotifier->notifyKeputusanPpkAwal($permohonan, $keputusan, $catatan);
    }

    public function notifyAlokasiMak(PermohonanPengadaan $permohonan, AnggaranMAK $mak, string $keputusan, ?string $catatan = null): void
    {
        $this->permohonanNotifier->notifyAlokasiMak($permohonan, $mak, $keputusan, $catatan);
    }

    public function notifyPersetujuanPenuh(PermohonanPengadaan $permohonan, ?string $kodeMak = null): void
    {
        $this->permohonanNotifier->notifyPersetujuanPenuh($permohonan, $kodeMak);
    }

    public function notifyPendaftaranPaket(PaketPengadaan $paket): void
    {
        $this->executionNotifier->notifyPendaftaranPaket($paket);
    }

    public function notifyReassignPpk(PaketPengadaan $paket, User $ppkBaru, ?string $alasan = null): void
    {
        $this->executionNotifier->notifyReassignPpk($paket, $ppkBaru, $alasan);
    }

    public function notifyReviuDokumen(PaketPengadaan $paket, string $statusReviu, ?string $catatan = null): void
    {
        $this->executionNotifier->notifyReviuDokumen($paket, $statusReviu, $catatan);
    }

    public function notifyReviewPpKePpk(PaketPengadaan $paket, ?string $catatan = null): void
    {
        $this->executionNotifier->notifyReviewPpKePpk($paket, $catatan);
    }

    public function notifyApprovalPpkKePp(PaketPengadaan $paket): void
    {
        $this->executionNotifier->notifyApprovalPpkKePp($paket);
    }

    public function notifySiapUploadDokumenPpbj(PaketPengadaan $paket, string $rolePelaksana): void
    {
        $this->executionNotifier->notifySiapUploadDokumenPpbj($paket, $rolePelaksana);
    }

    public function notifyPenerbitanKontrak(KontrakSPK $kontrak): void
    {
        $this->executionNotifier->notifyPenerbitanKontrak($kontrak);
    }

    public function notifyPenerimaanBarang(PenerimaanBarang $bast): void
    {
        $this->executionNotifier->notifyPenerimaanBarang($bast);
    }

    /**
     * meneruskan pengiriman notifikasi klaim garansi barang tidak sesuai ke Unit Pengadaan dan unit pemohon.
     *
     * @param  PenerimaanBarang  $bast  catatan pemeriksaan fisik berstatus tidak sesuai.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->notificationService->notifyBarangTidakSesuai($penerimaan);`
     */
    public function notifyBarangTidakSesuai(PenerimaanBarang $bast): void
    {
        $this->executionNotifier->notifyBarangTidakSesuai($bast);
    }

    public function notifyPengajuanBayar(Pembayaran $pembayaran, ?MemoBayar $memoLevel1 = null, ?MemoBayar $memoLevel2 = null): void
    {
        $this->executionNotifier->notifyPengajuanBayar($pembayaran, $memoLevel1, $memoLevel2);
    }

    public function notifyApproveMemoBayar(MemoBayar $memo): void
    {
        $this->executionNotifier->notifyApproveMemoBayar($memo);
    }

    public function notifyTerbitkanSpp(Pembayaran $pembayaran): void
    {
        $this->executionNotifier->notifyTerbitkanSpp($pembayaran);
    }

    public function notifyPencairanSp2d(TransaksiPencairan $transaksi): void
    {
        $this->executionNotifier->notifyPencairanSp2d($transaksi);
    }
}
