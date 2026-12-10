<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pemecahan usulan permohonan berdasarkan pos anggaran di Bagian Perencanaan dengan pembagian 100% pagu induk, pemulihan alokasi lama induk, dan penerusan ke antrean pemilihan pos anggaran.
 */

namespace App\Services\Verifikasi;

use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Pemecahan Berkas Permohonan pada Bagian Perencanaan (SplitPermohonanMakService)
 *
 * Memecah satu berkas permohonan induk menjadi minimal dua berkas pecahan yang menghabiskan seluruh pagu induk,
 * mengembalikan alokasi pos anggaran induk bila sebelumnya pernah ditetapkan pra-revisi, menonaktifkan induk sebagai
 * arsip `dipecah_mak`, serta menempatkan seluruh pecahan ke Antrean Pemilihan Pos Anggaran Perencanaan.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : `RedirectResponse` ke halaman `verifikasi.perencanaan` atau kembali dengan pesan kesalahan.
 *
 * Contoh pemanggilan:
 * `return app(SplitPermohonanMakService::class)->handle($request, Auth::user());`
 */
class SplitPermohonanMakService
{
    /**
     * Memvalidasi dan mengeksekusi pemecahan berkas usulan di Bagian Perencanaan (minimal 2 baris pecahan yang membagi habis 100% pagu induk).
     *
     * @param  Request  $request  Payload surat induk, alasan pemecahan, serta daftar rincian `items` pecahan.
     * @param  User  $user  Petugas Perencanaan pemegang izin `permohonan.split_mak`.
     * @return RedirectResponse Redirect ke `verifikasi.perencanaan` saat berhasil atau kembali dengan pesan validasi.
     *
     * Contoh pemanggilan:
     * `return $splitService->handle($request, $user);`
     */
    public function handle(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'alasan_pemecahan' => ['required', 'string'],
            'items' => ['required', 'array', 'min:2'],
            'items.*.nomor_surat_pecahan' => ['required', 'string', 'max:100', 'distinct', 'unique:permohonan_pengadaan,nomor_surat'],
            'items.*.judul_pengadaan' => ['required', 'string', 'max:255'],
            'items.*.kode_mak' => ['required', 'exists:anggaran_mak,kode_mak'],
            'items.*.estimasi_pagu_pecahan' => ['required', 'numeric', 'min:1'],
        ], [
            'items.min' => 'Pemecahan usulan wajib memuat minimal 2 baris pecahan.',
            'items.*.nomor_surat_pecahan.unique' => 'Nomor surat pecahan :input sudah terdaftar di sistem.',
            'items.*.nomor_surat_pecahan.distinct' => 'Nomor surat antar baris pecahan tidak boleh sama.',
            'items.*.estimasi_pagu_pecahan.min' => 'Nominal pagu setiap berkas pecahan minimal Rp 1.',
        ]);

        $induk = PermohonanPengadaan::findOrFail($validated['nomor_surat_induk']);
        if (! $induk->canAllocateMakByPerencanaan()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Usulan {$induk->nomor_surat} sudah ditetapkan pos anggarannya sehingga tidak dapat dipecah kembali.");
        }

        // menolak pemecahan apabila salah satu pos anggaran tujuan sedang dikunci oleh Perencanaan.
        $kodeMakList = array_values(array_unique(array_column($validated['items'], 'kode_mak')));
        $lockedMak = AnggaranMAK::whereIn('kode_mak', $kodeMakList)->where('is_locked', true)->first();
        if ($lockedMak) {
            return back()
                ->with('error', "Pos anggaran {$lockedMak->kode_mak} sedang terkunci dan tidak dapat dipilih untuk berkas pecahan.")
                ->withInput();
        }

        $paguInduk = (float) ($induk->estimasi_total_pagu ?? 0);
        $totalSplit = array_reduce(
            $validated['items'],
            fn (float $carry, array $item): float => $carry + (float) $item['estimasi_pagu_pecahan'],
            0.0
        );

        // menolak kelebihan maupun sisa pagu agar berkas induk selalu terbagi habis 100% dan tidak jalan berdampingan dengan pecahannya.
        if (round($totalSplit, 2) > round($paguInduk, 2)) {
            return back()
                ->with('error', 'Total alokasi pecahan melebihi anggaran usulan induk.')
                ->withErrors(['estimasi_total_pagu' => 'Total alokasi pecahan melebihi anggaran usulan induk.'])
                ->withInput();
        }

        if (round($totalSplit, 2) < round($paguInduk, 2)) {
            return back()
                ->with('error', 'Total alokasi pecahan harus membagi habis seluruh anggaran usulan induk.')
                ->withErrors(['estimasi_total_pagu' => 'Total alokasi pecahan harus membagi habis seluruh anggaran usulan induk.'])
                ->withInput();
        }

        try {
            $createdNumbers = DB::transaction(function () use ($validated, $user): array {
                // mengunci baris permohonan induk agar pemecahan ganda secara paralel tidak dapat memulihkan saldo MAK dua kali.
                $lockedInduk = PermohonanPengadaan::where('nomor_surat', $validated['nomor_surat_induk'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedInduk->canAllocateMakByPerencanaan()) {
                    throw new DomainException("Usulan {$lockedInduk->nomor_surat} sudah ditetapkan pos anggarannya sehingga tidak dapat dipecah kembali.");
                }

                $dokumenInduk = $lockedInduk->dokumen_lampiran;
                $this->arsipkanIndukDanPulihkanAlokasi($lockedInduk, $user->id_user, $validated['alasan_pemecahan']);

                $numbers = [];
                foreach ($validated['items'] as $item) {
                    $anak = $this->createSplitChild(
                        $lockedInduk,
                        $dokumenInduk,
                        $item['nomor_surat_pecahan'],
                        $item['judul_pengadaan'],
                        $item['kode_mak'],
                        round((float) $item['estimasi_pagu_pecahan'], 2),
                        $validated['alasan_pemecahan'],
                        $user->id_user
                    );
                    $numbers[] = $anak->nomor_surat;
                }

                return $numbers;
            });
        } catch (DomainException $exception) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', $exception->getMessage());
        }

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            'Usulan berhasil dipecah menjadi '.count($createdNumbers).' berkas pecahan ('.implode(', ', $createdNumbers).'). Silakan tetapkan pos anggaran, PPK, dan memo untuk tiap berkas di antrean atas.'
        );
    }

    /**
     * Mengembalikan saldo pos anggaran yang sempat terikat pada berkas induk pra-revisi dan menonaktifkan induk sebagai arsip `dipecah_mak`.
     *
     * @param  PermohonanPengadaan  $induk  Berkas permohonan induk yang dipecah.
     * @param  int  $actorId  ID pengguna Perencanaan pelaksana.
     * @param  string  $alasan  Alasan pemecahan usulan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->arsipkanIndukDanPulihkanAlokasi($induk, $user->id_user, $alasan);`
     */
    private function arsipkanIndukDanPulihkanAlokasi(PermohonanPengadaan $induk, int $actorId, string $alasan): void
    {
        // memulihkan alokasi MAK lama pada berkas induk (misal pasca revisi) melalui layanan terpusat supaya penetapan MAK pada berkas pecahan tidak memotong pagu ganda.
        app(SyncAlokasiMakService::class)->releaseAllForPermohonan(
            $induk,
            $actorId,
            'PULIHKAN_MAK_INDUK_SPLIT',
            'Pengembalian alokasi berkas induk karena dipecah menjadi sub-berkas'
        );

        $statusLama = $induk->status_permohonan;
        $induk->estimasi_total_pagu = 0;
        $induk->status_permohonan = PermohonanPengadaan::STATUS_DIPECAH_MAK;
        $induk->status_anggaran = 'dipecah';
        $induk->save();

        // membersihkan slot keputusan yang masih menggantung pada berkas induk agar tidak pernah bocor ke antrean Wadir II atau PPK.
        VerifikasiParalel::where('nomor_surat', $induk->nomor_surat)
            ->where('status_keputusan', 'menunggu')
            ->delete();

        AuditLog::catat(
            $actorId,
            'ARSIP_INDUK_SPLIT_MAK',
            'permohonan_pengadaan',
            $induk->nomor_surat,
            $statusLama,
            PermohonanPengadaan::STATUS_DIPECAH_MAK,
            "Berkas induk diarsipkan setelah seluruh pagunya dipecah oleh Bagian Perencanaan: {$alasan}"
        );
    }

    /**
     * Menerbitkan satu berkas pecahan baru di tahap `cek_mak_perencanaan` lengkap dengan seluruh lampiran induk.
     *
     * @param  PermohonanPengadaan  $induk  Berkas permohonan induk asal pemecahan.
     * @param  string  $nomorBaru  Nomor surat unik berkas pecahan.
     * @param  string  $judul  Judul pengadaan berkas pecahan.
     * @param  string  $kodeMak  Prapilihan kode pos anggaran untuk berkas pecahan.
     * @param  float  $estimasiPagu  Nominal pagu berkas pecahan.
     * @param  string  $alasan  Alasan pemecahan oleh Perencanaan.
     * @param  int  $actorId  ID petugas Perencanaan pelaksana.
     * @return PermohonanPengadaan Berkas anak yang baru dibuat.
     *
     * Contoh pemanggilan:
     * `$anak = $this->createSplitChild($induk, $no, $judul, $mak, $pagu, $alasan, $uid);`
     */
    private function createSplitChild(
        PermohonanPengadaan $induk,
        array $dokumenInduk,
        string $nomorBaru,
        string $judul,
        string $kodeMak,
        float $estimasiPagu,
        string $alasan,
        int $actorId
    ): PermohonanPengadaan {
        // menempatkan berkas pecahan ke status cek_mak_perencanaan dengan status_anggaran pending agar pemegang anggaran.mak_alokasi menetapkan PPK & memo lebih dulu.
        $anak = PermohonanPengadaan::create([
            'nomor_surat' => $nomorBaru,
            'judul_pengadaan' => $judul,
            'tujuan_pengadaan_ringkas' => $induk->tujuan_pengadaan_ringkas,
            'status_permohonan' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            'status_anggaran' => 'pending',
            'revisi_ke' => 0,
            'estimasi_total_pagu' => $estimasiPagu,
            'tanggal_pengajuan' => $induk->tanggal_pengajuan ?? now(),
            'id_user' => $induk->id_user,
            'nomor_surat_induk_split' => $induk->nomor_surat,
            'tanggal_pemecahan' => now(),
            'alasan_pemecahan' => $alasan,
            'id_user_ppk_awal' => null,
        ]);

        if (! empty($dokumenInduk)) {
            $anak->syncDokumenLampiran($dokumenInduk);
        }

        // menyimpan alokasi MAK langsung ke tabel alokasi_mak (sumber tunggal 3NF) agar sisa pagu MAK tervalidasi atomik dan pilihan MAK langsung tersimpan.
        app(SyncAlokasiMakService::class)->allocateForPermohonan(
            $anak,
            $kodeMak,
            $estimasiPagu,
            $actorId,
            'ALOKASI_MAK_SPLIT_PERENCANAAN'
        );
        $anak->save();

        VerifikasiParalel::create([
            'id_user' => $actorId,
            'nomor_surat' => $anak->nomor_surat,
            'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN,
            'status_keputusan' => 'menunggu',
        ]);

        $wadirUser = User::eligibleForPermissions(['verifikasi.wadir_2_decide'], User::ROLE_WADIR_2)->first();
        VerifikasiParalel::create([
            'id_user' => $wadirUser?->id_user ?? $actorId,
            'nomor_surat' => $anak->nomor_surat,
            'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
            'status_keputusan' => 'menunggu',
        ]);

        AuditLog::catat(
            $actorId,
            'SPLIT_PERMOHONAN_MAK',
            'permohonan_pengadaan',
            $anak->nomor_surat,
            $induk->nomor_surat,
            PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            "Pemecahan usulan pos anggaran {$kodeMak} (Rp ".number_format($estimasiPagu, 0, ',', '.')."): {$alasan}"
        );

        return $anak;
    }
}
