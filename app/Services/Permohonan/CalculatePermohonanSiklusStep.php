<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menghitung tahap siklus pengadaan 1-8 beserta status progres pra/pasca-MAK,
 *             status selesai, dan kelayakan penghapusan mandiri oleh pemilik permohonan.
 */

namespace App\Services\Permohonan;

use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;

/**
 * Menentukan posisi tahap siklus 8 langkah PBJ serta predikat progres permohonan.
 *
 * Tujuan: mengisolasi perhitungan stepper 8 tahap agar perubahan aturan status paket, BAST,
 * atau SP2D tidak membengkakkan class model Eloquent `PermohonanPengadaan`.
 *
 * Contoh pemanggilan:
 * `$step = CalculatePermohonanSiklusStep::hitung($permohonan);`
 */
final class CalculatePermohonanSiklusStep
{
    /**
     * menghitung posisi tahap siklus pengadaan (1 sampai 8) dari status teraktual di rantai relasi paket, BAST, dan pembayaran.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target evaluasi.
     * @return int mengembalikan bilangan bulat 1..8 yang menggerakkan komponen stepper 8 siklus di UI tracking.
     *
     * Contoh pemanggilan:
     * `$tahap = CalculatePermohonanSiklusStep::hitung($permohonan);`
     */
    public static function hitung(PermohonanPengadaan $permohonan): int
    {
        $statusPermohonan = strtolower((string) ($permohonan->status_permohonan ?? $permohonan->status ?? 'diajukan'));

        // mengevaluasi dari tahap terjauh (8) mundur ke tahap awal (1) agar progres tertinggi yang sudah tercapai selalu menang.
        if (in_array($statusPermohonan, ['selesai', 'sp2d_lunas', 'cair', PermohonanPengadaan::STATUS_DIPECAH_SELESAI], true)) {
            return 8;
        }

        // menurunkan tahap berkas induk terpecah dari posisi terendah anak-anak pecahannya agar halaman detail induk mencerminkan progres nyata.
        if (in_array($statusPermohonan, [PermohonanPengadaan::STATUS_DIPECAH_MAK, PermohonanPengadaan::STATUS_DIPECAH_PPBJ], true)) {
            $children = $permohonan->relationLoaded('anakSplit')
                ? $permohonan->anakSplit
                : $permohonan->anakSplit()->get();

            if ($children->isNotEmpty()) {
                return (int) $children->map(fn (PermohonanPengadaan $child): int => self::hitung($child))->min();
            }
        }

        $paket = $permohonan->relationLoaded('paketPengadaan')
            ? ($permohonan->paketPengadaan->first() ?? $permohonan->paket)
            : ($permohonan->paket ?? $permohonan->paketPengadaan()->first());

        if ($paket) {
            $pembayaran = $paket->relationLoaded('pembayaran')
                ? $paket->pembayaran->first()
                : $paket->pembayaran()->first();

            if ($pembayaran) {
                $cair = $pembayaran->relationLoaded('transaksiPencairan')
                    ? $pembayaran->transaksiPencairan
                    : $pembayaran->transaksiPencairan()->first();

                if ($cair || in_array(strtolower((string) $pembayaran->status_pembayaran), ['lunas', 'selesai', 'cair'], true)) {
                    return 8;
                }

                return 7;
            }

            $penerimaanList = $paket->relationLoaded('penerimaanBarang')
                ? $paket->penerimaanBarang
                : $paket->penerimaanBarang()->get();

            $hasBastSah = $penerimaanList->contains(
                fn ($item): bool => in_array((string) $item->status_fisik, ['terima', 'diterima_lengkap', 'sesuai'], true)
                    && ! empty($item->ttd_digital_bast)
            );

            if ($hasBastSah) {
                return 7;
            }

            $hasReminders = $paket->relationLoaded('reminders')
                ? $paket->reminders->isNotEmpty()
                : $paket->reminders()->exists();

            if ($penerimaanList->isNotEmpty() || $hasReminders || in_array(strtolower((string) $paket->status_paket), ['pengiriman', 'pemeriksaan_fisik', 'proses_penerimaan', 'penerimaan_pending', 'penerimaan_tidak_sesuai'], true)) {
                return 6;
            }

            $spk = $paket->relationLoaded('kontrakSpk')
                ? $paket->kontrakSpk
                : $paket->kontrakSpk()->first();

            // menganggap Belanja Langsung <=50jt yang sudah punya nomor kwitansi belanja setara Tahap 5 meski tanpa Kontrak/SPK.
            $isBelanjaLangsungSelesai = ($paket->jalur_routing === PaketPengadaan::ROUTING_LANGSUNG || (float) ($paket->nilai_hps ?? 0) <= 50000000)
                && ! empty($paket->nomor_kwitansi_belanja);

            if ($spk || $isBelanjaLangsungSelesai || in_array(strtolower((string) $paket->status_paket), [
                'disetujui_ppk_siap_belanja_pp',
                'siap_upload_dokumen_ppbj',
                'spk_terbit',
                'belanja_langsung',
                'belanja_langsung_selesai',
                'kontrak',
                'surat_pesanan_terbit',
                'surat_kontrak_terbit',
            ], true)) {
                return 5;
            }

            $reviu = $paket->relationLoaded('reviuDokumen')
                ? $paket->reviuDokumen->first()
                : $paket->reviuDokumen()->first();

            if ($reviu || in_array(strtolower((string) $paket->status_paket), [
                'menunggu_approval_ppk',
                'reviu_dokumen',
                'reviu_dokumen_disetujui',
                'menunggu_reviu_pp',
                'menunggu_reviu_ppk',
                'perlu_perbaikan',
            ], true)) {
                return 4;
            }

            return 3;
        }

        if (self::isDiajukanPraMak($permohonan)) {
            return 1;
        }

        // menahan status verifikasi awal di Tahap 2 agar pengisian kode MAK oleh Perencanaan sebelum persetujuan Wadir 2 tidak melompat ke Tahap 3.
        $tahap2Statuses = [
            'reviu_paralel',
            'menunggu_bidang_2',
            'cek_mak_perencanaan',
            'menunggu_acc_wadir_ppk',
            'pending_anggaran',
            'hold',
            'perlu_revisi',
            'revisi',
            'ditolak',
        ];

        if (in_array($statusPermohonan, $tahap2Statuses, true)) {
            return 2;
        }

        if (in_array($statusPermohonan, ['disetujui', 'diproses_ppbj', 'paket_terdaftar', 'disetujui_wadir2_dan_ppk'], true)) {
            return 3;
        }

        if (self::hasMakOrVerificationProgress($permohonan)) {
            return 2;
        }

        return 1;
    }

