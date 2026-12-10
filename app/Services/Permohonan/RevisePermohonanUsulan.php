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

use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use App\Services\PengadaanNotificationService;
use App\Services\Verifikasi\SyncAlokasiMakService;
use DomainException;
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
    public function __construct(
        private PengadaanNotificationService $notificationService,
        private ?SyncAlokasiMakService $syncAlokasiMakService = null
    ) {
        $this->syncAlokasiMakService ??= app(SyncAlokasiMakService::class);
    }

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

        // mempertahankan daftar lampiran lama bila pengaju tidak mengunggah berkas revisi baru.
        $finalDokumenLampiran = $hasNewLampiran
            ? $uploadedLampiran
            : $induk->dokumen_lampiran;

        $nominalBaru = round((float) $validated['anggaran_diajukan'], 2);
        $revisiKe = ($induk->revisi_ke ?? 0) + 1;

        $hasMak = ! empty($induk->kode_mak);
        // membedakan status revisi berdasarkan ada tidaknya MAK agar usulan pra-MAK kembali berstatus Diajukan sedangkan revisi pasca-MAK masuk pemeriksaan Perencanaan.
        $targetStatus = $hasMak
            ? PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN
            : PermohonanPengadaan::STATUS_DIAJUKAN;

        // Ambil seluruh riwayat verifikasi paralel sebelum revisi agar id_user verifikator asal dan status ACC aman diwariskan ketika nominal tidak berubah.
        $oldVerifPerencanaan = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->first();
        $oldVerifWadir = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->first();
        $oldVerifPpk = VerifikasiParalel::where('nomor_surat', $oldNomorSurat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->first();

        $oldLampiranPaths = ($isSameSurat && $hasNewLampiran && is_array($induk->dokumen_lampiran))
            ? collect($induk->dokumen_lampiran)->pluck('path')->filter()->all()
            : [];

        try {
            // membungkus validasi kunci/saldo MAK dari nominal alokasi aktual, pembaruan surat revisi, reset/pewarisan verifikasi paralel, dan audit dalam satu transaksi atomik.
            $activePermohonan = DB::transaction(function () use (
                $isSameSurat,
                $oldNomorSurat,
                $targetNomorSurat,
                $validated,
                $nominalBaru,
                $finalDokumenLampiran,
                $revisiKe,
                $user,
                $hasMak,
                $targetStatus,
                $oldVerifPerencanaan,
                $oldVerifWadir,
                $oldVerifPpk
            ): PermohonanPengadaan {
                $lockedInduk = PermohonanPengadaan::where('nomor_surat', $oldNomorSurat)
                    ->lockForUpdate()
                    ->firstOrFail();

                $estimasiSebelumnya = round((float) ($lockedInduk->estimasi_total_pagu ?? 0), 2);
                $kodeMakInduk = $lockedInduk->kode_mak;

                if ($isSameSurat) {
                    $hasilMak = $this->syncAlokasiMakService->adjustExistingAllocation(
                        $lockedInduk,
                        $nominalBaru,
                        $user->id_user,
                        'PENYESUAIAN_MAK_REVISI_PERMOHONAN',
                        "Revisi permohonan ke-{$revisiKe}",
                        true,
                        $oldNomorSurat
                    );

                    $lockedInduk->update([
                        'judul_pengadaan' => $validated['perihal'],
                        'tujuan_pengadaan_ringkas' => $validated['tujuan_pengadaan_ringkas'] ?? $lockedInduk->tujuan_pengadaan_ringkas ?? $validated['perihal'],
                        'estimasi_total_pagu' => $nominalBaru,
                        'dokumen_lampiran' => $finalDokumenLampiran,
                        'status_permohonan' => $targetStatus,
                        'revisi_ke' => $revisiKe,
                        'tanggal_revisi' => now(),
                        'alasan_revisi' => $validated['keterangan_revisi'] ?? 'Perbaikan dokumen KAK dan spesifikasi',
                    ]);

                    $activePermohonan = $lockedInduk;
                } else {
                    $revisi = PermohonanPengadaan::create([
                        'nomor_surat' => $targetNomorSurat,
                        'judul_pengadaan' => $validated['perihal'],
                        'tujuan_pengadaan_ringkas' => $validated['tujuan_pengadaan_ringkas'] ?? $lockedInduk->tujuan_pengadaan_ringkas ?? $validated['perihal'],
                        'estimasi_total_pagu' => $nominalBaru,
                        'kode_unit' => $lockedInduk->kode_unit,
                        'id_user' => $user->id_user,
                        'tanggal_pengajuan' => now(),
                        'dokumen_lampiran' => $finalDokumenLampiran,
                        'status_permohonan' => $targetStatus,
                        'revisi_ke' => $revisiKe,
                        'nomor_surat_revisi' => $lockedInduk->nomor_surat,
                        'tanggal_revisi' => now(),
                        'alasan_revisi' => $validated['keterangan_revisi'] ?? 'Perbaikan dokumen KAK dan spesifikasi',
                        'kode_mak' => $kodeMakInduk,
                        'status_anggaran' => $lockedInduk->status_anggaran ?? 'pending',
                        'id_user_ppk_awal' => $lockedInduk->id_user_ppk_awal,
                        'jenis_pengadaan_split' => $lockedInduk->jenis_pengadaan_split,
                        'nomor_memo_ketersediaan_mak' => $lockedInduk->nomor_memo_ketersediaan_mak,
                        'catatan_memo_ketersediaan_mak' => $lockedInduk->catatan_memo_ketersediaan_mak,
                        'file_memo_ketersediaan_mak' => $lockedInduk->file_memo_ketersediaan_mak,
                    ]);

                    // memindahkan alokasi MAK secara atomik ke surat revisi baru setelah baris permohonan baru tercipta agar FK alokasi_mak terpenuhi.
                    $hasilMak = $this->syncAlokasiMakService->adjustExistingAllocation(
                        $lockedInduk,
                        $nominalBaru,
                        $user->id_user,
                        'PENYESUAIAN_MAK_REVISI_PERMOHONAN',
                        "Revisi permohonan ke-{$revisiKe} ({$targetNomorSurat})",
                        true,
                        $targetNomorSurat
                    );

                    $lockedInduk->update([
                        'status_permohonan' => 'digantikan_oleh_revisi',
                        'kode_mak' => null,
                    ]);

                    $activePermohonan = $revisi;
                }

                // mendeteksi perubahan nominal baik terhadap estimasi sebelumnya maupun alokasi MAK aktual untuk menegakkan reset persetujuan paralel.
                $nominalBerubah = abs($nominalBaru - $estimasiSebelumnya) >= 0.005
                    || abs($nominalBaru - (float) $hasilMak['baseline']) >= 0.005;

                // selalu menyertakan id_user pada updateOrCreate karena kolom verifikasi_paralel.id_user bersifat NOT NULL di PostgreSQL.
                VerifikasiParalel::updateOrCreate(
                    ['nomor_surat' => $activePermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
                    [
                        'id_user' => $oldVerifPerencanaan?->id_user ?? $user->id_user,
                        'status_keputusan' => 'menunggu',
                        'nomor_memo' => null,
                        'file_memo' => null,
                        'catatan_alasan' => null,
                        'tanggal_keputusan' => null,
                    ]
                );

                $this->inheritParalelApprovals(
                    $activePermohonan,
                    $user,
                    $hasMak,
                    $nominalBerubah,
                    $oldVerifWadir,
                    $oldVerifPpk
                );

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
        } catch (DomainException $exception) {
            // membersihkan file lampiran revisi yang baru diunggah agar gagal validasi saldo/kunci MAK tidak meninggalkan berkas yatim.
            foreach ($uploadedLampiran as $uploadedDoc) {
                $uploadedPath = $uploadedDoc['path'] ?? null;
                if ($uploadedPath && Storage::disk('public')->exists($uploadedPath)) {
                    Storage::disk('public')->delete($uploadedPath);
                }
            }

            return back()->with('error', $exception->getMessage())->withInput();
        }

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
     * Mewarisi persetujuan Wadir II dan PPK apabila surat direvisi pasca-MAK tanpa perubahan nominal,
     * atau mereset seluruh persetujuan paralel ke `menunggu` apabila nominal berubah (naik maupun turun) atau belum ber-MAK.
     *
     * @param  PermohonanPengadaan  $activePermohonan  Surat aktif hasil revisi.
     * @param  User  $user  Pengguna pengusul revisi.
     * @param  bool  $hasMak  Penanda apakah surat sudah memiliki pos anggaran MAK.
     * @param  bool  $nominalBerubah  True apabila nominal revisi berbeda dari nominal sebelumnya (naik maupun turun).
     * @param  VerifikasiParalel|null  $oldVerifWadir  Riwayat keputusan Wadir II sebelum revisi.
     * @param  VerifikasiParalel|null  $oldVerifPpk  Riwayat keputusan PPK sebelum revisi.
     * @return void
     *
     * Contoh pemanggilan:
     * `$this->inheritParalelApprovals($activePermohonan, $user, $hasMak, $nominalBerubah, $oldVerifWadir, $oldVerifPpk);`
     */
    private function inheritParalelApprovals(
        PermohonanPengadaan $activePermohonan,
        User $user,
        bool $hasMak,
        bool $nominalBerubah,
        ?VerifikasiParalel $oldVerifWadir,
        ?VerifikasiParalel $oldVerifPpk
    ): void {
        // mewajibkan peninjauan ulang Wadir II & PPK setiap kali nominal berubah (naik atau turun) agar persetujuan lama tidak berlaku untuk nilai anggaran berbeda.
        if ($hasMak && ! $nominalBerubah) {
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
