<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani keputusan paralel Wakil Direktur II (Setujui/Revisi/Tolak + pemulihan MAK) dan persetujuan awal oleh akun PPK terpilih.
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
 * Layanan Keputusan Verifikasi Paralel (Wadir II & PPK Awal)
 *
 * Mengevaluasi keputusan masing-masing pihak beserta pengembalian saldo pos MAK secara atomik saat penolakan
 * permanen oleh Wadir II dan meneruskan berkas ke PPBJ ketika seluruh pihak paralel telah menyetujui.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — pengirim notifikasi keputusan awal.
 * Nilai kembali         : `RedirectResponse` ke halaman antrean terkait.
 *
 * Contoh pemanggilan:
 * `return app(ProcessParalelDecisionService::class)->decideWadir2($request, $user);`
 */
class ProcessParalelDecisionService
{
    /**
     * Mengikat layanan notifikasi PBJ untuk setiap keputusan Wadir II dan PPK awal.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(ProcessParalelDecisionService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Memproses keputusan Wakil Direktur II (`disetujui`, `revisi`, atau `ditolak`) atas suatu usulan.
     *
     * @param  Request  $request  Payload keputusan Wadir II, catatan alasan, nomor memo, dan berkas memo.
     * @param  User  $user  Pengguna Wadir II pemegang izin `verifikasi.wadir_2_decide`.
     * @return RedirectResponse Redirect ke halaman antrean atau sebelumnya dengan pesan hasil keputusan.
     *
     * Contoh pemanggilan:
     * `return $service->decideWadir2($request, Auth::user());`
     */
    public function decideWadir2(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_surat' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'keputusan' => ['required', 'in:disetujui,ditolak,revisi'],
            'catatan_alasan' => ['required_if:keputusan,ditolak,revisi', 'nullable', 'string'],
            'nomor_memo' => ['nullable', 'string', 'max:100'],
            'file_memo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ], [
            'catatan_alasan.required_if' => 'Catatan alasan penolakan/revisi wajib diisi saat Wadir 2 menolak atau meminta revisi usulan.',
        ]);

        $permohonan = PermohonanPengadaan::findOrFail($validated['nomor_surat']);

        if (! in_array($permohonan->status_permohonan, [
            PermohonanPengadaan::STATUS_REVIU_PARALEL,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
        ], true)) {
            return redirect()->route('verifikasi.wadir-2')
                ->with('error', 'Usulan hanya dapat diputuskan Wadir II pada tahap persetujuan awal setelah pos anggaran ditetapkan.');
        }

        // menahan penimpaan keputusan apabila Wakil Direktur II sudah menyetujui usulan ini sebelumnya.
        if (! $permohonan->canDecideByWadir2()) {
            return redirect()->route('verifikasi.wadir-2')
                ->with('error', 'Persetujuan Wakil Direktur II untuk usulan ini sudah tercatat dan tidak dapat diubah kembali.');
        }

        $verifWadir = VerifikasiParalel::firstOrCreate(
            ['nomor_surat' => $permohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_WADIR_2],
            ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
        );
        $verifWadir->id_user = $user->id_user;
        $verifWadir->status_keputusan = $validated['keputusan'];
        $verifWadir->catatan_alasan = $validated['catatan_alasan'] ?? null;
        if ($request->filled('nomor_memo')) {
            $verifWadir->nomor_memo = $validated['nomor_memo'];
        } elseif ($validated['keputusan'] === 'disetujui' && empty($verifWadir->nomor_memo)) {
            $verifWadir->nomor_memo = 'MEMO-WADIR2/'.date('Ymd').'/'.rand(100, 999);
        }
        if ($request->hasFile('file_memo')) {
            $verifWadir->file_memo = $request->file('file_memo')->store('memo_wadir2', 'public');
        }
        $verifWadir->tanggal_keputusan = now();
        $verifWadir->save();

        if ($validated['keputusan'] === 'revisi') {
            $permohonan->status = 'perlu_revisi';
            $permohonan->status_permohonan = 'perlu_revisi';
            $permohonan->alasan_revisi = $validated['catatan_alasan'];
            $permohonan->save();

            AuditLog::catat(
                $user->id_user,
                'WADIR2_MINTA_REVISI',
                'permohonan_pengadaan',
                $permohonan->nomor_surat,
                'reviu_paralel',
                'perlu_revisi',
                "Wadir 2 meminta revisi usulan permohonan dengan catatan: {$validated['catatan_alasan']}"
            );

            $this->notificationService->notifyKeputusanWadir2($permohonan, 'revisi', $validated['catatan_alasan']);

            return redirect()->back()->with(
                'success',
                "Permintaan revisi usulan {$permohonan->nomor_surat} telah disimpan dan dikembalikan ke pengusul."
            );
        }

        if ($validated['keputusan'] === 'ditolak') {
            $statusLama = $permohonan->status_permohonan;

            // membungkus penolakan permanen dan pemulihan sisa pagu pos anggaran secara atomik agar anggaran tidak menggantung pada surat yang ditolak.
            DB::transaction(function () use ($permohonan, $validated, $user, $statusLama): void {
                $alokasiList = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)->get();
                foreach ($alokasiList as $alokasi) {
                    $mak = AnggaranMAK::find($alokasi->kode_mak);
                    if ($mak) {
                        $sisaLama = (string) $mak->sisa_pagu_mak;
                        $nominalPulih = (float) $alokasi->nominal_alokasi;
                        $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + $nominalPulih;
                        $mak->save();

                        AuditLog::catat(
                            $user->id_user,
                            'PULIHKAN_MAK_TOLAK_WADIR2',
                            'anggaran_mak',
                            $mak->kode_mak,
                            $sisaLama,
                            (string) $mak->sisa_pagu_mak,
                            'Pengembalian alokasi Rp '.number_format($nominalPulih, 0, ',', '.')." ke pos anggaran {$mak->kode_mak} karena usulan {$permohonan->nomor_surat} ditolak oleh Wadir 2."
                        );
                    }
                    $alokasi->delete();
                }

                $permohonan->status = 'ditolak';
                $permohonan->status_permohonan = PermohonanPengadaan::STATUS_DITOLAK;
                $permohonan->alasan_revisi = $validated['catatan_alasan'];
                $permohonan->save();

                AuditLog::catat(
                    $user->id_user,
                    'WADIR2_TOLAK_USULAN',
                    'permohonan_pengadaan',
                    $permohonan->nomor_surat,
                    $statusLama,
                    'ditolak',
                    "Wadir 2 menolak usulan permohonan dengan alasan: {$validated['catatan_alasan']}"
                );
            });

            $this->notificationService->notifyKeputusanWadir2($permohonan, 'ditolak', $validated['catatan_alasan']);

            return redirect()->back()->with(
                'success',
                "Keputusan penolakan usulan {$permohonan->nomor_surat} telah disimpan dan alokasi pos anggaran telah dikembalikan."
            );
        }

        $perencanaanAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->where('status_keputusan', 'disetujui')
            ->exists() || ! empty($permohonan->kode_mak);

        $ppkAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        if ($perencanaanAcc && $ppkAcc) {
            $statusLama = $permohonan->status_permohonan;
            $permohonan->status = 'disetujui';
            $permohonan->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
            $permohonan->save();

            AuditLog::catat(
                $user->id_user,
                'PERSETUJUAN_PENUH_AWAL_KE_PPBJ',
                'permohonan_pengadaan',
                $permohonan->nomor_surat,
                $statusLama,
                'disetujui',
                'Usulan disetujui penuh oleh Perencanaan, Wadir 2, dan PPK terpilih; otomatis diteruskan ke PPBJ.'
            );

            $this->notificationService->notifyKeputusanWadir2($permohonan, 'disetujui');

            return redirect()->back()->with(
                'success',
                'Persetujuan Wadir 2 berhasil dicatat. Wadir 2 dan PPK telah menyetujui, usulan diteruskan ke Unit Pengadaan.'
            );
        }

        $statusLama = $permohonan->status_permohonan;
        $permohonan->status_permohonan = $perencanaanAcc
            ? PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK
            : PermohonanPengadaan::STATUS_REVIU_PARALEL;
        $permohonan->status = $permohonan->status_permohonan;
        $permohonan->save();

        // mencatat jejak audit persetujuan tunggal Wadir II ketika PPK terpilih belum memberi keputusan agar riwayat persetujuan paralel tetap lengkap.
        AuditLog::catat(
            $user->id_user,
            'WADIR2_SETUJU_USULAN',
            'permohonan_pengadaan',
            $permohonan->nomor_surat,
            $statusLama,
            $permohonan->status_permohonan,
            "Wadir 2 menyetujui kegiatan usulan permohonan (Memo: {$verifWadir->nomor_memo}); menunggu persetujuan PPK terpilih."
        );

        $this->notificationService->notifyKeputusanWadir2($permohonan, 'disetujui', $validated['catatan_alasan'] ?? null);

        $pesanTunggu = $perencanaanAcc
            ? 'Persetujuan Wadir 2 berhasil dicatat. Menunggu persetujuan PPK terpilih.'
            : 'Persetujuan Wadir 2 berhasil dicatat. Menunggu persetujuan PPK terpilih dan Perencanaan.';

        return redirect()->back()->with('success', $pesanTunggu);
    }

    /**
     * Memproses keputusan persetujuan atau pengembalian revisi awal oleh akun PPK yang ditugaskan.
     *
     * @param  Request  $request  Payload keputusan PPK (`disetujui` atau `ditolak`), alasan, nomor memo, dan berkas memo.
     * @param  User  $user  Pengguna PPK aktif pemegang izin `verifikasi.ppk_approve`.
     * @return RedirectResponse Redirect ke halaman antrean PPK atau kembali dengan pesan keputusan.
     *
     * Contoh pemanggilan:
     * `return $service->decidePpkAwal($request, Auth::user());`
     */
    public function decidePpkAwal(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_surat' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'keputusan' => ['required', 'in:disetujui,ditolak'],
            'catatan_alasan' => ['required_if:keputusan,ditolak', 'nullable', 'string'],
            'nomor_memo' => ['nullable', 'string', 'max:100'],
            'file_memo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ], [
            'catatan_alasan.required_if' => 'Catatan alasan penolakan wajib diisi saat PPK menolak usulan permohonan.',
        ]);

        $permohonan = PermohonanPengadaan::findOrFail($validated['nomor_surat']);

        // tegakkan isolasi 4 akun PPK: PPK yang tidak ditugaskan sebagai id_user_ppk_awal ditolak dengan 403.
        if ((int) $permohonan->id_user_ppk_awal !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda tidak berhak memproses persetujuan awal untuk usulan yang ditugaskan ke akun PPK lain.');
        }

        // menolak pengiriman ulang keputusan apabila PPK sudah menyetujui atau berkas sudah melewati tahap verifikasi awal.
        if (! $permohonan->canDecideByPpkAwal((int) $user->id_user)) {
            return redirect()->route('verifikasi.ppk')
                ->with('error', 'Persetujuan awal PPK pada usulan ini sudah selesai dicatat dan tidak dapat diubah kembali.');
        }

        $verifPpk = VerifikasiParalel::firstOrCreate(
            ['nomor_surat' => $permohonan->nomor_surat, 'role_verifikator' => VerifikasiParalel::ROLE_PPK],
            ['id_user' => $user->id_user, 'status_keputusan' => 'menunggu']
        );
        $verifPpk->id_user = $user->id_user;
        $verifPpk->status_keputusan = $validated['keputusan'];
        $verifPpk->catatan_alasan = $validated['catatan_alasan'] ?? 'Usulan disetujui oleh PPK atas Memo Ketersediaan MAK Perencanaan';
        if ($request->filled('nomor_memo')) {
            $verifPpk->nomor_memo = $validated['nomor_memo'];
        } elseif ($validated['keputusan'] === 'disetujui' && empty($verifPpk->nomor_memo)) {
            $verifPpk->nomor_memo = 'MEMO-PPK/'.date('Ymd').'/'.rand(100, 999);
        }
        if ($request->hasFile('file_memo')) {
            $verifPpk->file_memo = $request->file('file_memo')->store('memo_ppk', 'public');
        }
        $verifPpk->tanggal_keputusan = now();
        $verifPpk->save();

        if ($validated['keputusan'] === 'ditolak') {
            $statusLama = $permohonan->status_permohonan;
            $permohonan->status = 'perlu_revisi';
            $permohonan->status_permohonan = 'perlu_revisi';
            $permohonan->alasan_revisi = $validated['catatan_alasan'];
            $permohonan->save();

            AuditLog::catat(
                $user->id_user,
                'PPK_AWAL_TOLAK_USULAN',
                'permohonan_pengadaan',
                $permohonan->nomor_surat,
                $statusLama,
                'perlu_revisi',
                "PPK ({$user->nama}) mengembalikan usulan permohonan untuk perbaikan: {$validated['catatan_alasan']}"
            );

            $this->notificationService->notifyKeputusanPpkAwal($permohonan, 'ditolak', $validated['catatan_alasan']);

            return redirect()->back()->with(
                'success',
                "Keputusan penolakan/permintaan revisi usulan {$permohonan->nomor_surat} oleh PPK telah disimpan dan dikembalikan ke pengusul."
            );
        }

        $perencanaanAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->where('status_keputusan', 'disetujui')
            ->exists() || ! empty($permohonan->kode_mak);

        $wadirAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        if ($perencanaanAcc && $wadirAcc) {
            $statusLama = $permohonan->status_permohonan;
            $permohonan->status = 'disetujui';
            $permohonan->status_permohonan = PermohonanPengadaan::STATUS_DISETUJUI;
            $permohonan->save();

            AuditLog::catat(
                $user->id_user,
                'PERSETUJUAN_PENUH_AWAL_KE_PPBJ',
                'permohonan_pengadaan',
                $permohonan->nomor_surat,
                $statusLama,
                'disetujui',
                "PPK ({$user->nama}) dan Wadir 2 telah menyetujui lengkap; berkas diteruskan ke PPBJ."
            );

            $this->notificationService->notifyKeputusanPpkAwal($permohonan, 'disetujui', $validated['catatan_alasan'] ?? null);

            return redirect()->back()->with(
                'success',
                "Persetujuan PPK dicatat. Wadir 2 dan PPK telah menyetujui, berkas {$permohonan->nomor_surat} diteruskan ke Unit Pengadaan."
            );
        }

        $permohonan->status_permohonan = PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK;
        $permohonan->status = PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK;
        $permohonan->save();

        AuditLog::catat(
            $user->id_user,
            'PPK_AWAL_SETUJU_USULAN',
            'permohonan_pengadaan',
            $permohonan->nomor_surat,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
            PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
            "PPK ({$user->nama}) menyetujui usulan awal; menunggu persetujuan Wadir 2."
        );

        $this->notificationService->notifyKeputusanPpkAwal($permohonan, 'disetujui', $validated['catatan_alasan'] ?? null);

        return redirect()->back()->with(
            'success',
            "Persetujuan PPK untuk surat {$permohonan->nomor_surat} berhasil dicatat. Menunggu persetujuan Wadir II."
        );
    }
}
