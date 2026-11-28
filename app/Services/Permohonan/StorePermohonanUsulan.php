<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyimpan usulan surat permohonan pengadaan baru beserta unggahan KAK/lampiran,
 *             inisialisasi antrean verifikasi awal, catatan audit, dan pengiriman notifikasi siklus.
 */

namespace App\Services\Permohonan;

use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\Request;

/**
 * Menangani penciptaan record permohonan baru dari formulir pengusul.
 *
 * Tujuan: mengisolasi penyimpanan multi-berkas, pemetaan fallback lampiran ke kolom tunggal,
 * serta inisialisasi baris tunggu Perencanaan dan Wadir II agar controller tetap ramping.
 *
 * Contoh pemanggilan:
 * `$permohonan = $storeAction->execute($request, $user, $validated);`
 */
final class StorePermohonanUsulan
{
    /**
     * Menyuntikkan layanan pengirim notifikasi pengadaan.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi alur PBJ.
     */
    public function __construct(private PengadaanNotificationService $notificationService) {}

    /**
     * Menyimpan usulan baru, file fisik lampiran, baris antrean verifikasi, jejak audit, dan notifikasi.
     *
     * @param  Request  $request  Permintaan HTTP yang membawa file unggahan.
     * @param  User  $user  Pengusul yang sedang masuk.
     * @param  array<string, mixed>  $validated  Data formulir permohonan yang telah tervalidasi.
     * @return PermohonanPengadaan Entitas permohonan baru yang berhasil tersimpan.
     *
     * Contoh pemanggilan:
     * `$permohonan = $storeAction->execute($request, $user, $validated);`
     */
    public function execute(Request $request, User $user, array $validated): PermohonanPengadaan
    {
        // 1. Simpan berkas dari input multiple dokumen_lampiran[] (maksimal 5 berkas)
        $dokumenLampiranList = NormalizePermohonanMediaLists::storeUploadedLampiran($request);

        // 2. Simpan berkas dari input spesifik individual (jika ada)
        $filePermohonanPath = $request->hasFile('file_surat_permohonan')
            ? $request->file('file_surat_permohonan')->store('permohonan', 'public')
            : null;

        $fileKakPath = $request->hasFile('file_kak')
            ? $request->file('file_kak')->store('kak', 'public')
            : null;

        $fileSpekPath = $request->hasFile('file_spesifikasi_teknis')
            ? $request->file('file_spesifikasi_teknis')->store('spek', 'public')
            : null;

        if (empty($dokumenLampiranList)) {
            if ($filePermohonanPath) {
                $dokumenLampiranList[] = [
                    'name' => $request->file('file_surat_permohonan')->getClientOriginalName(),
                    'path' => $filePermohonanPath,
                    'url' => asset('storage/'.$filePermohonanPath),
                    'type' => 'PDF',
                    'size' => 'Surat Pengantar',
                    'label' => 'Surat Pengantar Srikandi',
                ];
            }
            if ($fileKakPath) {
                $dokumenLampiranList[] = [
                    'name' => $request->file('file_kak')->getClientOriginalName(),
                    'path' => $fileKakPath,
                    'url' => asset('storage/'.$fileKakPath),
                    'type' => 'PDF',
                    'size' => 'Kerangka Acuan',
                    'label' => 'Kerangka Acuan',
                ];
            }
            if ($fileSpekPath) {
                $dokumenLampiranList[] = [
                    'name' => $request->file('file_spesifikasi_teknis')->getClientOriginalName(),
                    'path' => $fileSpekPath,
                    'url' => asset('storage/'.$fileSpekPath),
                    'type' => 'PDF',
                    'size' => 'Spesifikasi & Rincian Biaya',
                    'label' => 'Spesifikasi & Rincian Biaya',
                ];
            }
        } else {
            // Petakan 3 file pertama ke kolom individual untuk kompatibilitas ke modul lanjutan
            if (! $filePermohonanPath && isset($dokumenLampiranList[0])) {
                $filePermohonanPath = $dokumenLampiranList[0]['path'];
            }
            if (! $fileKakPath && isset($dokumenLampiranList[1])) {
                $fileKakPath = $dokumenLampiranList[1]['path'];
            }
            if (! $fileSpekPath && isset($dokumenLampiranList[2])) {
                $fileSpekPath = $dokumenLampiranList[2]['path'];
            }
        }

        $kodeUnit = $user->kode_unit ?? $validated['kode_unit'] ?? 'TIK';

        // menetapkan status awal ke 'diajukan' karena Bagian Perencanaan belum mengecek dan menetapkan pos anggaran MAK.
        $permohonan = PermohonanPengadaan::create([
            'nomor_surat' => $validated['nomor_surat'],
            'judul_pengadaan' => $validated['perihal'],
            'tujuan_pengadaan_ringkas' => $validated['tujuan_pengadaan_ringkas'] ?? $validated['perihal'],
            'estimasi_total_pagu' => $validated['anggaran_diajukan'],
            'perihal' => $validated['perihal'],
            'anggaran_diajukan' => $validated['anggaran_diajukan'],
            'kode_unit' => $kodeUnit,
            'id_user' => $user->id_user,
            'tanggal_pengajuan' => $validated['tanggal_pengajuan'] ?? now()->toDateString(),
            'file_permohonan' => $filePermohonanPath ?? 'permohonan/dummy.pdf',
            'file_surat_permohonan' => $filePermohonanPath ?? 'permohonan/dummy.pdf',
            'file_kak' => $fileKakPath,
            'file_spesifikasi_teknis' => $fileSpekPath,
            'dokumen_lampiran' => $dokumenLampiranList,
            'status_permohonan' => PermohonanPengadaan::STATUS_DIAJUKAN,
            'status_anggaran' => 'pending',
            'status' => PermohonanPengadaan::STATUS_DIAJUKAN,
        ]);

        // menginisialisasi antrean penentuan pos anggaran dan penetapan PPK di Bagian Perencanaan serta rekam tunggu Wadir 2 tanpa verifikasi Staf Bidang 2.
        VerifikasiParalel::create([
            'id_user' => $user->id_user,
            'nomor_surat' => $permohonan->nomor_surat,
            'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
            'status_keputusan' => 'menunggu',
        ]);
        VerifikasiParalel::create([
            'id_user' => $user->id_user,
            'nomor_surat' => $permohonan->nomor_surat,
            'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
            'status_keputusan' => 'menunggu',
        ]);

        // Catat ke jejak audit
        AuditLog::catat(
            $user->id_user,
            'AJUKAN_PERMOHONAN',
            'permohonan_pengadaan',
            $permohonan->nomor_surat,
            null,
            PermohonanPengadaan::STATUS_DIAJUKAN,
            "Pengajuan usulan permohonan pengadaan nomor {$permohonan->nomor_surat} ke Bagian Perencanaan oleh {$user->nama}"
        );

        // memicu notifikasi siklus: Bagian Perencanaan menerima usulan baru untuk menentukan pos anggaran dan memilih PPK.
        $this->notificationService->notifyPengajuanBaru($permohonan);

        return $permohonan;
    }
}
