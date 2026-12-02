<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyinkronkan status surat permohonan menuju status disetujui apabila ketiga syarat
 *             AND-join (MAK Perencanaan + ACC Wadir II + ACC PPK terpilih) telah terpenuhi.
 */

namespace App\Services\Permohonan;

use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\Auth;

/**
 * Mengevaluasi kelulusan verifikasi paralel (AND-join) secara batch pada kandidat surat aktif.
 *
 * Tujuan: memastikan setiap surat yang sudah mengantongi persetujuan lengkap Perencanaan,
 * Wadir II, dan PPK langsung naik status menjadi `disetujui` agar siap dipaketkan oleh PPBJ.
 *
 * Contoh pemanggilan:
 * `(new SyncParalelApprovalPermohonan())->syncAll();`
 */
final class SyncParalelApprovalPermohonan
{
    /**
     * Melakukan sinkronisasi otomatis status usulan yang telah lolos seluruh syarat verifikasi paralel.
     *
     * @return void
     *
     * Contoh pemanggilan:
     * `(new SyncParalelApprovalPermohonan())->syncAll();`
     */
    public function syncAll(): void
    {
        // membatasi kandidat hanya pada berkas aktif berpagu > 0 di tahap persetujuan awal agar arsip terpecah atau berkas revisi tidak hidup kembali.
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
            $perencanaanAcc = $p->verifikasiParalel
                ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty() || $p->status_anggaran === 'tersedia';

            $wadirAcc = $p->verifikasiParalel
                ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty();

            $ppkAcc = $p->verifikasiParalel
                ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                ->where('status_keputusan', 'disetujui')
                ->isNotEmpty();

            if ($perencanaanAcc && $wadirAcc && $ppkAcc) {
                $statusLama = $p->status_permohonan;
                $p->status = 'disetujui';
                $p->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
                $p->save();

                AuditLog::catat(
                    Auth::id() ?? $p->id_user,
                    'PERSETUJUAN_PENUH_AWAL_KE_PPBJ',
                    'permohonan_pengadaan',
                    $p->nomor_surat,
                    $statusLama,
                    'disetujui',
                    'Sinkronisasi otomatis: Usulan disetujui penuh oleh Perencanaan, Wadir 2, dan PPK terpilih; diteruskan ke PPBJ.'
                );
            }
        }
    }
}