    /**
     * mengecek apakah usulan sudah memperoleh penetapan MAK, keputusan verifikasi non-menunggu, atau paket pengadaan.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true jika anggaran MAK, keputusan verifikator, atau paket sudah terbentuk.
     *
     * Contoh pemanggilan:
     * `if (CalculatePermohonanSiklusStep::hasMakOrVerificationProgress($permohonan)) { ... }`
     */
    public static function hasMakOrVerificationProgress(PermohonanPengadaan $permohonan): bool
    {
        if (! empty($permohonan->kode_mak)) {
            return true;
        }

        $hasAlokasi = $permohonan->relationLoaded('alokasiMak')
            ? $permohonan->alokasiMak->isNotEmpty()
            : $permohonan->alokasiMak()->exists();
        if ($hasAlokasi) {
            return true;
        }

        $hasPaket = $permohonan->relationLoaded('paketPengadaan')
            ? $permohonan->paketPengadaan->isNotEmpty()
            : $permohonan->paketPengadaan()->exists();
        if ($hasPaket) {
            return true;
        }

        $verifikasiList = $permohonan->relationLoaded('verifikasiParalel')
            ? $permohonan->verifikasiParalel
            : $permohonan->verifikasiParalel()->get();

        // mengabaikan baris inisialisasi 'menunggu' agar permohonan baru sebelum dicek Perencanaan tetap berstatus Diajukan.
        return $verifikasiList->contains(
            fn (VerifikasiParalel $vp): bool => ! in_array(strtolower((string) $vp->status_keputusan), ['menunggu', ''], true)
        );
    }

    /**
     * mengecek apakah permohonan masih berada di tahap pengajuan awal sebelum penetapan pos anggaran MAK.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true bila status masih awal dan belum ada penetapan MAK atau keputusan verifikasi.
     *
     * Contoh pemanggilan:
     * `if (CalculatePermohonanSiklusStep::isDiajukanPraMak($permohonan)) { ... }`
     */
    public static function isDiajukanPraMak(PermohonanPengadaan $permohonan): bool
    {
        $status = strtolower(trim((string) ($permohonan->status_permohonan ?? $permohonan->status ?? 'diajukan')));

        if (! in_array($status, [
            PermohonanPengadaan::STATUS_DIAJUKAN,
            'draft',
            PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
            PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
        ], true)) {
            return false;
        }

        return ! self::hasMakOrVerificationProgress($permohonan);
    }

    /**
     * mengecek apakah permohonan pengadaan telah selesai sepenuhnya hingga tahap akhir.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true bila status permohonan menandakan pengadaan tuntas.
     *
     * Contoh pemanggilan:
     * `if (CalculatePermohonanSiklusStep::isSelesaiStatus($permohonan)) { ... }`
     */
    public static function isSelesaiStatus(PermohonanPengadaan $permohonan): bool
    {
        $status = strtolower(trim((string) ($permohonan->status_permohonan ?? $permohonan->status ?? '')));

        return in_array($status, [
            PermohonanPengadaan::STATUS_SELESAI,
            PermohonanPengadaan::STATUS_DIPECAH_SELESAI,
            'sp2d_lunas',
            'cair',
        ], true);
    }

    /**
     * menentukan apakah pemilik permohonan tanpa izin admin boleh menghapus permohonannya sendiri.
     *
     * Tujuan: hanya mengizinkan penghapusan pada tahap Diajukan sebelum penetapan MAK
     * atau setelah Selesai agar alokasi anggaran dan proses yang sedang berjalan tetap terjaga.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true jika status permohonan berada di Diajukan (pra-MAK) atau Selesai.
     *
     * Contoh pemanggilan:
     * `if (CalculatePermohonanSiklusStep::canBeDeletedByOwner($permohonan)) { ... }`
     */
    public static function canBeDeletedByOwner(PermohonanPengadaan $permohonan): bool
    {
        return self::isDiajukanPraMak($permohonan) || self::isSelesaiStatus($permohonan);
    }
}
