<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengevaluasi hak aksi paralel (Perencanaan alokasi MAK, keputusan Wadir II,
 *             dan persetujuan awal PPK terpilih) berdasarkan status terkini permohonan.
 */

namespace App\Services\Permohonan;

use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;

/**
 * Menjaga batasan aksi paralel tahap verifikasi awal pada surat permohonan pengadaan.
 *
 * Tujuan: mencegah tindakan penimpaan atau persetujuan ganda setelah Perencanaan, Wadir II,
 * atau PPK sudah menyelesaikan bagiannya maupun saat surat telah ditolak.
 *
 * Contoh pemanggilan:
 * `if (CheckPermohonanWorkflowPermissions::canDecideByWadir2($permohonan)) { ... }`
 */
final class CheckPermohonanWorkflowPermissions
{
    /**
     * menentukan apakah pemegang izin `anggaran.mak_alokasi` atau `permohonan.split_mak` masih berhak menetapkan/memecah pos anggaran pada surat ini.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true hanya pada tahap pra-persetujuan pimpinan, usulan hasil revisi pengusul, atau saat anggaran ditahan sementara.
     *
     * Contoh pemanggilan:
     * `if (CheckPermohonanWorkflowPermissions::canAllocateMakByPerencanaan($permohonan)) { ... }`
     */
    public static function canAllocateMakByPerencanaan(PermohonanPengadaan $permohonan): bool
    {
        $st = strtolower(trim((string) ($permohonan->status_permohonan ?? $permohonan->status ?? '')));

        // menolak penetapan ulang pos anggaran pada berkas arsip maupun berkas induk yang pagunya sudah habis dipecah.
        if (in_array($st, PermohonanPengadaan::ARCHIVED_STATUSES, true) || (float) ($permohonan->estimasi_total_pagu ?? 0) <= 0) {
            return false;
        }

        if (in_array($st, [
            PermohonanPengadaan::STATUS_DIAJUKAN,
            'draft',
            PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
            PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
            'hold',
        ], true)) {
            return true;
        }

        // mengizinkan alokasi pada status reviu_paralel warisan hanya apabila kode_mak belum ditetapkan sama sekali.
        if ($st === PermohonanPengadaan::STATUS_REVIU_PARALEL && empty($permohonan->kode_mak)) {
            $perencanaanSudahSetuju = $permohonan->relationLoaded('verifikasiParalel')
                ? $permohonan->verifikasiParalel
                    ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
                    ->where('status_keputusan', 'disetujui')
                    ->isNotEmpty()
                : $permohonan->verifikasiParalel()
                    ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
                    ->where('status_keputusan', 'disetujui')
                    ->exists();

            return ! $perencanaanSudahSetuju;
        }

        return false;
    }

    /**
     * menentukan apakah pemegang izin `verifikasi.wadir_2_decide` masih dapat memberi keputusan disposisi awal pada surat ini.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return bool mengembalikan true hanya saat surat berada di antrean persetujuan paralel dan Wadir II belum menyetujui.
     *
     * Contoh pemanggilan:
     * `if (CheckPermohonanWorkflowPermissions::canDecideByWadir2($permohonan)) { ... }`
     */
    public static function canDecideByWadir2(PermohonanPengadaan $permohonan): bool
    {
        $st = strtolower(trim((string) ($permohonan->status_permohonan ?? $permohonan->status ?? '')));
        if (in_array($st, PermohonanPengadaan::ARCHIVED_STATUSES, true) || (float) ($permohonan->estimasi_total_pagu ?? 0) <= 0) {
            return false;
        }

        if (! in_array($st, [PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK, PermohonanPengadaan::STATUS_REVIU_PARALEL], true)) {
            return false;
        }

        $wadirSudahSetuju = $permohonan->relationLoaded('verifikasiParalel')
            ? $permohonan->verifikasiParalel
                ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty()
            : $permohonan->verifikasiParalel()
                ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                ->where('status_keputusan', 'disetujui')
                ->exists();

        return ! $wadirSudahSetuju;
    }

    /**
     * menentukan apakah pemegang izin `verifikasi.ppk_approve` masih dapat memberi persetujuan awal pada surat ini.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @param  int|null  $userId  memeriksa kecocokan dengan `id_user_ppk_awal` bila ID pengguna diberikan.
     * @return bool mengembalikan true hanya bila PPK ditugaskan pada surat ini, surat di tahap persetujuan awal, dan PPK belum menyetujui.
     *
     * Contoh pemanggilan:
     * `if (CheckPermohonanWorkflowPermissions::canDecideByPpkAwal($permohonan, auth()->id())) { ... }`
     */
    public static function canDecideByPpkAwal(PermohonanPengadaan $permohonan, ?int $userId = null): bool
    {
        if (empty($permohonan->id_user_ppk_awal) || (float) ($permohonan->estimasi_total_pagu ?? 0) <= 0) {
            return false;
        }

        if ($userId !== null && (int) $permohonan->id_user_ppk_awal !== $userId) {
            return false;
        }

        $st = strtolower(trim((string) ($permohonan->status_permohonan ?? $permohonan->status ?? '')));
        if (! in_array($st, [PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK, PermohonanPengadaan::STATUS_REVIU_PARALEL], true)) {
            return false;
        }

        $ppkSudahSetuju = $permohonan->relationLoaded('verifikasiParalel')
            ? $permohonan->verifikasiParalel
                ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty()
            : $permohonan->verifikasiParalel()
                ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                ->where('status_keputusan', 'disetujui')
                ->exists();

        return ! $ppkSudahSetuju;
    }
}
