<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pemecahan usulan permohonan berdasarkan pos anggaran di Bagian Perencanaan dengan pembagian 100% pagu induk, pemulihan alokasi lama induk, dan penerusan ke antrean pemilihan pos anggaran.
 */

namespace App\Services\Verifikasi;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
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
     * Memvalidasi dan mengeksekusi pemecahan berkas usulan di Bagian Perencanaan (mode multi-baris maupun kompatibilitas satuan).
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
        if ($request->has('items') && is_array($request->input('items'))) {
            return $this->handleMultiItems($request, $user);
        }

        return $this->handleSingleItem($request, $user);
    }

    /**
     * Memproses pemecahan multi-baris (minimal 2 berkas pecahan) dengan syarat menghabiskan 100% pagu induk.
     *
     * @param  Request  $request  Payload berisi `nomor_surat_induk`, `alasan_pemecahan`, dan array `items`.
     * @param  User  $user  Petugas Perencanaan pelaksana pemecahan.
     * @return RedirectResponse Redirect ke halaman perencanaan atau kembali bila pagu tidak sesuai maupun rekening terkunci.
     *
     * Contoh pemanggilan:
     * `return $this->handleMultiItems($request, $user);`
     */
    private function handleMultiItems(Request $request, User $user): RedirectResponse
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

        // menolak pemecahan apabila alokasi MAK surat induk telah dikunci permanen setelah kontrak/SPK terbit.
        if (AlokasiMAK::where('nomor_surat', $induk->nomor_surat)->where('is_locked', true)->exists()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Alokasi pos anggaran untuk usulan {$induk->nomor_surat} telah dikunci permanen setelah dokumen kontrak terbit.");
        }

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

        $createdNumbers = DB::transaction(function () use ($validated, $induk, $user): array {
            $this->arsipkanIndukDanPulihkanAlokasi($induk, $user->id_user, $validated['alasan_pemecahan']);

            $numbers = [];
            foreach ($validated['items'] as $item) {
                $anak = $this->createSplitChild(
                    $induk,
                    $item['nomor_surat_pecahan'],
                    $item['judul_pengadaan'],
                    $item['kode_mak'],
                    (float) $item['estimasi_pagu_pecahan'],
                    $validated['alasan_pemecahan'],
                    $user->id_user
                );
                $numbers[] = $anak->nomor_surat;
            }

            return $numbers;
        });

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            'Usulan berhasil dipecah menjadi '.count($createdNumbers).' berkas pecahan ('.implode(', ', $createdNumbers).'). Silakan tetapkan pos anggaran, PPK, dan memo untuk tiap berkas di antrean atas.'
        );
    }

    /**
     * Mempertahankan dukungan payload satuan untuk kompatibilitas pengujian lama dengan aturan bagi habis pagu induk.
     *
     * @param  Request  $request  Payload satuan pemecahan berkas.
     * @param  User  $user  Petugas Perencanaan pelaksana.
     * @return RedirectResponse Redirect ke halaman perencanaan atau kembali dengan pesan validasi.
     *
     * Contoh pemanggilan:
     * `return $this->handleSingleItem($request, $user);`
     */
    private function handleSingleItem(Request $request, User $user): RedirectResponse
    {
        $nomorInduk = $request->input('nomor_surat_induk');
        if (! $request->filled('nomor_surat_baru') && $nomorInduk) {
            $countChild = PermohonanPengadaan::where('nomor_surat_induk_split', $nomorInduk)->count();
            $request->merge(['nomor_surat_baru' => $nomorInduk.'.'.($countChild + 1)]);
        }
        if (! $request->filled('estimasi_total_pagu') && $request->filled('nominal_split')) {
            $request->merge(['estimasi_total_pagu' => $request->input('nominal_split')]);
        }
        if (! $request->filled('judul_pengadaan') && $nomorInduk) {
            $indukRef = PermohonanPengadaan::find($nomorInduk);
            $judul = ($indukRef?->judul_pengadaan ?? 'Pecahan Pengadaan').' (Pecahan Pos Anggaran '.$request->input('kode_mak').')';
            $request->merge(['judul_pengadaan' => $judul]);
        }

        $validated = $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'nomor_surat_baru' => ['required', 'string', 'max:100', 'unique:permohonan_pengadaan,nomor_surat'],
            'judul_pengadaan' => ['required', 'string', 'max:255'],
            'kode_mak' => ['required', 'exists:anggaran_mak,kode_mak'],
            'alasan_pemecahan' => ['required', 'string'],
            'estimasi_total_pagu' => ['required', 'numeric', 'min:1'],
        ]);

        $induk = PermohonanPengadaan::findOrFail($validated['nomor_surat_induk']);

        // menolak pemecahan apabila alokasi MAK surat induk telah dikunci permanen setelah kontrak/SPK terbit.
        if (AlokasiMAK::where('nomor_surat', $induk->nomor_surat)->where('is_locked', true)->exists()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Alokasi pos anggaran untuk usulan {$induk->nomor_surat} telah dikunci permanen setelah dokumen kontrak terbit.");
        }

        if (! $induk->canAllocateMakByPerencanaan()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Usulan {$induk->nomor_surat} sudah ditetapkan pos anggarannya sehingga tidak dapat dipecah kembali.");
        }

        $nominalSplit = (float) $validated['estimasi_total_pagu'];
        $paguInduk = (float) ($induk->estimasi_total_pagu ?? 0);

        if (round($nominalSplit, 2) > round($paguInduk, 2)) {
            return back()->with('error', 'Alokasi pecahan melebihi anggaran usulan induk.')->withInput();
        }
        if (round($nominalSplit, 2) < round($paguInduk, 2)) {
            return back()->with('error', 'Total alokasi pecahan harus membagi habis seluruh anggaran usulan induk.')->withInput();
        }

        $anak = DB::transaction(function () use ($validated, $induk, $nominalSplit, $user): PermohonanPengadaan {
            $this->arsipkanIndukDanPulihkanAlokasi($induk, $user->id_user, $validated['alasan_pemecahan']);

            return $this->createSplitChild(
                $induk,
                $validated['nomor_surat_baru'],
                $validated['judul_pengadaan'],
                $validated['kode_mak'],
                $nominalSplit,
                $validated['alasan_pemecahan'],
                $user->id_user
            );
        });

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            "Usulan berhasil dipecah menjadi berkas {$anak->nomor_surat}. Silakan tetapkan pos anggaran, PPK, dan memo di antrean atas."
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
        // memulihkan alokasi MAK lama pada berkas induk (misal pasca revisi) supaya penetapan MAK pada berkas pecahan tidak memotong pagu ganda.
        $alokasiLamaList = AlokasiMAK::where('nomor_surat', $induk->nomor_surat)->get();
        foreach ($alokasiLamaList as $alokasiLama) {
            $makLama = AnggaranMAK::lockForUpdate()->find($alokasiLama->kode_mak);
            if ($makLama) {
                $sisaSebelum = (string) $makLama->sisa_pagu_mak;
                $nominalPulih = (float) $alokasiLama->nominal_alokasi;
                $makLama->sisa_pagu_mak = (float) $makLama->sisa_pagu_mak + $nominalPulih;
                $makLama->save();

                AuditLog::catat(
                    $actorId,
                    'PULIHKAN_MAK_INDUK_SPLIT',
                    'anggaran_mak',
                    $makLama->kode_mak,
                    $sisaSebelum,
                    (string) $makLama->sisa_pagu_mak,
                    'Pengembalian alokasi Rp '.number_format($nominalPulih, 0, ',', '.')." dari berkas induk {$induk->nomor_surat} karena berkas dipecah menjadi sub-berkas."
                );
            }
            $alokasiLama->delete();
        }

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
            'file_permohonan' => $induk->file_permohonan,
            'file_kak' => $induk->file_kak,
            'file_spesifikasi_teknis' => $induk->file_spesifikasi_teknis,
            'dokumen_lampiran' => $induk->dokumen_lampiran,
            'status_permohonan' => PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            'status_anggaran' => 'pending',
            'revisi_ke' => 0,
            'estimasi_total_pagu' => $estimasiPagu,
            'tanggal_pengajuan' => $induk->tanggal_pengajuan ?? now(),
            'kode_unit' => $induk->kode_unit,
            'id_user' => $induk->id_user,
            'nomor_surat_induk_split' => $induk->nomor_surat,
            'tanggal_pemecahan' => now(),
            'alasan_pemecahan' => $alasan,
            'kode_mak' => $kodeMak,
            'id_user_ppk_awal' => null,
        ]);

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
