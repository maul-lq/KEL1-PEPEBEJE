<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pencatatan putaran reviu dokumen oleh PP (`terverifikasi_pp`) maupun persetujuan/pengembalian dokumen oleh PPK.
 */

namespace App\Services\Kontrak;

use App\Models\AuditLog;
use App\Models\PaketPengadaan;
use App\Models\ReviuDokumen;
use App\Models\User;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Layanan Pemrosesan Reviu & Persetujuan Dokumen Pengadaan
 *
 * Mengisolasi penyimpanan reviu di halaman Kontrak/SPK (`storeReviu`) dan keputusan persetujuan dokumen
 * khusus PPK (`keputusanDokumenPpk`) sambil menegakkan batas wewenang RBAC dan kepemilikan akun PP/PPK.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — pengirim notifikasi hasil reviu.
 * Nilai kembali         : `RedirectResponse` ke halaman kontrak atau halaman persetujuan dokumen PPK.
 *
 * Contoh pemanggilan:
 * `return app(ProcessReviuDokumenService::class)->storeReviu($request, Auth::user());`
 */
class ProcessReviuDokumenService
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan untuk mengabari PPBJ, PPK, maupun penelaah terkait.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(ProcessReviuDokumenService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Memproses hasil reviu PP (`terverifikasi_pp`) atau keputusan final PPK (`disetujui` / `perlu_perbaikan`) dari tab Kontrak/Reviu.
     *
     * @param  Request  $request  Payload `nomor_paket`, `status_reviu`, dan `catatan_perbaikan`.
     * @param  User  $user  Pengguna pemegang izin `reviu.pp` atau `reviu.ppk`.
     * @return RedirectResponse Redirect ke `kontrak.index` atau kembali dengan error validasi.
     *
     * Contoh pemanggilan:
     * `return $service->storeReviu($request, Auth::user());`
     */
    public function storeReviu(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_paket' => ['required', 'exists:paket_pengadaan,nomor_paket'],
            'status_reviu' => ['required', 'in:terverifikasi_pp,disetujui,perlu_perbaikan'],
            'catatan_perbaikan' => ['required_if:status_reviu,perlu_perbaikan', 'nullable', 'string'],
        ], [
            'catatan_perbaikan.required_if' => 'Catatan perbaikan atau alasan penolakan wajib diisi saat meminta revisi dokumen pengadaan.',
        ]);

        $paket = PaketPengadaan::where('nomor_paket', $validated['nomor_paket'])->firstOrFail();

        $hasReviuPp = $user->hasPermission('reviu.pp');
        $hasReviuPpk = $user->hasPermission('reviu.ppk');
        $hasViewAllPaket = $user->hasPermission('paket.view_all');

        // menegakkan wewenang murni berbasis permission antara PP dan PPK.
        if ($validated['status_reviu'] === 'terverifikasi_pp' && ! $hasReviuPp) {
            return back()->withErrors([
                'status_reviu' => 'Anda tidak memiliki hak akses verifikasi Pejabat Pengadaan.',
            ])->withInput();
        }

        if ($validated['status_reviu'] === 'disetujui' && ! $hasReviuPpk) {
            return back()->withErrors([
                'status_reviu' => 'Pejabat Pengadaan tidak memiliki wewenang persetujuan akhir. Persetujuan dokumen dilakukan oleh PPK.',
            ])->withInput();
        }

        $isPp = match ($validated['status_reviu']) {
            'terverifikasi_pp' => true,
            'disetujui' => false,
            default => ! $hasReviuPpk
                || ($hasReviuPp && in_array($paket->status_paket, ['terdaftar', 'reviu_dokumen'], true)),
        };

        if (! $isPp && ! $hasViewAllPaket && $paket->id_user_ppk && (int) $paket->id_user_ppk !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda tidak berhak mereviu atau menyetujui paket yang ditugaskan kepada PPK lain.');
        }

        if ($isPp && ! $hasViewAllPaket && $paket->jalur_routing !== PaketPengadaan::ROUTING_PP && (int) $paket->id_user_pp !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda tidak berhak mereviu paket di luar jalur Pejabat Pengadaan.');
        }

        $nextRound = (ReviuDokumen::where('nomor_paket', $paket->nomor_paket)->max('putaran_ke') ?? 0) + 1;

        // menjaga pembacaan catatan opsional agar tetap aman saat penelaah menyetujui tanpa mengisi kolom catatan.
        $catatanMasukan = $validated['catatan_perbaikan'] ?? null;

        ReviuDokumen::create([
            'nomor_paket' => $paket->nomor_paket,
            'id_user' => $user->id_user,
            'putaran_ke' => $nextRound,
            'role_reviewer' => $isPp ? 'pp' : 'ppk',
            'status_reviu' => $validated['status_reviu'],
            'catatan_perbaikan' => $catatanMasukan,
            'tanggal_reviu' => now(),
        ]);

        $statusLama = $paket->status_paket;

        if ($validated['status_reviu'] === 'terverifikasi_pp') {
            $paket->status_paket = PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK;
            $paket->catatan_verifikasi_pp = $catatanMasukan ?: 'Dokumen pengadaan lolos verifikasi Pejabat Pengadaan; berkas diteruskan ke PPK.';
            $paket->save();

            AuditLog::catat(
                $user->id_user,
                'REVIEW_DOKUMEN_PP_BERHASIL',
                'paket_pengadaan',
                $paket->nomor_paket,
                $statusLama,
                $paket->status_paket,
                "Pejabat Pengadaan menyatakan verifikasi dokumen pengadaan paket {$paket->nomor_paket} berhasil; dokumen diteruskan ke PPK."
            );

            $this->notificationService->notifyReviewPpKePpk($paket, $catatanMasukan);

            return redirect()->route('kontrak.index')->with(
                'success',
                "Verifikasi dokumen pengadaan paket {$paket->nomor_paket} berhasil. Berkas diteruskan ke PPK untuk persetujuan."
            );
        }

        if ($validated['status_reviu'] === 'disetujui') {
            $paket->status_paket = PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ;
            $paket->save();

            AuditLog::catat(
                $user->id_user,
                'APPROVAL_PENGADAAN_PPK',
                'paket_pengadaan',
                $paket->nomor_paket,
                $statusLama,
                $paket->status_paket,
                "PPK menyetujui dokumen pengadaan paket {$paket->nomor_paket}; berkas diteruskan ke Unit Pengadaan untuk membuat dokumen kontrak."
            );

            $this->notificationService->notifySiapUploadDokumenPpbj($paket, 'ppk');

            return redirect()->route('kontrak.index')->with(
                'success',
                "Dokumen pengadaan paket {$paket->nomor_paket} berhasil disetujui oleh PPK. Berkas diteruskan ke Unit Pengadaan untuk penerbitan kontrak."
            );
        }

        $paket->status_paket = 'perlu_perbaikan';
        $paket->catatan_verifikasi_pp = ($isPp ? 'Catatan Pejabat Pengadaan: ' : 'Catatan PPK: ').$validated['catatan_perbaikan'];
        $paket->save();

        AuditLog::catat(
            $user->id_user,
            'REVIU_DOKUMEN_PERBAIKAN',
            'paket_pengadaan',
            $paket->nomor_paket,
            $statusLama,
            $paket->status_paket,
            'Penelaah ('.($isPp ? 'Pejabat Pengadaan' : 'PPK').") mengembalikan dokumen paket {$paket->nomor_paket} ke Unit Pengadaan untuk perbaikan: ".$validated['catatan_perbaikan']
        );

        $this->notificationService->notifyReviuDokumen($paket, 'perlu_perbaikan', $validated['catatan_perbaikan'] ?? null);

        return redirect()->route('kontrak.index')->with(
            'success',
            "Dokumen pengadaan paket {$paket->nomor_paket} dikembalikan ke Unit Pengadaan untuk perbaikan."
        );
    }

    /**
     * Memproses keputusan persetujuan atau penolakan dokumen pengadaan khusus dari halaman PPK.
     *
     * @param  Request  $request  Payload `nomor_paket`, `keputusan` (`disetujui`/`ditolak`), dan `catatan_alasan`.
     * @param  User  $user  Pengguna PPK aktif pemegang izin `reviu.ppk`.
     * @return RedirectResponse Redirect ke halaman persetujuan dokumen PPK.
     *
     * Contoh pemanggilan:
     * `return $service->decidePpkDocument($request, Auth::user());`
     */
    public function decidePpkDocument(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_paket' => ['required', 'exists:paket_pengadaan,nomor_paket'],
            'keputusan' => ['required', 'in:disetujui,ditolak'],
            'catatan_alasan' => ['required_if:keputusan,ditolak', 'nullable', 'string'],
        ], [
            'catatan_alasan.required_if' => 'Catatan alasan penolakan wajib diisi saat mengembalikan dokumen pengadaan ke Unit Pengadaan.',
        ]);

        // hanya memuat relasi permohonan yang dibutuhkan notifikasi pengembalian dokumen tanpa menarik koleksi reviuDokumen.
        $paket = PaketPengadaan::with(['permohonan'])->where('nomor_paket', $validated['nomor_paket'])->firstOrFail();

        if (! $user->hasPermission('paket.view_all') && (int) $paket->id_user_ppk !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda tidak berhak memproses paket yang ditugaskan ke akun PPK lain.');
        }

        $statusLama = $paket->status_paket;
        $nextRound = (ReviuDokumen::where('nomor_paket', $paket->nomor_paket)->max('putaran_ke') ?? 0) + 1;
        $isDisetujui = ($validated['keputusan'] === 'disetujui');
        // memakai pesan persetujuan bawaan bila PPK menyetujui dokumen tanpa mengirimkan catatan tambahan.
        $catatan = ($validated['catatan_alasan'] ?? null) ?: 'Dokumen pengadaan disetujui oleh PPK; berkas diteruskan ke Unit Pengadaan.';

        ReviuDokumen::create([
            'nomor_paket' => $paket->nomor_paket,
            'id_user' => $user->id_user,
            'putaran_ke' => $nextRound,
            'role_reviewer' => 'ppk',
            'status_reviu' => $isDisetujui ? 'disetujui' : 'perlu_perbaikan',
            'catatan_perbaikan' => $catatan,
            'tanggal_reviu' => now(),
        ]);

        if ($isDisetujui) {
            $paket->status_paket = PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ;
            $paket->save();

            AuditLog::catat(
                $user->id_user,
                'APPROVAL_DOKUMEN_PENGADAAN_PPK',
                'paket_pengadaan',
                $paket->nomor_paket,
                $statusLama,
                $paket->status_paket,
                "PPK ({$user->nama}) menyetujui dokumen paket {$paket->nomor_paket}; diteruskan ke Unit Pengadaan."
            );

            $this->notificationService->notifySiapUploadDokumenPpbj($paket, 'ppk');

            return redirect()->route('ppk.persetujuan-dokumen.index')->with(
                'success',
                "Dokumen pengadaan paket {$paket->nomor_paket} berhasil disetujui oleh PPK. Unit Pengadaan dapat melanjutkan pelaksanaan pengadaan."
            );
        }

        $paket->status_paket = 'perlu_perbaikan';
        $paket->catatan_verifikasi_pp = "Catatan Penolakan PPK ({$user->nama}): ".$catatan;
        $paket->save();

        AuditLog::catat(
            $user->id_user,
            'PENOLAKAN_DOKUMEN_PENGADAAN_PPK',
            'paket_pengadaan',
            $paket->nomor_paket,
            $statusLama,
            $paket->status_paket,
            "PPK ({$user->nama}) mengembalikan dokumen pengadaan paket {$paket->nomor_paket} ke Unit Pengadaan untuk perbaikan: ".$catatan
        );

        $this->notificationService->notifyReviuDokumen($paket, 'perlu_perbaikan', $catatan);

        return redirect()->route('ppk.persetujuan-dokumen.index')->with(
            'success',
            "Dokumen pengadaan paket {$paket->nomor_paket} dikembalikan ke Unit Pengadaan untuk penyusunan ulang."
        );
    }
}
