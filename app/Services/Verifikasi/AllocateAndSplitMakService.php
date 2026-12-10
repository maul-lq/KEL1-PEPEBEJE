<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani alokasi/penahanan pos anggaran MAK oleh Perencanaan, penetapan PPK awal, dan pemecahan (split) usulan per MAK.
 */

namespace App\Services\Verifikasi;

use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use DomainException;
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
        public PengadaanNotificationService $notificationService,
        public ?SyncAlokasiMakService $syncAlokasiMakService = null
    ) {
        $this->syncAlokasiMakService ??= app(SyncAlokasiMakService::class);
    }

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
            'file_memo_ketersediaan_mak' => ['nullable', DokumenUploadRule::pdfOrImage()],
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
        $nominalAlokasi = round((float) $validated['nominal_alokasi'], 2);
        $fileMemoMakPath = $permohonan->file_memo_ketersediaan_mak;
        $uploadedFilePath = null;

        try {
            // membungkus validasi kunci/saldo MAK, perpindahan pos anggaran, dan pembaruan status dalam satu transaksi atomik agar kegagalan tidak merusak MAK lama.
            $hasil = DB::transaction(function () use (
                $request,
                $validated,
                $user,
                $idPpkAwal,
                $nomorMemoMak,
                $nominalAlokasi,
                &$fileMemoMakPath,
                &$uploadedFilePath
            ): array {
                $lockedPermohonan = PermohonanPengadaan::where('nomor_surat', $validated['nomor_surat'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! $lockedPermohonan->canAllocateMakByPerencanaan()) {
                    throw new DomainException("Pos anggaran untuk usulan {$lockedPermohonan->nomor_surat} sudah ditetapkan dan tidak dapat diubah kembali.");
                }

                $estimasiSebelum = round((float) ($lockedPermohonan->estimasi_total_pagu ?? 0), 2);
                $mutasi = $this->syncAlokasiMakService->allocateForPermohonan(
                    $lockedPermohonan,
                    $validated['kode_mak'],
                    $nominalAlokasi,
                    $user->id_user
                );
                /** @var AnggaranMAK $lockedMak */
                $lockedMak = $mutasi['mak'];
                $nominalBerubah = abs($nominalAlokasi - $estimasiSebelum) >= 0.005
                    || ($mutasi['nominal_lama'] > 0 && abs($nominalAlokasi - $mutasi['nominal_lama']) >= 0.005);

                if ($request->hasFile('file_memo_ketersediaan_mak')) {
                    $uploadedFilePath = $request->file('file_memo_ketersediaan_mak')->store('memo_perencanaan', 'public');
                    $fileMemoMakPath = $uploadedFilePath;
                }

                $verifPerencanaan = VerifikasiParalel::firstOrCreate(
                    ['nomor_surat' => $lockedPermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
                    ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
                );
                $verifPerencanaan->id_user = $user->id_user;
                $verifPerencanaan->status_keputusan = 'disetujui';
                $verifPerencanaan->nomor_memo = $nomorMemoMak;
                if ($fileMemoMakPath) {
                    $verifPerencanaan->file_memo = $fileMemoMakPath;
                }
                $verifPerencanaan->catatan_alasan = $validated['catatan_anggaran'] ?? 'Pos Anggaran tersedia dan Memo Ketersediaan Anggaran diterbitkan ke Bidang 2 & PPK.';
                $verifPerencanaan->tanggal_keputusan = now();
                $verifPerencanaan->save();

                $statusLama = $lockedPermohonan->status_permohonan;
                $lockedPermohonan->kode_mak = $lockedMak->kode_mak;
                $lockedPermohonan->estimasi_total_pagu = $nominalAlokasi;
                $lockedPermohonan->status_anggaran = 'tersedia';
                $lockedPermohonan->id_user_ppk_awal = $idPpkAwal;
                $lockedPermohonan->nomor_memo_ketersediaan_mak = $nomorMemoMak;
                if ($fileMemoMakPath) {
                    $lockedPermohonan->file_memo_ketersediaan_mak = $fileMemoMakPath;
                }
                $lockedPermohonan->catatan_memo_ketersediaan_mak = $validated['catatan_anggaran'] ?? 'Pos Anggaran tersedia di anggaran kampus.';

                // mereset persetujuan Wadir II & PPK ke menunggu bila Perencanaan mengubah nominal alokasi dari nilai sebelumnya agar nominal baru ikut diverifikasi.
                $this->ensureParalelSlots($lockedPermohonan, $user->id_user, $idPpkAwal, $nominalBerubah);

                $wadirAcc = VerifikasiParalel::where('nomor_surat', $lockedPermohonan->nomor_surat)
                    ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                    ->where('status_keputusan', 'disetujui')
                    ->exists();

                $ppkAcc = ! $idPpkAwal || VerifikasiParalel::where('nomor_surat', $lockedPermohonan->nomor_surat)
                    ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                    ->where('status_keputusan', 'disetujui')
                    ->exists();

                if ($wadirAcc && $ppkAcc) {
                    $lockedPermohonan->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
                    $lockedPermohonan->save();

                    AuditLog::catat(
                        $user->id_user,
                        'ALOKASI_MAK_DISETUJUI_PENUH',
                        'permohonan_pengadaan',
                        $lockedPermohonan->nomor_surat,
                        $statusLama,
                        'disetujui',
                        "Pos Anggaran {$lockedMak->kode_mak} tersedia (Memo: {$nomorMemoMak}), Wadir 2 dan PPK telah menyetujui, diteruskan ke Unit Pengadaan."
                    );

                    return [
                        'permohonan' => $lockedPermohonan,
                        'mak' => $lockedMak,
                        'disetujui_penuh' => true,
                        'wadir_acc' => true,
                        'ppk_acc' => true,
                    ];
                }

                $lockedPermohonan->status_permohonan = PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK;
                $lockedPermohonan->save();

                AuditLog::catat(
                    $user->id_user,
                    'MEMO_KETERSEDIAAN_MAK_KE_WADIR2_PPK',
                    'permohonan_pengadaan',
                    $lockedPermohonan->nomor_surat,
                    $statusLama,
                    PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                    "Perencanaan menerbitkan Memo Ketersediaan MAK ({$nomorMemoMak}) pada {$lockedMak->kode_mak} ke verifikator terkait."
                );

                return [
                    'permohonan' => $lockedPermohonan,
                    'mak' => $lockedMak,
                    'disetujui_penuh' => false,
                    'wadir_acc' => $wadirAcc,
                    'ppk_acc' => $ppkAcc,
                ];
            });
        } catch (DomainException $exception) {
            return redirect()->back()
                ->with('error', $exception->getMessage())
                ->withInput();
        }

        $permohonan = $hasil['permohonan'];
        $mak = $hasil['mak'];
        $this->notificationService->notifyAlokasiMak($permohonan, $mak, 'setuju', $validated['catatan_anggaran'] ?? null);

        if ($hasil['disetujui_penuh']) {
            return redirect()->route('verifikasi.perencanaan')->with(
                'success',
                "Pos Anggaran {$mak->kode_mak} berhasil dialokasikan. Wadir 2 dan PPK telah menyetujui, berkas diteruskan ke Unit Pengadaan."
            );
        }

        $pihakMenunggu = [];
        if (! $hasil['wadir_acc']) {
            $pihakMenunggu[] = 'Wadir II';
        }
        if (! $hasil['ppk_acc']) {
            $pihakMenunggu[] = 'PPK terpilih';
        }
        $infoTujuan = implode(' serta ', $pihakMenunggu);

        return redirect()->route('verifikasi.perencanaan')->with(
            'success',
            "Pos Anggaran {$mak->kode_mak} tersedia dan Memo Ketersediaan Anggaran ({$nomorMemoMak}) telah dikirim ke {$infoTujuan}."
        );
    }

    /**
     * Mendelegasikan pemecahan surat permohonan berdasarkan pos anggaran ke `SplitPermohonanMakService`.
     *
     * @param  Request  $request  Data surat induk, alasan pemecahan, serta rincian pecahan pos anggaran.
     * @param  User  $user  Pengguna Perencanaan pemegang izin `permohonan.split_mak`.
     * @return RedirectResponse Redirect ke halaman perencanaan setelah berkas pecahan tersimpan.
     *
     * Contoh pemanggilan:
     * `return $service->splitMak($request, Auth::user());`
     */
    public function splitMak(Request $request, User $user): RedirectResponse
    {
        return app(SplitPermohonanMakService::class)->handle($request, $user);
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
        $nominalDipulihkan = DB::transaction(function () use ($permohonan, $user, $catatan): float {
            $lockedPermohonan = PermohonanPengadaan::where('nomor_surat', $permohonan->nomor_surat)
                ->lockForUpdate()
                ->firstOrFail();

            // melepas alokasi MAK lama bila usulan yang sebelumnya sudah teralokasi (mis. pasca revisi) kini ditahan agar saldo MAK tidak tertahan sia-sia.
            $pulih = $this->syncAlokasiMakService->releaseAllForPermohonan(
                $lockedPermohonan,
                $user->id_user,
                'PULIHKAN_MAK_TAHAN_ANGGARAN',
                'Pengembalian alokasi MAK karena usulan ditahan oleh Bagian Perencanaan'
            );

            $verifPerencanaan = VerifikasiParalel::firstOrCreate(
                ['nomor_surat' => $lockedPermohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PERENCANAAN],
                ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
            );
            $verifPerencanaan->id_user = $user->id_user;
            $verifPerencanaan->status_keputusan = 'pending_anggaran';
            $verifPerencanaan->catatan_alasan = $catatan ?? 'Anggaran belum tersedia di kampus (Ditahan).';
            $verifPerencanaan->tanggal_keputusan = now();
            $verifPerencanaan->save();

            $statusLama = $lockedPermohonan->status_permohonan;
            $lockedPermohonan->status_permohonan = PermohonanPengadaan::STATUS_PENDING_ANGGARAN;
            $lockedPermohonan->status_anggaran = 'hold';
            $lockedPermohonan->kode_mak = null;
            $lockedPermohonan->save();

            AuditLog::catat(
                $user->id_user,
                'HOLD_ANGGARAN_PERMOHONAN',
                'permohonan_pengadaan',
                $lockedPermohonan->nomor_surat,
                $statusLama,
                PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
                'Perencanaan menahan (Hold/Pending) usulan karena anggaran belum tersedia: '.($catatan ?? 'Anggaran belum siap')
            );

            return $pulih;
        });

        $permohonan->refresh();
        $this->notificationService->notifyAlokasiMak($permohonan, $mak, 'tahan', $catatan);

        $infoPulih = $nominalDipulihkan > 0
            ? ' Saldo alokasi sebelumnya sebesar Rp '.number_format($nominalDipulihkan, 0, ',', '.').' dikembalikan ke pos anggaran.'
            : '';

        return redirect()->route('verifikasi.perencanaan')->with(
            'error',
            "Usulan {$permohonan->nomor_surat} ditahan sementara karena anggaran belum siap.{$infoPulih}"
        );
    }

    /**
     * Memastikan baris antrean verifikasi paralel untuk Wadir II dan akun PPK terpilih tersedia dengan status tepat.
     *
     * @param  PermohonanPengadaan  $permohonan  Usulan sasaran alokasi MAK.
     * @param  int  $actorUserId  ID pengguna Perencanaan pelaksana.
     * @param  int|string|null  $idPpkAwal  ID akun PPK terpilih untuk persetujuan awal.
     * @param  bool  $resetApprovals  True untuk mereset persetujuan Wadir II & PPK ke menunggu bila nominal berubah.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->ensureParalelSlots($permohonan, $user->id_user, $idPpkAwal, false);`
     */
    private function ensureParalelSlots(
        PermohonanPengadaan $permohonan,
        int $actorUserId,
        int|string|null $idPpkAwal,
        bool $resetApprovals = false
    ): void {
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
        } elseif ($resetApprovals || $verifWadir->status_keputusan !== 'disetujui') {
            $verifWadir->status_keputusan = 'menunggu';
            if ($resetApprovals) {
                $verifWadir->nomor_memo = null;
                $verifWadir->file_memo = null;
                $verifWadir->catatan_alasan = null;
                $verifWadir->tanggal_keputusan = null;
            }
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
            } elseif ($isGantiPpk || $resetApprovals) {
                // reset status PPK ke 'menunggu' apabila pejabat PPK diganti atau nominal alokasi berubah dari persetujuan sebelumnya.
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
}
