<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani alokasi/penahanan pos anggaran MAK oleh Perencanaan, penetapan PPK awal, dan pemecahan (split) usulan per MAK.
 */

namespace App\Services\Verifikasi;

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

/**
 * Layanan Alokasi & Pemecahan Anggaran MAK (Bagian Perencanaan)
 *
 * Memproses penetapan atau penahanan pos anggaran MAK beserta penunjukan akun PPK terpilih, evaluasi kelulusan paralel
 * penuh ke PPBJ, dan pemecahan satu surat permohonan menjadi dua atau lebih surat pecahan per MAK.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — layanan pengirim alert alokasi/tahan MAK.
 * Nilai kembali         : `RedirectResponse` ke halaman perencanaan dengan pesan sukses atau validasi kesalahan.
 *
 * Contoh pemanggilan:
 * `return app(AllocateAndSplitMakService::class)->allocateMak($request, $user);`
 */
class AllocateAndSplitMakService
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan untuk tahap pemeriksaan ketersediaan anggaran.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(AllocateAndSplitMakService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Memproses alokasi pos anggaran MAK, penahanan usulan (hold), penentuan PPK awal, dan sinkronisasi persetujuan paralel.
     *
     * @param  Request  $request  Payload keputusan anggaran, kode MAK, nominal alokasi, dan akun PPK awal.
     * @param  User  $user  Pengguna Perencanaan aktif pemegang izin `anggaran.mak_alokasi`.
     * @return RedirectResponse Redirect kembali ke `verifikasi.perencanaan` atau form sebelumnya bila validasi gagal.
     *
     * Contoh pemanggilan:
     * `return $service->allocateMak($request, Auth::user());`
     */
    public function allocateMak(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_surat' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'kode_mak' => ['required', 'exists:anggaran_mak,kode_mak'],
            'nominal_alokasi' => ['required', 'numeric', 'min:1'],
            'keputusan_anggaran' => ['required', 'in:setuju,tahan'],
            'id_user_ppk_awal' => ['nullable', 'exists:users,id_user'],
            'nomor_memo_ketersediaan_mak' => ['nullable', 'string', 'max:100'],
            'catatan_anggaran' => ['nullable', 'string'],
        ]);

        $permohonan = PermohonanPengadaan::findOrFail($validated['nomor_surat']);

        // mengunci pemilihan/perubahan pos anggaran segera setelah pos anggaran ditetapkan dan usulan masuk ke persetujuan atau pengadaan.
        if (! $permohonan->canAllocateMakByPerencanaan()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Pos anggaran untuk usulan {$permohonan->nomor_surat} sudah ditetapkan dan tidak dapat diubah kembali.");
        }

        $mak = AnggaranMAK::findOrFail($validated['kode_mak']);

        if ($validated['keputusan_anggaran'] === 'tahan') {
            return $this->holdBudget($permohonan, $mak, $user, $validated['catatan_anggaran'] ?? null);
        }

        // memvalidasi akun PPK yang dipilih atau mencari fallback kandidat PPK aktif.
        $idPpkAwal = $validated['id_user_ppk_awal']
            ?? $permohonan->id_user_ppk_awal
            ?? User::eligibleForPpk()->first()?->id_user;

        if ($idPpkAwal) {
            $ppkTarget = User::find($idPpkAwal);
            if (! $ppkTarget || ! $ppkTarget->isEligiblePpk()) {
                return back()->withErrors(['id_user_ppk_awal' => 'Akun PPK awal yang dipilih harus memiliki hak akses PPK.'])->withInput();
            }
        }

        $nomorMemoMak = $validated['nomor_memo_ketersediaan_mak'] ?? ('MEMO-PRC/MAK/'.date('Ymd').'/'.rand(100, 999));
        $nominalAlokasi = (float) $validated['nominal_alokasi'];

        // memulihkan saldo pos MAK lama bila usulan sebelumnya dialokasikan ke rekening berbeda.
        if (! empty($permohonan->kode_mak) && $permohonan->kode_mak !== $mak->kode_mak) {
            $oldMak = AnggaranMAK::find($permohonan->kode_mak);
            $oldAlokasi = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
                ->where('kode_mak', $permohonan->kode_mak)
                ->first();
            if ($oldMak && $oldAlokasi) {
                $oldMak->sisa_pagu_mak = (float) $oldMak->sisa_pagu_mak + (float) $oldAlokasi->nominal_alokasi;
                $oldMak->save();
                $oldAlokasi->delete();
            }
        }

        $existingAlokasi = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
            ->where('kode_mak', $mak->kode_mak)
            ->first();
        $nominalLamaAlokasi = $existingAlokasi ? (float) $existingAlokasi->nominal_alokasi : 0;
        $netDeduction = $nominalAlokasi - $nominalLamaAlokasi;

        if ($netDeduction > (float) $mak->sisa_pagu_mak) {
            return redirect()->back()
                ->with('error', 'Nominal alokasi melebihi sisa pos anggaran yang tersedia.');
        }

        AlokasiMAK::updateOrCreate(
            ['nomor_surat' => $permohonan->nomor_surat, 'kode_mak' => $mak->kode_mak],
            ['nominal_alokasi' => $nominalAlokasi]
        );

        if ($netDeduction != 0) {
            $mak->sisa_pagu_mak = max(0, (float) $mak->sisa_pagu_mak - $netDeduction);
            $mak->save();
        }

        $verifPerencanaan = VerifikasiParalel::firstOrCreate(
            ['nomor_surat' => $permohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
            ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
        );
        $verifPerencanaan->id_user = $user->id_user;
        $verifPerencanaan->status_keputusan = 'disetujui';
        $verifPerencanaan->catatan_alasan = $validated['catatan_anggaran'] ?? 'Pos Anggaran tersedia dan Memo Ketersediaan Anggaran diterbitkan ke Bidang 2 & PPK.';
        $verifPerencanaan->tanggal_keputusan = now();
        $verifPerencanaan->save();

        $statusLama = $permohonan->status_permohonan;
        $permohonan->kode_mak = $mak->kode_mak;
        $permohonan->status_anggaran = 'tersedia';
        $permohonan->id_user_ppk_awal = $idPpkAwal;
        $permohonan->nomor_memo_ketersediaan_mak = $nomorMemoMak;
        $permohonan->catatan_memo_ketersediaan_mak = $validated['catatan_anggaran'] ?? 'Pos Anggaran tersedia di anggaran kampus.';

        $this->ensureParalelSlots($permohonan, $user->id_user, $idPpkAwal);

        $wadirAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        $ppkAcc = ! $idPpkAwal || VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        if ($wadirAcc && $ppkAcc) {
            $permohonan->status = 'disetujui';
            $permohonan->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
            $permohonan->save();

            AuditLog::catat(
                $user->id_user,
                'ALOKASI_MAK_DISETUJUI_PENUH',
                'permohonan_pengadaan',
                $permohonan->nomor_surat,
                $statusLama,
                'disetujui',
                "Pos Anggaran {$mak->kode_mak} tersedia (Memo: {$nomorMemoMak}), Wadir 2 dan PPK telah menyetujui, diteruskan ke Unit Pengadaan."
            );

            $this->notificationService->notifyAlokasiMak($permohonan, $mak, 'setuju', $validated['catatan_anggaran'] ?? null);

            return redirect()->route('verifikasi.perencanaan')->with(
                'success',
                "Pos Anggaran {$mak->kode_mak} berhasil dialokasikan. Wadir 2 dan PPK telah menyetujui, berkas diteruskan ke Unit Pengadaan."
            );
        }

        $permohonan->status = PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK;
        $permohonan->status_permohonan = PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK;
        $permohonan->save();

        AuditLog::catat(
            $user->id_user,
            'MEMO_KETERSEDIAAN_MAK_KE_WADIR2_PPK',
            'permohonan_pengadaan',
            $permohonan->nomor_surat,
            $statusLama,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
            "Perencanaan menerbitkan Memo Ketersediaan MAK ({$nomorMemoMak}) pada {$mak->kode_mak} ke verifikator terkait."
        );

        $this->notificationService->notifyAlokasiMak($permohonan, $mak, 'setuju', $validated['catatan_anggaran'] ?? null);

        $pihakMenunggu = [];
        if (! $wadirAcc) {
            $pihakMenunggu[] = 'Wadir II';
        }
        if (! $ppkAcc) {
            $pihakMenunggu[] = 'PPK terpilih';
        }
        $infoTujuan = implode(' serta ', $pihakMenunggu);

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            "Pos Anggaran {$mak->kode_mak} tersedia dan Memo Ketersediaan Anggaran ({$nomorMemoMak}) telah dikirim ke {$infoTujuan}."
        );
    }

    /**
     * Memproses pemecahan surat permohonan menjadi beberapa surat pecahan MAK (mode array atau satuan).
     *
     * @param  Request  $request  Data surat induk, alasan pemecahan, serta rincian pecahan MAK.
     * @param  User  $user  Pengguna Perencanaan pemegang izin `permohonan.split_mak`.
     * @return RedirectResponse Redirect ke halaman perencanaan setelah pecahan tersimpan.
     *
     * Contoh pemanggilan:
     * `return $service->splitMak($request, Auth::user());`
     */
    public function splitMak(Request $request, User $user): RedirectResponse
    {
        $nomorInduk = $request->input('nomor_surat_induk');

        if ($request->has('items') && is_array($request->input('items'))) {
            $validated = $request->validate([
                'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
                'alasan_pemecahan' => ['required', 'string'],
                'items' => ['required', 'array', 'min:2'],
                'items.*.nomor_surat_pecahan' => ['required', 'string', 'max:100', 'distinct', 'unique:permohonan_pengadaan,nomor_surat'],
                'items.*.judul_pengadaan' => ['required', 'string', 'max:255'],
                'items.*.kode_mak' => ['required', 'exists:anggaran_mak,kode_mak'],
                'items.*.estimasi_pagu_pecahan' => ['required', 'numeric', 'min:1'],
            ]);

            $induk = PermohonanPengadaan::findOrFail($validated['nomor_surat_induk']);
            if (! $induk->canAllocateMakByPerencanaan()) {
                return redirect()->route('verifikasi.perencanaan')
                    ->with('error', "Usulan {$induk->nomor_surat} sudah ditetapkan pos anggarannya sehingga tidak dapat dipecah kembali.");
            }
            $totalSplit = array_sum(array_column($validated['items'], 'estimasi_pagu_pecahan'));

            // cegah pemecahan yang memekarkan total nilai pagu di atas usulan induk aslinya.
            if ($totalSplit > (float) ($induk->estimasi_total_pagu ?? $induk->anggaran_diajukan)) {
                return back()->with('error', 'Total alokasi pecahan melebihi anggaran usulan induk.')->withInput();
            }

            DB::transaction(function () use ($validated, $induk, $user, $totalSplit) {
                $induk->estimasi_total_pagu = max(0, (float) ($induk->estimasi_total_pagu ?? 0) - $totalSplit);
                $induk->save();

                foreach ($validated['items'] as $item) {
                    $this->createSplitChild(
                        $induk,
                        $item['nomor_surat_pecahan'],
                        $item['judul_pengadaan'],
                        $item['kode_mak'],
                        $item['estimasi_pagu_pecahan'],
                        $validated['alasan_pemecahan'],
                        $user->id_user,
                        "Pemecahan usulan MAK {$item['kode_mak']}: {$validated['alasan_pemecahan']}"
                    );
                }
            });

            return redirect()->route('verifikasi.perencanaan')
                ->with('success', 'Usulan permohonan berhasil dipecah menjadi '.count($validated['items']).' berkas pecahan baru.');
        }

        if (! $request->filled('nomor_surat_baru') && $nomorInduk) {
            $countChild = PermohonanPengadaan::where('nomor_surat_induk_split', $nomorInduk)->count();
            $request->merge(['nomor_surat_baru' => $nomorInduk.'.'.($countChild + 1)]);
        }
        if (! $request->filled('estimasi_total_pagu') && $request->filled('nominal_split')) {
            $request->merge(['estimasi_total_pagu' => $request->input('nominal_split')]);
        }
        if (! $request->filled('judul_pengadaan') && $nomorInduk) {
            $indukRef = PermohonanPengadaan::find($nomorInduk);
            $judul = ($indukRef?->judul_pengadaan ?? $indukRef?->perihal ?? 'Pecahan Pengadaan').' (Pecahan Pos Anggaran '.$request->input('kode_mak').')';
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
        if (! $induk->canAllocateMakByPerencanaan()) {
            return redirect()->route('verifikasi.perencanaan')
                ->with('error', "Usulan {$induk->nomor_surat} sudah ditetapkan pos anggarannya sehingga tidak dapat dipecah kembali.");
        }
        $nominalSplit = (float) $validated['estimasi_total_pagu'];
        $paguInduk = (float) ($induk->estimasi_total_pagu ?? $induk->anggaran_diajukan ?? 0);

        if (round($nominalSplit, 2) > round($paguInduk, 2)) {
            return back()->with('error', 'Alokasi pecahan melebihi anggaran usulan induk.')->withInput();
        }

        $anak = DB::transaction(function () use ($validated, $induk, $nominalSplit, $paguInduk, $user) {
            $induk->estimasi_total_pagu = max(0, $paguInduk - $nominalSplit);
            $induk->save();

            return $this->createSplitChild(
                $induk,
                $validated['nomor_surat_baru'],
                $validated['judul_pengadaan'],
                $validated['kode_mak'],
                $validated['estimasi_total_pagu'],
                $validated['alasan_pemecahan'],
                $user->id_user,
                'Pemecahan usulan permohonan oleh Perencanaan berdasarkan MAK '.$validated['kode_mak'].': '.$validated['alasan_pemecahan']
            );
        });

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            "Permohonan berhasil dipecah menjadi surat {$anak->nomor_surat} dengan pos anggaran {$validated['kode_mak']}."
        );
    }

    /**
     * Menangguhkan sementara usulan ketika anggaran MAK belum tersedia dan mencatat audit serta notifikasinya.
     *
     * @param  PermohonanPengadaan  $permohonan  Usulan yang ditahan.
     * @param  AnggaranMAK  $mak  Rekening MAK acuan.
     * @param  User  $user  Petugas Perencanaan.
     * @param  string|null  $catatan  Catatan alasan penahanan anggaran.
     * @return RedirectResponse Redirect ke halaman perencanaan dengan status error/hold.
     *
     * Contoh pemanggilan:
     * `return $this->holdBudget($permohonan, $mak, $user, $catatan);`
     */
    private function holdBudget(PermohonanPengadaan $permohonan, AnggaranMAK $mak, User $user, ?string $catatan): RedirectResponse
    {
        $verifPerencanaan = VerifikasiParalel::firstOrCreate(
            ['nomor_surat' => $permohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
            ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
        );
        $verifPerencanaan->id_user = $user->id_user;
        $verifPerencanaan->status_keputusan = 'pending_anggaran';
        $verifPerencanaan->catatan_alasan = $catatan ?? 'Anggaran belum tersedia di kampus (Ditahan).';
        $verifPerencanaan->tanggal_keputusan = now();
        $verifPerencanaan->save();

        $statusLama = $permohonan->status_permohonan;
        $permohonan->status = 'pending_anggaran';
        $permohonan->status_permohonan = PermohonanPengadaan::STATUS_PENDING_ANGGARAN;
        $permohonan->status_anggaran = 'hold';
        $permohonan->save();

        AuditLog::catat(
            $user->id_user,
            'HOLD_ANGGARAN_PERMOHONAN',
            'permohonan_pengadaan',
            $permohonan->nomor_surat,
            $statusLama,
            PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
            'Perencanaan menahan (Hold/Pending) usulan karena anggaran belum tersedia: '.($catatan ?? 'Anggaran belum siap')
        );

        $this->notificationService->notifyAlokasiMak($permohonan, $mak, 'tahan', $catatan);

        return redirect()->route('verifikasi.perencanaan')->with(
            'error',
            "Usulan {$permohonan->nomor_surat} ditahan sementara karena anggaran belum siap."
        );
    }

    /**
     * Memastikan baris antrean verifikasi paralel untuk Wadir II dan akun PPK terpilih tersedia dengan status tepat.
     *
     * @param  PermohonanPengadaan  $permohonan  Usulan sasaran alokasi MAK.
     * @param  int  $actorUserId  ID pengguna Perencanaan pelaksana.
     * @param  int|string|null  $idPpkAwal  ID akun PPK terpilih untuk persetujuan awal.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->ensureParalelSlots($permohonan, $user->id_user, $idPpkAwal);`
     */
    private function ensureParalelSlots(PermohonanPengadaan $permohonan, int $actorUserId, int|string|null $idPpkAwal): void
    {
        $verifWadir = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->first();

        if (! $verifWadir) {
            VerifikasiParalel::create([
                'nomor_surat' => $permohonan->nomor_surat,
                'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2,
                'id_user' => $actorUserId,
                'status_keputusan' => 'menunggu',
            ]);
        } elseif ($verifWadir->status_keputusan !== 'disetujui') {
            $verifWadir->status_keputusan = 'menunggu';
            $verifWadir->save();
        }

        if ($idPpkAwal) {
            $verifPpk = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
                ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                ->first();

            $isGantiPpk = $verifPpk && ((int) $verifPpk->id_user !== (int) $idPpkAwal);

            if (! $verifPpk) {
                VerifikasiParalel::create([
                    'nomor_surat' => $permohonan->nomor_surat,
                    'role_verifikator' => VerifikasiParalel::ROLE_PPK,
                    'id_user' => $idPpkAwal,
                    'status_keputusan' => 'menunggu',
                ]);
            } elseif ($isGantiPpk) {
                // reset status PPK ke 'menunggu' apabila Perencanaan mengganti pejabat PPK penanggung jawab.
                $verifPpk->id_user = $idPpkAwal;
                $verifPpk->status_keputusan = 'menunggu';
                $verifPpk->nomor_memo = null;
                $verifPpk->file_memo = null;
                $verifPpk->catatan_alasan = null;
                $verifPpk->tanggal_keputusan = null;
                $verifPpk->save();
            } elseif ($verifPpk->status_keputusan !== 'disetujui') {
                $verifPpk->id_user = $idPpkAwal;
                $verifPpk->status_keputusan = 'menunggu';
                $verifPpk->save();
            }
        }
    }

    /**
     * Membuat satu surat permohonan pecahan baru lengkap dengan slot verifikasi paralel dan log audit.
     *
     * @param  PermohonanPengadaan  $induk  Surat induk asal pecahan.
     * @param  string  $nomorBaru  Nomor surat unik anak pecahan.
     * @param  string  $judul  Judul pengadaan anak pecahan.
     * @param  string  $kodeMak  Kode MAK yang dipasangkan pada pecahan.
     * @param  float|string|int  $estimasiPagu  Nominal pagu pecahan.
     * @param  string  $alasan  Alasan pemecahan oleh Perencanaan.
     * @param  int  $actorId  ID petugas Perencanaan.
     * @param  string  $auditMessage  Keterangan AuditLog pemecahan.
     * @return PermohonanPengadaan Surat anak yang baru dibuat.
     *
     * Contoh pemanggilan:
     * `$anak = $this->createSplitChild($induk, $no, $judul, $mak, $pagu, $alasan, $uid, $ket);`
     */
    private function createSplitChild(
        PermohonanPengadaan $induk,
        string $nomorBaru,
        string $judul,
        string $kodeMak,
        float|string|int $estimasiPagu,
        string $alasan,
        int $actorId,
        string $auditMessage
    ): PermohonanPengadaan {
        $anak = PermohonanPengadaan::create([
            'nomor_surat' => $nomorBaru,
            'judul_pengadaan' => $judul,
            'tujuan_pengadaan_ringkas' => $induk->tujuan_pengadaan_ringkas,
            'file_permohonan' => $induk->file_permohonan,
            'status_permohonan' => PermohonanPengadaan::STATUS_REVIU_PARALEL,
            'status_anggaran' => 'pending',
            'revisi_ke' => 0,
            'estimasi_total_pagu' => $estimasiPagu,
            'kode_unit' => $induk->kode_unit,
            'id_user' => $induk->id_user,
            'nomor_surat_induk_split' => $induk->nomor_surat,
            'tanggal_pemecahan' => now(),
            'alasan_pemecahan' => $alasan,
            'kode_mak' => $kodeMak,
        ]);

        VerifikasiParalel::create([
            'id_user' => $anak->id_user,
            'nomor_surat' => $anak->nomor_surat,
            'role_verifikator' => 'perencanaan',
            'status_keputusan' => 'menunggu',
        ]);

        VerifikasiParalel::create([
            'id_user' => $anak->id_user,
            'nomor_surat' => $anak->nomor_surat,
            'role_verifikator' => 'wadir_2',
            'status_keputusan' => 'menunggu',
        ]);

        AuditLog::catat(
            $actorId,
            'SPLIT_PERMOHONAN_MAK',
            'permohonan_pengadaan',
            $anak->nomor_surat,
            $induk->nomor_surat,
            PermohonanPengadaan::STATUS_REVIU_PARALEL,
            $auditMessage
        );

        return $anak;
    }
}
