<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menjalankan pembaruan revisi permohonan baik secara in-place maupun dengan nomor surat baru,
 *             termasuk penyesuaian saldo pagu MAK dan pewarisan aman persetujuan verifikator paralel.
 */

namespace App\Services\Permohonan;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Memproses pengajuan revisi berkas usulan setelah diminta revisi oleh peninjau.
 *
 * Tujuan: menjaga konsistensi saldo MAK tanpa pemotongan ganda, mencegah IDOR lintas pengusul,
 * menolak revisi surat berstatus ditolak permanen, serta meneruskan notifikasi ke Perencanaan.
 *
 * Contoh pemanggilan:
 * `return $reviseAction->execute($request, $user, $validated);`
 */
final class RevisePermohonanUsulan
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi siklus PBJ.
     */
    public function __construct(private PengadaanNotificationService $notificationService) {}

    /**
     * Menjalankan alur validasi, penyesuaian saldo MAK, pembaruan revisi atomik, dan pengalihan respons.
     *
     * @param  Request  $request  Permintaan HTTP dari form modal/halaman revisi.
     * @param  User  $user  Pengusul yang mengirim revisi.
     * @param  array<string, mixed>  $validated  Data revisi yang telah lolos aturan validasi dasar.
     * @return RedirectResponse Redirect ke halaman daftar atau kembali ke form bila terdapat kendala bisnis.
     *
     * Contoh pemanggilan:
     * `return $this->reviseUsulan->execute($request, $user, $validated);`
     */
    public function execute(Request $request, User $user, array $validated): RedirectResponse
    {
        $induk = PermohonanPengadaan::findOrFail($validated['nomor_surat_lama']);

        // mencegah IDOR pada aksi revisi: hanya pengusul pemilik surat (atau pemegang view_all) yang boleh mengirim revisi.
        if (! $user->hasPermission('permohonan.view_all') && (int) $induk->id_user !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk merevisi permohonan milik pengguna lain.');
        }

        // menolak pengajuan revisi untuk surat yang sudah ditolak permanen; revisi hanya terbuka bagi status perlu_revisi.
        $statusInduk = strtolower((string) ($induk->status_permohonan ?? $induk->status ?? ''));
        if ($statusInduk === PermohonanPengadaan::STATUS_DITOLAK) {
            return back()->with('error', 'Usulan permohonan yang telah ditolak tidak dapat diajukan revisi.')->withInput();
        }
        if (! in_array($statusInduk, ['revisi', 'perlu_revisi'], true)) {
            return back()->with('error', 'Permohonan ini belum berada pada status perlu revisi.')->withInput();
        }

        $oldNomorSurat = $induk->nomor_surat;
        $targetNomorSurat = trim($validated['nomor_surat_baru'] ?? '');
        $isSameSurat = empty($targetNomorSurat) || ($targetNomorSurat === $oldNomorSurat);

        if (! $isSameSurat) {
            $isUsed = PermohonanPengadaan::where('nomor_surat', $targetNomorSurat)->exists();
            if ($isUsed) {
                return back()->withErrors(['nomor_surat_baru' => "Nomor surat {$targetNomorSurat} sudah terdaftar di sistem."])->withInput();
            }
        }

        $uploadedLampiran = NormalizePermohonanMediaLists::storeUploadedLampiran($request);
        $hasNewLampiran = count($uploadedLampiran) > 0;

        $fileKakPath = $request->hasFile('file_kak')
            ? $request->file('file_kak')->store('kak', 'public')
            : ($hasNewLampiran ? null : $induk->file_kak);

        $finalDokumenLampiran = $hasNewLampiran
            ? $uploadedLampiran
            : $induk->dokumen_lampiran;

        $finalFilePermohonan = $hasNewLampiran
            ? $uploadedLampiran[0]['path']
            : ($induk->file_permohonan ?? 'permohonan/dummy.pdf');

        $finalFileSpesifikasiTeknis = $hasNewLampiran
            ? null
            : $induk->file_spesifikasi_teknis;

        $nominalBaru = (float) $validated['anggaran_diajukan'];
        $nominalLama = (float) ($induk->anggaran_diajukan ?? $induk->estimasi_total_pagu ?? 0);
        $selisih = $nominalBaru - $nominalLama;
        $revisiKe = ($induk->revisi_ke ?? 0) + 1;

        $hasMak = ! empty($induk->kode_mak);
        // membedakan status revisi berdasarkan ada tidaknya MAK agar usulan pra-MAK kembali berstatus Diajukan sedangkan revisi pasca-MAK masuk pemeriksaan Perencanaan.
        $targetStatus = $hasMak
            ? PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN
            : PermohonanPengadaan::STATUS_DIAJUKAN;

        // Ambil seluruh riwayat verifikasi paralel sebelum revisi agar id_user verifikator asal dan status ACC aman diwariskan.
        $oldVerifPerencanaan = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->first();
        $oldVerifWadir = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->first();
        $oldVerifPpk = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->first();

        // Cek kecukupan saldo MAK lebih awal sebelum transaksi DB mutasi dimulai agar error validasi langsung kembali ke form.
        $mak = $induk->kode_mak ? AnggaranMAK::find($induk->kode_mak) : null;
        $alokasiLama = $induk->kode_mak
            ? AlokasiMAK::where('nomor_surat', $oldNomorSurat)->where('kode_mak', $induk->kode_mak)->first()
            : null;

        if ($mak && $alokasiLama && $selisih > 0 && (float) $mak->sisa_pagu_mak < $selisih) {
            return back()->with('error', "Penyesuaian anggaran melebihi sisa pagu pos anggaran {$mak->kode_mak} yang tersedia (tersisa Rp ".number_format($mak->sisa_pagu_mak, 0, ',', '.').').')->withInput();
        }

        $oldLampiranPaths = ($isSameSurat && $hasNewLampiran && is_array($induk->dokumen_lampiran))
            ? collect($induk->dokumen_lampiran)->pluck('path')->filter()->all()
            : [];

        // membungkus penyesuaian saldo MAK, pembaruan/pembuatan surat revisi, pewarisan verifikasi_paralel, dan log audit dalam satu transaksi atomik.
        $activePermohonan = DB::transaction(function () use (
            $isSameSurat,
            $induk,
            $oldNomorSurat,
            $targetNomorSurat,
            $validated,
            $nominalBaru,
            $selisih,
            $fileKakPath,
            $finalFilePermohonan,
            $finalFileSpesifikasiTeknis,
            $finalDokumenLampiran,
            $revisiKe,
            $user,
            $mak,
            $alokasiLama,
            $hasMak,
            $targetStatus,
            $oldVerifPerencanaan,
            $oldVerifWadir,
            $oldVerifPpk
        ) {
            if ($mak && $alokasiLama) {
                if ($selisih > 0) {
                    $mak->sisa_pagu_mak = max(0, (float) $mak->sisa_pagu_mak - $selisih);
                    $mak->save();
                } elseif ($selisih < 0) {
                    $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + abs($selisih);
                    $mak->save();
                }
            }

            if ($isSameSurat) {
                if ($alokasiLama) {
                    $alokasiLama->update(['nominal_alokasi' => $nominalBaru]);
                }

                $induk->update([
                    'judul_pengadaan' => $validated['perihal'],
                    'tujuan_pengadaan_ringkas' => $validated['tujuan_pengadaan_ringkas'] ?? $induk->tujuan_pengadaan_ringkas ?? $validated['perihal'],
                    'estimasi_total_pagu' => $nominalBaru,
                    'file_permohonan' => $finalFilePermohonan,
                    'file_kak' => $fileKakPath,
                    'file_spesifikasi_teknis' => $finalFileSpesifikasiTeknis,
                    'dokumen_lampiran' => $finalDokumenLampiran,
                    'status_permohonan' => $targetStatus,
                    'revisi_ke' => $revisiKe,
                    'tanggal_revisi' => now(),
                    'alasan_revisi' => $validated['keterangan_revisi'] ?? 'Perbaikan dokumen KAK dan spesifikasi',
                ]);

                $activePermohonan = $induk;
            } else {
                $revisi = PermohonanPengadaan::create([
                    'nomor_surat' => $targetNomorSurat,
                    'judul_pengadaan' => $validated['perihal'],
                    'tujuan_pengadaan_ringkas' => $validated['tujuan_pengadaan_ringkas'] ?? $induk->tujuan_pengadaan_ringkas ?? $validated['perihal'],
                    'estimasi_total_pagu' => $nominalBaru,
                    'kode_unit' => $induk->kode_unit,
                    'id_user' => $user->id_user,
                    'tanggal_pengajuan' => now(),
                    'file_permohonan' => $finalFilePermohonan,
                    'file_kak' => $fileKakPath,
                    'file_spesifikasi_teknis' => $finalFileSpesifikasiTeknis,
                    'dokumen_lampiran' => $finalDokumenLampiran,
                    'status_permohonan' => $targetStatus,
                    'revisi_ke' => $revisiKe,
                    'nomor_surat_revisi' => $induk->nomor_surat,
                    'tanggal_revisi' => now(),
                    'alasan_revisi' => $validated['keterangan_revisi'] ?? 'Perbaikan dokumen KAK dan spesifikasi',
                    'kode_mak' => $induk->kode_mak,
                    'status_anggaran' => $induk->status_anggaran ?? 'pending',
                    'id_user_ppk_awal' => $induk->id_user_ppk_awal,
                    'jenis_pengadaan_split' => $induk->jenis_pengadaan_split,
                    'nomor_memo_cek_mak' => $induk->nomor_memo_cek_mak,
                    'catatan_memo_cek_mak' => $induk->catatan_memo_cek_mak,
                    'file_memo_cek_mak' => $induk->file_memo_cek_mak,
                    'nomor_memo_ketersediaan_mak' => $induk->nomor_memo_ketersediaan_mak,
                    'catatan_memo_ketersediaan_mak' => $induk->catatan_memo_ketersediaan_mak,
                    'file_memo_ketersediaan_mak' => $induk->file_memo_ketersediaan_mak,
                ]);

                if ($alokasiLama) {
                    AlokasiMAK::create([
                        'nomor_surat' => $revisi->nomor_surat,
                        'kode_mak' => $alokasiLama->kode_mak,
                        'nominal_alokasi' => $nominalBaru,
                        'tanggal_alokasi' => now(),
                    ]);
                    $alokasiLama->delete();
                }

                $induk->update([
                    'status_permohonan' => 'digantikan_oleh_revisi',
                    'kode_mak' => null,
                ]);

                $activePermohonan = $revisi;
            }

            // selalu menyertakan id_user pada updateOrCreate karena kolom verifikasi_paralel.id_user bersifat NOT NULL di PostgreSQL.
            VerifikasiParalel::updateOrCreate(
                ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
                [
                    'id_user' => $oldVerifPerencanaan?->id_user ?? $user->id_user,
                    'status_keputusan' => 'menunggu',
                    'catatan_alasan' => null,
                    'tanggal_keputusan' => null,
                ]
            );

            $this->inheritParalelApprovals($activePermohonan, $user, $hasMak, $oldVerifWadir, $oldVerifPpk);

            $aksiAudit = $hasMak ? 'REVISI_PERMOHONAN_PASCA_MAK' : 'REVISI_PERMOHONAN';
            $catatanAudit = $hasMak
                ? "Revisi usulan permohonan ke-{$revisiKe} ({$activePermohonan->nomor_surat}) pasca alokasi MAK diteruskan ke Bagian Perencanaan."
                : "Revisi usulan permohonan ke-{$revisiKe} ({$activePermohonan->nomor_surat}) oleh {$user->nama}";

            AuditLog::catat(
                $user->id_user,
                $aksiAudit,
                'permohonan_pengadaan',
                $activePermohonan->nomor_surat,
                $oldNomorSurat !== $activePermohonan->nomor_surat ? $oldNomorSurat : null,
                $targetStatus,
                $catatanAudit
            );

            return $activePermohonan;
        });

        foreach ($oldLampiranPaths as $oldPath) {
            if (Storage::disk('public')->exists($oldPath)) {
                Storage::disk('public')->delete($oldPath);
            }
        }

        if ($hasMak) {
            $this->notificationService->notifyRevisiKePerencanaan($activePermohonan);

            return redirect()->route('permohonan.index')->with(
                'success',
                "Usulan permohonan nomor {$activePermohonan->nomor_surat} berhasil diperbarui (Revisi ke-{$activePermohonan->revisi_ke}) dan diajukan kembali ke Bagian Perencanaan."
            );
        }

        // memicu notifikasi siklus revisi berkas usulan langsung ke Bagian Perencanaan.
        $this->notificationService->notifyPengajuanRevisi($activePermohonan);

        return redirect()->route('permohonan.index')->with(
            'success',
            "Usulan permohonan nomor {$activePermohonan->nomor_surat} berhasil direvisi (ke-{$activePermohonan->revisi_ke}) dan diajukan kembali ke Bagian Perencanaan."
        );
    }

    /**
     * Mewarisi persetujuan Wadir II dan PPK apabila surat direvisi setelah penetapan MAK,
     * atau mereset status tunggu jika belum ber-MAK maupun sebelumnya memberi penolakan/revisi.
     *
     * @param  PermohonanPengadaan  $activePermohonan  Surat aktif hasil revisi.
     * @param  User  $user  Pengguna pengusul revisi.
     * @param  bool  $hasMak  Penanda apakah surat sudah memiliki pos anggaran MAK.
     * @param  VerifikasiParalel|null  $oldVerifWadir  Riwayat keputusan Wadir II sebelum revisi.
     * @param  VerifikasiParalel|null  $oldVerifPpk  Riwayat keputusan PPK sebelum revisi.
     * @return void
     *
     * Contoh pemanggilan:
     * `$this->inheritParalelApprovals($activePermohonan, $user, $hasMak, $oldVerifWadir, $oldVerifPpk);`
     */
    private function inheritParalelApprovals(
        PermohonanPengadaan $activePermohonan,
        User $user,
        bool $hasMak,
        ?VerifikasiParalel $oldVerifWadir,
        ?VerifikasiParalel $oldVerifPpk
    ): void {
        if ($hasMak) {
            if ($oldVerifWadir && $oldVerifWadir->status_keputusan === 'disetujui') {
                VerifikasiParalel::updateOrCreate(
                    ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2],
                    [
                        'id_user' => $oldVerifWadir->id_user ?? $user->id_user,
                        'status_keputusan' => 'disetujui',
                        'nomor_memo' => $oldVerifWadir->nomor_memo,
                        'file_memo' => $oldVerifWadir->file_memo,
                        'catatan_alasan' => $oldVerifWadir->catatan_alasan,
                        'tanggal_keputusan' => $oldVerifWadir->tanggal_keputusan,
                    ]
                );
            } else {
                VerifikasiParalel::updateOrCreate(
                    ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2],
                    [
                        'id_user' => $oldVerifWadir?->id_user ?? $user->id_user,
                        'status_keputusan' => 'menunggu',
                        'nomor_memo' => null,
                        'file_memo' => null,
                        'catatan_alasan' => null,
                        'tanggal_keputusan' => null,
                    ]
                );
            }

            $ppkActorId = $oldVerifPpk?->id_user ?? $activePermohonan->id_user_ppk_awal;
            if ($oldVerifPpk && $oldVerifPpk->status_keputusan === 'disetujui') {
                VerifikasiParalel::updateOrCreate(
                    ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PPK],
                    [
                        'id_user' => $ppkActorId ?? $user->id_user,
                        'status_keputusan' => 'disetujui',
                        'nomor_memo' => $oldVerifPpk->nomor_memo,
                        'file_memo' => $oldVerifPpk->file_memo,
                        'catatan_alasan' => $oldVerifPpk->catatan_alasan,
                        'tanggal_keputusan' => $oldVerifPpk->tanggal_keputusan,
                    ]
                );
            } elseif (! empty($ppkActorId)) {
                VerifikasiParalel::updateOrCreate(
                    ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PPK],
                    [
                        'id_user' => $ppkActorId,
                        'status_keputusan' => 'menunggu',
                        'nomor_memo' => null,
                        'file_memo' => null,
                        'catatan_alasan' => null,
                        'tanggal_keputusan' => null,
                    ]
                );
            }

            return;
        }

        // reset antrean Wadir 2 & PPK (bila ada) ke menunggu apabila revisi diajukan sebelum penetapan MAK.
        VerifikasiParalel::updateOrCreate(
            ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2],
            [
                'id_user' => $oldVerifWadir?->id_user ?? $user->id_user,
                'status_keputusan' => 'menunggu',
                'nomor_memo' => null,
                'file_memo' => null,
                'catatan_alasan' => null,
                'tanggal_keputusan' => null,
            ]
        );

        $ppkActorId = $oldVerifPpk?->id_user ?? $activePermohonan->id_user_ppk_awal;
        if (! empty($ppkActorId)) {
            VerifikasiParalel::updateOrCreate(
                ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PPK],
                [
                    'id_user' => $ppkActorId,
                    'status_keputusan' => 'menunggu',
                    'nomor_memo' => null,
                    'file_memo' => null,
                    'catatan_alasan' => null,
                    'tanggal_keputusan' => null,
                ]
            );
        }
    }
}
