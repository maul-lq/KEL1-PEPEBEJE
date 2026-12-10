<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani alur pengajuan berkas pembayaran, revisi berkas ditolak, persetujuan memo bayar paralel Wadir II & PPK, penerbitan SPP, serta pencairan dana SP2D.
 */

namespace App\Services\Pembayaran;

use App\Models\AuditLog;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\Verifikasi\SyncAlokasiMakService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Layanan Pemrosesan Alur Kerja Pembayaran & Pencairan SP2D
 *
 * Memusatkan seluruh mutasi pembayaran mulai dari pengajuan berkas pasca-BAST, perbaikan berkas ditolak tanpa
 * membatalkan memo yang sudah ACC, persetujuan paralel memo bayar, terbit SPP, hingga transfer SP2D Keuangan.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — layanan notifikasi transisi pembayaran.
 * Nilai kembali         : `RedirectResponse` ke `pembayaran.index` dengan pesan status atau kembali dengan error validasi.
 *
 * Contoh pemanggilan:
 * `return app(ProcessPembayaranFlowService::class)->storePengajuan($request, Auth::user());`
 */
class ProcessPembayaranFlowService
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan untuk mengabari Wadir II, PPK, PPBJ, dan Keuangan.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$flowService = app(ProcessPembayaranFlowService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public ?SyncAlokasiMakService $syncAlokasiMakService = null
    ) {
        $this->syncAlokasiMakService ??= app(SyncAlokasiMakService::class);
    }

    /**
     * Memproses pengajuan berkas pembayaran termin setelah BAST terbit serta membuatkan 2 antrean memo (PPK & Wadir II).
     *
     * @param  Request  $request  Payload pengajuan pembayaran termasuk kwitansi, invoice, dan penunjang opsional.
     * @param  User  $user  Petugas PPBJ pengaju berkas pembayaran.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah status tagihan menjadi `reviu_memo`.
     *
     * Contoh pemanggilan:
     * `return $flowService->storePengajuan($request, Auth::user());`
     */
    public function storePengajuan(Request $request, User $user): RedirectResponse
    {
        if (empty($request->nomor_pembayaran)) {
            $request->merge(['nomor_pembayaran' => 'SPP/'.date('Ymd').'/'.strtoupper(Str::random(6))]);
        }
        if (empty($request->tanggal_pengajuan)) {
            $request->merge(['tanggal_pengajuan' => now()->toDateString()]);
        }

        $validated = $request->validate([
            'nomor_pembayaran' => ['required', 'string', 'max:100', 'unique:pembayaran,nomor_pembayaran'],
            'nomor_paket' => ['required', 'exists:paket_pengadaan,nomor_paket'],
            'tahap_termin' => ['required', 'integer', 'min:1'],
            'nominal_pengajuan' => ['required', 'numeric', 'min:1'],
            'tanggal_pengajuan' => ['required', 'date'],
            'jatuh_tempo' => ['nullable', 'date'],
            'nomor_kwitansi' => ['required', 'string', 'max:100'],
            'file_kwitansi' => [
                Rule::requiredIf(function () use ($request): bool {
                    $nomorPaket = $request->input('nomor_paket');
                    if (! $nomorPaket) {
                        return true;
                    }

                    $paket = PaketPengadaan::find($nomorPaket);

                    return $paket !== null && empty($paket->file_kwitansi_belanja);
                }),
                'nullable',
                DokumenUploadRule::pdfOrImage(),
            ],
            'nomor_invoice' => ['required', 'string', 'max:100'],
            'file_invoice' => ['required', DokumenUploadRule::pdfOrImage()],
            'file_dokumen_penunjang' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ], [
            'nomor_kwitansi.required' => 'Nomor kwitansi pembayaran wajib diisi.',
            'file_kwitansi.required' => 'Berkas kwitansi pembayaran wajib diunggah karena paket ini belum memiliki arsip kwitansi belanja langsung.',
            'nomor_invoice.required' => 'Nomor invoice tagihan rekanan wajib diisi.',
            'file_invoice.required' => 'Berkas invoice tagihan rekanan wajib diunggah.',
        ]);

        $paket = PaketPengadaan::with('kontrakSpk')->findOrFail($validated['nomor_paket']);
        $nominalPengajuan = round((float) $validated['nominal_pengajuan'], 2);
        $sisaBatas = $this->resolveSisaBatasPembayaran($paket);

        // menolak pengajuan yang melampaui nilai kontrak/realisasi tersisa sebelum mengunggah berkas atau meneruskan memo ke Wadir II & PPK.
        if ($nominalPengajuan > $sisaBatas) {
            throw ValidationException::withMessages([
                'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
            ]);
        }

        $penunjangPath = $request->hasFile('file_dokumen_penunjang')
            ? $request->file('file_dokumen_penunjang')->store('penunjang', 'public')
            : null;

        $uploadedKwitansiPath = $request->hasFile('file_kwitansi')
            ? $request->file('file_kwitansi')->store('kwitansi', 'public')
            : null;
        $kwitansiPath = $uploadedKwitansiPath ?? $paket->file_kwitansi_belanja;

        $invoicePath = $request->file('file_invoice')->store('invoice', 'public');

        $nomorKwitansi = $validated['nomor_kwitansi'];
        $nomorInvoice = $validated['nomor_invoice'];

        try {
            // mengunci baris paket di dalam transaksi agar dua pengajuan termin bersamaan tidak dapat menembus batas nilai kontrak.
            $hasil = DB::transaction(function () use (
                $validated,
                $user,
                $nominalPengajuan,
                $nomorKwitansi,
                $kwitansiPath,
                $nomorInvoice,
                $invoicePath,
                $penunjangPath
            ): array {
                $lockedPaket = PaketPengadaan::with(['kontrakSpk', 'permohonan'])
                    ->where('nomor_paket', $validated['nomor_paket'])
                    ->lockForUpdate()
                    ->firstOrFail();

                $sisaBatasTerkunci = $this->resolveSisaBatasPembayaran($lockedPaket);
                if ($nominalPengajuan > $sisaBatasTerkunci) {
                    throw ValidationException::withMessages([
                        'nominal_pengajuan' => 'Nominal pengajuan tidak boleh melebihi nilai kontrak perikatan.',
                    ]);
                }

                $createdPembayaran = Pembayaran::create([
                    'nomor_pembayaran' => $validated['nomor_pembayaran'],
                    'nomor_paket' => $validated['nomor_paket'],
                    'id_user_pengaju' => $user->id_user,
                    'tahap_termin' => $validated['tahap_termin'],
                    'nominal_pengajuan' => $nominalPengajuan,
                    'tanggal_pengajuan' => $validated['tanggal_pengajuan'],
                    'jatuh_tempo' => $validated['jatuh_tempo'] ?? now()->addDays(30)->toDateString(),
                    'status_pembayaran' => 'reviu_memo',
                    'nomor_kwitansi' => $nomorKwitansi,
                    'file_kwitansi' => $kwitansiPath,
                    'nomor_invoice' => $nomorInvoice,
                    'file_invoice' => $invoicePath,
                    'file_dokumen_penunjang' => $penunjangPath,
                    'file_spp' => null,
                ]);

                $lockedPaket->status_paket = 'pengajuan_pembayaran';
                $lockedPaket->save();

                // membentuk kedua memo persetujuan secara paralel untuk PPK penanggung jawab dan Wadir II.
                $defaultPpk = User::eligibleForPpk()->first();
                $ppkUserId = $lockedPaket->id_user_ppk ?? $lockedPaket->permohonan?->id_user_ppk_awal ?? $defaultPpk?->id_user ?? $user->id_user;
                $createdMemoPpk = MemoBayar::create([
                    'id_user' => $ppkUserId,
                    'nomor_pembayaran' => $createdPembayaran->nomor_pembayaran,
                    'role_approver' => MemoBayar::ROLE_PPK,
                    'status_memo' => MemoBayar::STATUS_MENUNGGU,
                ]);

                $wadir = User::eligibleForPermissions(['pembayaran.memo_wadir2'], User::ROLE_WADIR_2)->first();
                $createdMemoWadir = MemoBayar::create([
                    'id_user' => $wadir?->id_user,
                    'nomor_pembayaran' => $createdPembayaran->nomor_pembayaran,
                    'role_approver' => MemoBayar::ROLE_WADIR_2,
                    'status_memo' => MemoBayar::STATUS_MENUNGGU,
                ]);

                AuditLog::catat(
                    $user->id_user,
                    'PENGAJUAN_BERKAS_PEMBAYARAN',
                    'pembayaran',
                    $createdPembayaran->nomor_pembayaran,
                    null,
                    'reviu_memo',
                    "PPBJ mengajukan berkas pembayaran {$createdPembayaran->nomor_pembayaran} (Kwitansi: {$nomorKwitansi}, Invoice: {$nomorInvoice}) termin {$createdPembayaran->tahap_termin} Rp ".number_format($createdPembayaran->nominal_pengajuan)
                );

                return [
                    'pembayaran' => $createdPembayaran,
                    'memo_ppk' => $createdMemoPpk,
                    'memo_wadir' => $createdMemoWadir,
                ];
            });
        } catch (ValidationException $exception) {
            foreach (array_filter([$penunjangPath, $uploadedKwitansiPath, $invoicePath]) as $uploadedPath) {
                if (Storage::disk('public')->exists($uploadedPath)) {
                    Storage::disk('public')->delete($uploadedPath);
                }
            }

            throw $exception;
        }

        $pembayaran = $hasil['pembayaran'];
        $this->notificationService->notifyPengajuanBayar($pembayaran, $hasil['memo_ppk'], $hasil['memo_wadir']);

        return redirect()->route('pembayaran.index')->with(
            'success',
            "Berkas pembayaran {$pembayaran->nomor_pembayaran} berhasil diajukan ke Wadir II dan PPK untuk persetujuan."
        );
    }

    /**
     * Memperbarui berkas tagihan yang sebelumnya ditolak tanpa mereset memo pihak yang sudah menyetujui.
     *
     * @param  Request  $request  Payload unggahan ulang berkas tagihan dan catatan perbaikan PPBJ.
     * @param  string  $nomorPembayaran  Nomor pembayaran sasaran perbaikan.
     * @param  User  $user  Petugas PPBJ pelaksana perbaikan.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah status tagihan kembali ke `reviu_memo`.
     *
     * Contoh pemanggilan:
     * `return $flowService->updateBerkasDitolak($request, $nomorPembayaran, Auth::user());`
     */
    public function updateBerkasDitolak(Request $request, string $nomorPembayaran, User $user): RedirectResponse
    {
        $pembayaran = Pembayaran::with(['paket', 'memoBayar'])->where('nomor_pembayaran', $nomorPembayaran)->firstOrFail();

        $validated = $request->validate([
            'nominal_pengajuan' => ['nullable', 'numeric', 'min:1'],
            'nomor_kwitansi' => ['nullable', 'string', 'max:100'],
            'nomor_invoice' => ['nullable', 'string', 'max:100'],
            'file_kwitansi' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'file_invoice' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'file_dokumen_penunjang' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'catatan_perbaikan_ppbj' => ['nullable', 'string'],
        ]);

        $nominalBaru = isset($validated['nominal_pengajuan'])
            ? round((float) $validated['nominal_pengajuan'], 2)
            : round((float) $pembayaran->nominal_pengajuan, 2);
        $nominalBerubah = abs($nominalBaru - round((float) $pembayaran->nominal_pengajuan, 2)) >= 0.005;

        if ($pembayaran->paket) {
            $sisaBatasRevisi = $this->resolveSisaBatasPembayaran($pembayaran->paket, $pembayaran->nomor_pembayaran);
            if ($nominalBaru > $sisaBatasRevisi) {
                throw ValidationException::withMessages([
                    'nominal_pengajuan' => 'Nominal pengajuan revisi tidak boleh melebihi sisa nilai kontrak perikatan (Rp '.number_format($sisaBatasRevisi, 0, ',', '.').').',
                ]);
            }
        }

        if ($request->hasFile('file_kwitansi')) {
            $pembayaran->file_kwitansi = $request->file('file_kwitansi')->store('kwitansi_pembayaran', 'public');
        }
        if ($request->hasFile('file_invoice')) {
            $pembayaran->file_invoice = $request->file('file_invoice')->store('invoice_pembayaran', 'public');
        }
        if ($request->hasFile('file_dokumen_penunjang')) {
            $pembayaran->file_dokumen_penunjang = $request->file('file_dokumen_penunjang')->store('penunjang', 'public');
        }

        if ($request->filled('nomor_kwitansi')) {
            $pembayaran->nomor_kwitansi = $validated['nomor_kwitansi'];
        }
        if ($request->filled('nomor_invoice')) {
            $pembayaran->nomor_invoice = $validated['nomor_invoice'];
        }

        $pembayaran->nominal_pengajuan = $nominalBaru;
        $pembayaran->status_pembayaran = 'reviu_memo';
        $pembayaran->catatan_reviu_akhir = 'Diperbaiki Unit Pengadaan: '.($validated['catatan_perbaikan_ppbj'] ?? 'Dokumen pembayaran dan bukti kontrak telah disesuaikan.');
        $pembayaran->save();

        // reset seluruh memo bila nominal tagihan berubah; bila nominal tetap sama, hanya reset memo yang ditolak agar ACC pihak lain tetap terjaga.
        foreach ($pembayaran->memoBayar as $memo) {
            if ($nominalBerubah || $memo->status_memo === 'ditolak') {
                $memo->status_memo = 'menunggu';
                $memo->tanggal_acc = null;
                $memo->catatan_memo = null;
                $memo->save();
            }
        }

        AuditLog::catat(
            $user->id_user,
            'PERBAIKAN_DOKUMEN_PEMBAYARAN',
            'pembayaran',
            $pembayaran->nomor_pembayaran,
            'ditolak',
            'reviu_memo',
            "Unit Pengadaan mengajukan ulang berkas pembayaran {$pembayaran->nomor_pembayaran} ke Wadir II / PPK."
        );

        $memoLevel1 = $pembayaran->memoBayar->where('role_approver', 'wadir_2')->first();
        $memoLevel2 = $pembayaran->memoBayar->where('role_approver', 'ppk')->first();
        $this->notificationService->notifyPengajuanBayar($pembayaran, $memoLevel1, $memoLevel2);

        return redirect()->route('pembayaran.index')->with(
            'success',
            "Berkas pembayaran {$pembayaran->nomor_pembayaran} berhasil diperbaiki dan diajukan ulang."
        );
    }

    /**
     * Memproses persetujuan atau penolakan memo bayar oleh Wadir II maupun PPK dengan kewajiban file memo fisik atau alasan tolak.
     *
     * @param  Request  $request  Payload `id_memo_bayar`, `status_memo`, `nomor_memo`, `file_memo`, dan `catatan_memo`.
     * @param  User  $user  Pengguna Wadir II atau PPK pemberi disposisi memo.
     * @return RedirectResponse Redirect ke `pembayaran.index` atau kembali dengan error validasi.
     *
     * Contoh pemanggilan:
     * `return $flowService->approveMemoBayar($request, Auth::user());`
     */
    public function approveMemoBayar(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'id_memo_bayar' => ['required', 'exists:memo_bayar,id'],
            'status_memo' => ['required', 'in:disetujui,ditolak'],
            'catatan_memo' => ['nullable', 'string'],
            'nomor_memo' => ['nullable', 'string', 'max:100'],
            'file_memo' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png,doc,docx', 'max:5120'],
        ]);

        $memo = MemoBayar::findOrFail($validated['id_memo_bayar']);

        if ($memo->role_approver === 'wadir_2' && ! $user->hasPermission('pembayaran.memo_wadir2')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk menyetujui memo Wakil Direktur II.');
        }

        if ($memo->role_approver === 'ppk' && ! $user->hasPermission('pembayaran.memo_ppk')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk menyetujui memo Pejabat Pembuat Komitmen.');
        }

        if ($memo->role_approver === 'ppk' && $user->hasPermission('pembayaran.memo_ppk') && $memo->id_user && (int) $memo->id_user !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda hanya berhak menyetujui memo pada paket yang ditugaskan kepada Anda.');
        }

        if ($validated['status_memo'] === 'disetujui' && ! $request->hasFile('file_memo') && empty($memo->file_memo)) {
            return back()->withErrors(['file_memo' => 'Wajib mengunggah berkas naskah memo persetujuan pembayaran (PDF/Gambar).'])->withInput();
        }

        if ($validated['status_memo'] === 'ditolak' && empty($validated['catatan_memo'])) {
            return back()->withErrors(['catatan_memo' => 'Wajib mencantumkan alasan/catatan penolakan dokumen pembayaran.'])->withInput();
        }

        $memo->status_memo = $validated['status_memo'];
        // mengosongkan catatan bila penyetuju memo tidak mengisi kolom catatan opsional agar tidak memicu indeks tak terdefinisi.
        $memo->catatan_memo = $validated['catatan_memo'] ?? null;
        if ($request->filled('nomor_memo')) {
            $memo->nomor_memo = $validated['nomor_memo'];
        } elseif ($validated['status_memo'] === 'disetujui' && empty($memo->nomor_memo)) {
            $memo->nomor_memo = 'MEMO-BAYAR-'.strtoupper($memo->role_approver).'/'.date('Ymd').'/'.rand(100, 999);
        }
        if ($request->hasFile('file_memo')) {
            $memo->file_memo = $request->file('file_memo')->store('memo_bayar', 'public');
        }
        $memo->tanggal_acc = ($validated['status_memo'] === 'disetujui') ? now() : null;
        $memo->save();

        $pembayaran = $memo->pembayaran;
        if ($validated['status_memo'] === 'ditolak' && $pembayaran) {
            $pembayaran->status_pembayaran = 'ditolak';
            $pembayaran->catatan_reviu_akhir = ($memo->role_approver === 'wadir_2' ? 'Catatan Wadir II: ' : 'Catatan PPK: ').($validated['catatan_memo'] ?? 'Dokumen pembayaran ditolak pada tahap disposisi memo bayar.');
            $pembayaran->save();
        }

        AuditLog::catat(
            $user->id_user,
            'DISPOSISI_MEMO_PEMBAYARAN',
            'memo_bayar',
            (string) $memo->id,
            null,
            $memo->status_memo,
            "Persetujuan memo pembayaran ({$memo->role_approver}) ditetapkan menjadi {$memo->status_memo}".($memo->nomor_memo ? " [{$memo->nomor_memo}]" : '')
        );

        $this->notificationService->notifyApproveMemoBayar($memo);

        return redirect()->route('pembayaran.index')->with(
            'success',
            'Memo persetujuan pembayaran ('.($memo->role_approver === 'wadir_2' ? 'Wadir II' : 'PPK').') berhasil '.($memo->status_memo === 'disetujui' ? 'disetujui' : 'ditolak').'.'
        );
    }

    /**
     * Menerbitkan Surat Perintah Pembayaran (SPP) setelah memastikan seluruh memo Wadir II dan PPK disetujui.
     *
     * @param  Request  $request  Payload `nomor_pembayaran`, berkas `file_spp`, legalitas vendor opsional, dan catatan akhir.
     * @param  User  $user  Petugas PPBJ penerbit SPP.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah status tagihan menjadi `perintah_bayar`.
     *
     * Contoh pemanggilan:
     * `return $flowService->terbitkanSpp($request, Auth::user());`
     */
    public function terbitkanSpp(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_pembayaran' => ['required', 'exists:pembayaran,nomor_pembayaran'],
            'catatan_reviu_akhir' => ['nullable', 'string'],
            'file_spp' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'file_legalitas_vendor' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ]);

        $pembayaran = Pembayaran::where('nomor_pembayaran', $validated['nomor_pembayaran'])->firstOrFail();

        $pendingCount = $pembayaran->memoBayar()->where('status_memo', '!=', 'disetujui')->count();
        if ($pendingCount > 0) {
            return back()->withErrors(['nomor_pembayaran' => 'Perintah pembayaran belum dapat diterbitkan karena memo bayar belum disetujui lengkap oleh PPK dan Wadir 2.']);
        }

        if ($request->hasFile('file_spp')) {
            $pembayaran->file_spp = $request->file('file_spp')->store('spp', 'public');
        }

        $vendor = $pembayaran->paket?->vendor ?? $pembayaran->paket?->kontrakSpk?->vendor;
        if ($vendor && $request->hasFile('file_legalitas_vendor')) {
            $vendor->file_dokumen_legalitas = $request->file('file_legalitas_vendor')->store('vendor_legalitas', 'public');
            $vendor->save();
        }

        $pembayaran->tanggal_perintah_bayar = now();
        $pembayaran->catatan_reviu_akhir = $validated['catatan_reviu_akhir'] ?? 'Dokumen pembayaran dan legalitas vendor lengkap dan sah';
        $pembayaran->status_pembayaran = 'perintah_bayar';
        $pembayaran->save();

        $paket = PaketPengadaan::find($pembayaran->nomor_paket);
        if ($paket) {
            $paket->status_paket = 'perintah_bayar';
            $paket->save();
        }

        AuditLog::catat(
            $user->id_user,
            'TERBITKAN_PERINTAH_BAYAR_SPP',
            'pembayaran',
            $pembayaran->nomor_pembayaran,
            'reviu_memo',
            'perintah_bayar',
            "PPBJ menerbitkan Surat Perintah Pembayaran (SPP) {$pembayaran->nomor_pembayaran} beserta Dokumen Pembayaran dan Legalitas Vendor ke Bagian Keuangan"
        );

        $this->notificationService->notifyTerbitkanSpp($pembayaran);

        return redirect()->route('pembayaran.index')->with(
            'success',
            "Perintah Bayar {$pembayaran->nomor_pembayaran} beserta kelengkapan berkas berhasil diteruskan ke Bagian Keuangan."
        );
    }

    /**
     * Mencatat transaksi pencairan dana SP2D oleh Bagian Keuangan sambil mencegah pencairan ganda pada tagihan lunas.
     *
     * @param  Request  $request  Payload nomor pembayaran, nomor transaksi bank unik, tanggal/nominal cair, bank, dan bukti transfer.
     * @param  User  $user  Petugas Keuangan pencair dana SP2D.
     * @return RedirectResponse Redirect ke `pembayaran.index` setelah siklus pengadaan ditandai selesai.
     *
     * Contoh pemanggilan:
     * `return $flowService->storePencairanSp2d($request, Auth::user());`
     */
    public function storePencairanSp2d(Request $request, User $user): RedirectResponse
    {
        if (empty($request->nomor_transaksi)) {
            $request->merge(['nomor_transaksi' => 'SP2D/'.date('Ymd').'/'.strtoupper(Str::random(6))]);
        }

        $validated = $request->validate([
            'nomor_pembayaran' => ['required', 'exists:pembayaran,nomor_pembayaran'],
            'nomor_transaksi' => ['required', 'string', 'max:100', 'unique:transaksi_pencairan,nomor_transaksi_bank'],
            'tanggal_cair' => ['required', 'date'],
            'nominal_cair' => ['required', 'numeric', 'min:1'],
            'bank_tujuan' => ['required', 'string'],
            'file_bukti_transfer' => ['required', DokumenUploadRule::pdfOrImage()],
            'keterangan_cair' => ['nullable', 'string'],
        ]);

        $pembayaran = Pembayaran::where('nomor_pembayaran', $validated['nomor_pembayaran'])->firstOrFail();

        $alreadyDisbursed = TransaksiPencairan::where('nomor_pembayaran', $pembayaran->nomor_pembayaran)->exists();
        if ($alreadyDisbursed || $pembayaran->status_pembayaran === Pembayaran::STATUS_LUNAS) {
            return back()->withErrors(['nomor_pembayaran' => 'Tagihan pembayaran ini sudah dicairkan sebelumnya dan berstatus Lunas.'])->withInput();
        }

        if ($pembayaran->status_pembayaran === Pembayaran::STATUS_DITOLAK) {
            return back()->withErrors(['nomor_pembayaran' => 'Tagihan pembayaran yang ditolak tidak dapat dicairkan sebelum diperbaiki dan diterbitkan Perintah Bayar.'])->withInput();
        }

        $nominalCair = round((float) $validated['nominal_cair'], 2);
        $nominalTagihan = round((float) $pembayaran->nominal_pengajuan, 2);

        // menolak pencairan SP2D melebihi nominal tagihan perintah bayar agar Keuangan tidak pernah melampaui pagu kontrak/MAK.
        if ($nominalCair > $nominalTagihan) {
            throw ValidationException::withMessages([
                'nominal_cair' => 'Jumlah dicairkan (Rp '.number_format($nominalCair, 0, ',', '.').') tidak boleh melebihi nominal tagihan perintah bayar (Rp '.number_format($nominalTagihan, 0, ',', '.').').',
            ]);
        }

        $filePath = $request->file('file_bukti_transfer')->store('transfer', 'public');

        try {
            // membungkus pencairan SP2D, penutupan status lunas/termin, dan pengembalian selisih efisiensi ke MAK dalam satu transaksi atomik.
            $hasil = DB::transaction(function () use ($validated, $user, $nominalCair, $filePath): array {
                $lockedPembayaran = Pembayaran::with(['paket.permohonan'])
                    ->where('nomor_pembayaran', $validated['nomor_pembayaran'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (
                    TransaksiPencairan::where('nomor_pembayaran', $lockedPembayaran->nomor_pembayaran)->exists()
                    || $lockedPembayaran->status_pembayaran === Pembayaran::STATUS_LUNAS
                ) {
                    throw ValidationException::withMessages([
                        'nomor_pembayaran' => 'Tagihan pembayaran ini sudah dicairkan sebelumnya dan berstatus Lunas.',
                    ]);
                }

                $tagihanTerkunci = round((float) $lockedPembayaran->nominal_pengajuan, 2);
                if ($nominalCair > $tagihanTerkunci) {
                    throw ValidationException::withMessages([
                        'nominal_cair' => 'Jumlah dicairkan (Rp '.number_format($nominalCair, 0, ',', '.').') tidak boleh melebihi nominal tagihan perintah bayar (Rp '.number_format($tagihanTerkunci, 0, ',', '.').').',
                    ]);
                }

                $createdTransaksi = TransaksiPencairan::create([
                    'nomor_transaksi_bank' => $validated['nomor_transaksi'],
                    'nomor_pembayaran' => $lockedPembayaran->nomor_pembayaran,
                    'id_user' => $user->id_user,
                    'tanggal_transfer' => $validated['tanggal_cair'],
                    'nominal_transfer' => $nominalCair,
                    'file_bukti_transfer' => $filePath,
                    'catatan_keuangan' => ($validated['keterangan_cair'] ?? '').' [Bank: '.$validated['bank_tujuan'].']',
                ]);

                // mengembalikan selisih pencairan ke sisa_pagu_mak apabila nominal cair SP2D lebih rendah dari nominal tagihan SPP.
                $selisihPencairan = max(0.0, round($tagihanTerkunci - $nominalCair, 2));
                $dikembalikanMak = 0.0;
                if ($selisihPencairan >= 0.005 && $lockedPembayaran->paket?->nomor_surat) {
                    $lockedPermohonan = PermohonanPengadaan::where('nomor_surat', $lockedPembayaran->paket->nomor_surat)
                        ->lockForUpdate()
                        ->first();
                    if ($lockedPermohonan) {
                        $dikembalikanMak = $this->syncAlokasiMakService->refundEfisiensiNominal(
                            $lockedPermohonan,
                            $selisihPencairan,
                            $user->id_user,
                            'EFISIENSI_PENCAIRAN_SP2D',
                            "Selisih pencairan SP2D {$createdTransaksi->nomor_transaksi_bank}"
                        );
                    }
                }

                $paketSegar = $lockedPembayaran->paket?->fresh();
                $siklusSelesai = $paketSegar && $paketSegar->status_paket === 'selesai';
                $infoSelisih = $dikembalikanMak > 0
                    ? ' Selisih Rp '.number_format($dikembalikanMak, 0, ',', '.').' dikembalikan ke sisa pos anggaran MAK.'
                    : '';

                AuditLog::catat(
                    $user->id_user,
                    $siklusSelesai ? 'PENCAIRAN_SP2D_SELESAI' : 'PENCAIRAN_SP2D_TERMIN',
                    'transaksi_pencairan',
                    $createdTransaksi->nomor_transaksi_bank,
                    'perintah_bayar',
                    'lunas',
                    "Keuangan mencairkan dana SP2D {$createdTransaksi->nomor_transaksi_bank} sebesar Rp ".number_format($createdTransaksi->nominal_transfer, 0, ',', '.').' dengan bukti transfer sah.'.($siklusSelesai ? ' Seluruh siklus pengadaan selesai.' : " Termin {$lockedPembayaran->tahap_termin} lunas; paket tetap terbuka untuk termin berikutnya.").$infoSelisih
                );

                return [
                    'transaksi' => $createdTransaksi,
                    'siklus_selesai' => $siklusSelesai,
                    'dikembalikan_mak' => $dikembalikanMak,
                    'tahap_termin' => $lockedPembayaran->tahap_termin,
                ];
            });
        } catch (ValidationException $exception) {
            if ($filePath && Storage::disk('public')->exists($filePath)) {
                Storage::disk('public')->delete($filePath);
            }

            throw $exception;
        }

        $transaksi = $hasil['transaksi'];
        $this->notificationService->notifyPencairanSp2d($transaksi);

        $infoSelisihFlash = $hasil['dikembalikan_mak'] > 0
            ? ' Selisih Rp '.number_format($hasil['dikembalikan_mak'], 0, ',', '.').' otomatis dikembalikan ke sisa pos anggaran MAK.'
            : '';

        if (! $hasil['siklus_selesai']) {
            return redirect()->route('pembayaran.index')->with(
                'success',
                "Pencairan dana termin {$hasil['tahap_termin']} nomor {$transaksi->nomor_transaksi_bank} berhasil diselesaikan. Paket tetap terbuka untuk pengajuan termin berikutnya.{$infoSelisihFlash}"
            );
        }

        return redirect()->route('pembayaran.index')->with(
            'success',
            "Pencairan dana nomor {$transaksi->nomor_transaksi_bank} berhasil diselesaikan. Seluruh tahap pengadaan kini selesai!{$infoSelisihFlash}"
        );
    }

    /**
     * Menghitung sisa batas nominal pembayaran yang masih dapat diajukan untuk sebuah paket pengadaan.
     *
     * @param  PaketPengadaan  $paket  Paket pengadaan beserta relasi dokumen perikatannya (bila ada).
     * @param  string|null  $excludeNomorPembayaran  Nomor pembayaran opsional yang dikecualikan saat merevisi berkas ditolak.
     * @return float Sisa batas nominal (nilai kontrak atau realisasi belanja dikurangi total termin aktif non-ditolak).
     *
     * Contoh pemanggilan:
     * `$sisaBatas = $this->resolveSisaBatasPembayaran($paket);`
     */
    private function resolveSisaBatasPembayaran(PaketPengadaan $paket, ?string $excludeNomorPembayaran = null): float
    {
        // memakai nilai kontrak sebagai acuan jalur >50jt, lalu fallback ke harga akhir atau HPS untuk Belanja Langsung <=50jt.
        $batasPaket = round((float) ($paket->kontrakSpk?->nilai_kontrak ?: ($paket->nominal_harga_akhir ?: ($paket->nilai_hps ?: 0))), 2);

        // mengurangi akumulasi termin aktif agar total pengajuan multi-termin tidak melebihi nilai perikatan paket.
        $sudahDiajukan = round((float) Pembayaran::where('nomor_paket', $paket->nomor_paket)
            ->where('status_pembayaran', '!=', Pembayaran::STATUS_DITOLAK)
            ->when($excludeNomorPembayaran !== null, fn ($q) => $q->where('nomor_pembayaran', '!=', $excludeNomorPembayaran))
            ->sum('nominal_pengajuan'), 2);

        return max(0.0, round($batasPaket - $sudahDiajukan, 2));
    }
}
