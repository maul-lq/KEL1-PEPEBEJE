<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani penyimpanan paket pengadaan baru dan pembaruan dokumen paket hasil perbaikan beserta sinkronisasi selisih HPS terhadap saldo MAK.
 */

namespace App\Services\Paket;

use App\Models\AuditLog;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\Verifikasi\SyncAlokasiMakService;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Layanan Penyimpanan & Perbaikan Paket Pengadaan
 *
 * Mengisolasi validasi pembuatan/pembaruan paket, sinkronisasi kenaikan/penurunan HPS terhadap `sisa_pagu_mak`
 * dan `AlokasiMAK`, pemetaan platform pengadaan, penentuan jalur routing, serta penugasan PP/PPK.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — layanan pengirim alert penugasan paket.
 * Nilai kembali         : `RedirectResponse` ke daftar paket atau kembali dengan pesan validasi kesalahan.
 *
 * Contoh pemanggilan:
 * `return app(StoreAndUpdatePaketService::class)->storePaket($request, $user);`
 */
class StoreAndUpdatePaketService
{
    /**
     * Mengikat layanan notifikasi PBJ untuk setiap registrasi maupun perbaikan dokumen paket.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(StoreAndUpdatePaketService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public ?SyncAlokasiMakService $syncAlokasiMakService = null
    ) {
        $this->syncAlokasiMakService ??= app(SyncAlokasiMakService::class);
    }

    /**
     * Menyimpan paket pengadaan baru, menyinkronkan selisih HPS ke MAK, dan menetapkan jalur serta pejabat pelaksana.
     *
     * @param  Request  $request  Payload formulir pembuatan paket pengadaan baru.
     * @param  User  $user  Petugas PPBJ pembuat paket.
     * @return RedirectResponse Redirect ke `paket.index` atau kembali dengan error saldo MAK/PPK.
     *
     * Contoh pemanggilan:
     * `return $service->storePaket($request, Auth::user());`
     */
    public function storePaket(Request $request, User $user): RedirectResponse
    {
        // menyelaraskan alias nomor_paket ke kode_paket agar pengiriman form maupun klien uji tetap tervalidasi seragam.
        if (! $request->filled('kode_paket') && $request->filled('nomor_paket')) {
            $request->merge(['kode_paket' => $request->input('nomor_paket')]);
        }

        $validated = $request->validate([
            'kode_paket' => ['required', 'string', 'max:100', 'unique:paket_pengadaan,nomor_paket'],
            'nama_paket' => ['required', 'string', 'max:255'],
            'nomor_surat' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'jenis_pengadaan' => ['required', 'string'],
            'metode_pengadaan' => ['required', 'string'],
            'nilai_hps' => ['required', 'numeric', 'min:1'],
            'nominal_harga_akhir' => ['nullable', 'numeric', 'min:0', 'lte:nilai_hps'],
            'nama_vendor' => ['nullable', 'string', 'max:255'],
            'id_vendor' => ['nullable'],
            'nomor_memo_ppbj' => ['nullable', 'string', 'max:100'],
            'id_user_ppk' => ['nullable', 'exists:users,id_user'],
            'id_user_pp' => ['nullable', 'exists:users,id_user'],
            'file_dokumen_pengadaan' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ], [
            'nominal_harga_akhir.lte' => 'Nominal Harga Akhir tidak boleh melebihi Perkiraan Harga (HPS) paket.',
        ], [
            'kode_paket' => 'nomor paket',
            'nilai_hps' => 'nilai hps',
        ]);

        $hps = round((float) $validated['nilai_hps'], 2);
        $jalur = PaketPengadaan::tentukanRouting($hps);
        $permohonanAwal = PermohonanPengadaan::findOrFail($validated['nomor_surat']);

        // memastikan usulan sudah disetujui dan belum pernah dibuatkan paket sebelum menyentuh saldo MAK.
        if (! in_array($permohonanAwal->status_permohonan, [
            PermohonanPengadaan::STATUS_DISETUJUI,
            PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
        ], true)) {
            return back()->withErrors([
                'nomor_surat' => 'Hanya usulan permohonan berstatus Disetujui yang dapat didaftarkan menjadi paket pengadaan.',
            ])->withInput();
        }

        if (PaketPengadaan::where('nomor_surat', $permohonanAwal->nomor_surat)->exists()) {
            return back()->withErrors([
                'nomor_surat' => "Usulan {$permohonanAwal->nomor_surat} sudah memiliki paket pengadaan terdaftar.",
            ])->withInput();
        }

        $inheritedPpk = $validated['id_user_ppk'] ?? $permohonanAwal->id_user_ppk_awal;
        if ($jalur === PaketPengadaan::ROUTING_PPK && empty($inheritedPpk)) {
            return back()->withErrors(['id_user_ppk' => 'Perkiraan Harga di atas Rp 200 Juta wajib menugaskan salah satu akun PPK aktif.'])->withInput();
        }

        $nomorMemoPpbj = ($jalur === PaketPengadaan::ROUTING_PPK)
            ? null
            : ($validated['nomor_memo_ppbj'] ?? ('MEMO-PPBJ/'.date('Y').'/'.rand(100, 999)));

        $idUserPp = null;
        $idUserPpk = null;

        if ($jalur === PaketPengadaan::ROUTING_LANGSUNG) {
            $metodePengadaan = PaketPengadaan::METODE_BELANJA_LANGSUNG;
            $idUserPpk = $inheritedPpk ?? User::eligibleForPpk()->first()?->id_user;
        } elseif ($jalur === PaketPengadaan::ROUTING_PP) {
            $idUserPp = $validated['id_user_pp'] ?? User::eligibleForPermissions(['reviu.pp'], User::ROLE_PP)->first()?->id_user;
            $idUserPpk = $inheritedPpk ?? User::eligibleForPpk()->first()?->id_user;
            $metodePengadaan = $validated['metode_pengadaan'];
        } else {
            $idUserPpk = $inheritedPpk;
            $metodePengadaan = $validated['metode_pengadaan'];
        }

        $platform = $this->resolvePlatform($metodePengadaan);
        $hargaAkhir = isset($validated['nominal_harga_akhir']) ? round((float) $validated['nominal_harga_akhir'], 2) : null;

        // jalur 50-200jt masuk ke antrean reviu dokumen PP; jalur lainnya langsung ke antrean persetujuan dokumen PPK.
        $statusAwal = ($jalur === PaketPengadaan::ROUTING_PP)
            ? PaketPengadaan::STATUS_REVIU_DOKUMEN
            : PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK;

        $dokumenPengadaanPath = null;

        try {
            // membungkus validasi ulang status/duplikasi, sinkronisasi MAK, pembuatan vendor, dan registrasi paket dalam satu transaksi atomik.
            $paket = DB::transaction(function () use (
                $request,
                $validated,
                $user,
                $hps,
                $jalur,
                $metodePengadaan,
                $platform,
                $hargaAkhir,
                $nomorMemoPpbj,
                $idUserPpk,
                $idUserPp,
                $statusAwal,
                &$dokumenPengadaanPath
            ): PaketPengadaan {
                $lockedPermohonan = PermohonanPengadaan::where('nomor_surat', $validated['nomor_surat'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($lockedPermohonan->status_permohonan, [
                    PermohonanPengadaan::STATUS_DISETUJUI,
                    PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
                ], true)) {
                    throw new DomainException('Hanya usulan permohonan berstatus Disetujui yang dapat didaftarkan menjadi paket pengadaan.');
                }

                if (PaketPengadaan::where('nomor_surat', $lockedPermohonan->nomor_surat)->exists()) {
                    throw new DomainException("Usulan {$lockedPermohonan->nomor_surat} sudah memiliki paket pengadaan terdaftar.");
                }

                $this->syncAlokasiMakService->adjustExistingAllocation(
                    $lockedPermohonan,
                    $hps,
                    $user->id_user,
                    'PENYESUAIAN_MAK_REGISTRASI_PAKET',
                    "Registrasi paket {$validated['kode_paket']}",
                    true
                );

                $lockedPermohonan->estimasi_total_pagu = $hps;
                $lockedPermohonan->save();

                $idVendor = $validated['id_vendor'] ?? null;
                if (! empty($validated['nama_vendor'])) {
                    $v = Vendor::firstOrCreate(['nama_vendor' => trim($validated['nama_vendor'])]);
                    $idVendor = $v->id;
                }

                $dokumenPengadaanPath = $this->simpanBerkasDokumenPaket($request->file('file_dokumen_pengadaan'));

                $createdPaket = PaketPengadaan::create([
                    'kode_paket' => $validated['kode_paket'],
                    'nomor_paket' => $validated['kode_paket'],
                    'nama_paket' => $validated['nama_paket'],
                    'nomor_surat' => $validated['nomor_surat'],
                    'jenis_pengadaan' => Str::lower(str_replace(' ', '_', $validated['jenis_pengadaan'])),
                    'platform_pengadaan' => $platform,
                    'mekanisme_pengadaan' => $metodePengadaan,
                    'metode_pengadaan' => $metodePengadaan,
                    'nilai_hps' => $hps,
                    'nominal_harga_akhir' => $hargaAkhir,
                    'file_dokumen_pengadaan' => $dokumenPengadaanPath,
                    'id_vendor' => $idVendor,
                    'jalur_routing' => $jalur,
                    'nomor_memo_ppbj' => $nomorMemoPpbj,
                    'id_user_ppbj' => $user->id_user,
                    'id_user_ppk' => $idUserPpk,
                    'id_user_pp' => $idUserPp,
                    'tanggal_registrasi_paket' => now(),
                    'status_paket' => $statusAwal,
                ]);

                AuditLog::catat(
                    $user->id_user,
                    'REGISTRASI_PAKET',
                    'paket_pengadaan',
                    $createdPaket->kode_paket,
                    null,
                    'terdaftar',
                    "PPBJ mendaftarkan paket {$createdPaket->kode_paket} metode {$metodePengadaan} HPS Rp ".number_format($hps)." jalur routing {$jalur}"
                );

                return $createdPaket;
            });
        } catch (DomainException $exception) {
            if ($dokumenPengadaanPath && Storage::disk('public')->exists($dokumenPengadaanPath)) {
                Storage::disk('public')->delete($dokumenPengadaanPath);
            }

            return back()->withErrors([
                'nilai_hps' => $exception->getMessage(),
            ])->withInput();
        }

        $this->notificationService->notifyPendaftaranPaket($paket);

        return redirect()->route('paket.index')->with(
            'success',
            "Paket pengadaan {$paket->kode_paket} berhasil diterbitkan dengan metode {$metodePengadaan}."
        );
    }

    /**
     * Memperbarui dokumen paket hasil perbaikan PPBJ, menyelaraskan selisih HPS ke MAK, dan mengembalikan ke alur reviu PP/PPK.
     *
     * @param  Request  $request  Payload perubahan nama, metode, HPS > 0, vendor, dan penugasan pejabat pelaksana.
     * @param  string  $nomorPaket  Nomor paket target pembaruan.
     * @param  User  $user  Petugas PPBJ pelaksana perbaikan.
     * @return RedirectResponse Redirect ke `paket.index` atau kembali dengan error sisa saldo MAK.
     *
     * Contoh pemanggilan:
     * `return $service->updatePaket($request, $id, Auth::user());`
     */
    public function updatePaket(Request $request, string $nomorPaket, User $user): RedirectResponse
    {
        $paket = PaketPengadaan::with(['permohonan.anggaranMak', 'reviuDokumen'])->where('nomor_paket', $nomorPaket)->firstOrFail();

        // menolak perubahan paket apabila sudah berkontrak, sudah selesai Belanja Langsung, sudah ada BAST, sudah ditagihkan, atau selesai.
        if ($this->isPaketLockedForEditing($paket)) {
            return back()->withErrors([
                'nilai_hps' => 'Paket pengadaan ini sudah memasuki tahap perikatan, belanja langsung, serah terima, atau pembayaran sehingga tidak dapat diubah.',
            ])->withInput();
        }

        $validated = $request->validate([
            'nama_paket' => ['required', 'string', 'max:255'],
            'jenis_pengadaan' => ['required', 'string'],
            'metode_pengadaan' => ['required', 'string'],
            'nilai_hps' => ['required', 'numeric', 'min:1'],
            'nominal_harga_akhir' => ['nullable', 'numeric', 'min:0', 'lte:nilai_hps'],
            'nama_vendor' => ['nullable', 'string', 'max:255'],
            'id_vendor' => ['nullable'],
            'id_user_ppk' => ['nullable', 'exists:users,id_user'],
            'id_user_pp' => ['nullable', 'exists:users,id_user'],
            'catatan_perbaikan_ppbj' => ['nullable', 'string'],
            'file_dokumen_pengadaan' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ], [
            'nominal_harga_akhir.lte' => 'Nominal Harga Akhir tidak boleh melebihi Perkiraan Harga (HPS) paket.',
        ], [
            'nilai_hps' => 'nilai hps',
        ]);

        $hps = round((float) $validated['nilai_hps'], 2);
        $jalur = PaketPengadaan::tentukanRouting($hps);
        $idUserPpk = $validated['id_user_ppk'] ?? $paket->id_user_ppk ?? $paket->permohonan?->id_user_ppk_awal;

        if ($jalur === PaketPengadaan::ROUTING_PPK && empty($idUserPpk)) {
            return back()->withErrors(['id_user_ppk' => 'Perkiraan Harga di atas Rp 200 Juta wajib menugaskan salah satu akun PPK aktif.'])->withInput();
        }

        $idUserPp = ($jalur === PaketPengadaan::ROUTING_PP)
            ? ($validated['id_user_pp'] ?? $paket->id_user_pp ?? User::eligibleForPermissions(['reviu.pp'], User::ROLE_PP)->first()?->id_user)
            : null;

        $metodePengadaan = ($jalur === PaketPengadaan::ROUTING_LANGSUNG)
            ? PaketPengadaan::METODE_BELANJA_LANGSUNG
            : $validated['metode_pengadaan'];

        $platform = $this->resolvePlatform($metodePengadaan);

        // jalur 50-200jt kembali ke reviu dokumen PP; jalur Belanja Langsung & Tender kembali ke persetujuan dokumen PPK.
        $statusBaru = ($jalur === PaketPengadaan::ROUTING_PP)
            ? PaketPengadaan::STATUS_REVIU_DOKUMEN
            : PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK;

        $dokumenPengadaanBaru = null;

        try {
            // membungkus validasi ulang kunci paket, sinkronisasi MAK, dan pembaruan dokumen paket dalam satu transaksi atomik.
            $paket = DB::transaction(function () use (
                $request,
                $nomorPaket,
                $validated,
                $user,
                $hps,
                $jalur,
                $idUserPpk,
                $idUserPp,
                $metodePengadaan,
                $platform,
                $statusBaru,
                &$dokumenPengadaanBaru
            ): PaketPengadaan {
                $lockedPaket = PaketPengadaan::with(['reviuDokumen'])
                    ->where('nomor_paket', $nomorPaket)
                    ->lockForUpdate()
                    ->firstOrFail();

                if ($this->isPaketLockedForEditing($lockedPaket)) {
                    throw new DomainException('Paket pengadaan ini sudah memasuki tahap perikatan, belanja langsung, serah terima, atau pembayaran sehingga tidak dapat diubah.');
                }

                $lockedPermohonan = $lockedPaket->nomor_surat
                    ? PermohonanPengadaan::where('nomor_surat', $lockedPaket->nomor_surat)->lockForUpdate()->first()
                    : null;

                if ($lockedPermohonan) {
                    $this->syncAlokasiMakService->adjustExistingAllocation(
                        $lockedPermohonan,
                        $hps,
                        $user->id_user,
                        'PENYESUAIAN_MAK_PERBAIKAN_PAKET',
                        "Perbaikan dokumen paket {$lockedPaket->nomor_paket}",
                        true
                    );
                    $lockedPermohonan->estimasi_total_pagu = $hps;
                    $lockedPermohonan->save();
                }

                $idVendor = $validated['id_vendor'] ?? $lockedPaket->id_vendor;
                if (! empty($validated['nama_vendor'])) {
                    $v = Vendor::firstOrCreate(['nama_vendor' => trim($validated['nama_vendor'])]);
                    $idVendor = $v->id;
                }

                $dokumenPengadaanBaru = $this->simpanBerkasDokumenPaket($request->file('file_dokumen_pengadaan'));
                $hargaAkhir = isset($validated['nominal_harga_akhir'])
                    ? round((float) $validated['nominal_harga_akhir'], 2)
                    : null;

                $lockedPaket->update([
                    'nama_paket' => $validated['nama_paket'],
                    'jenis_pengadaan' => Str::lower(str_replace(' ', '_', $validated['jenis_pengadaan'])),
                    'platform_pengadaan' => $platform,
                    'mekanisme_pengadaan' => $metodePengadaan,
                    'metode_pengadaan' => $metodePengadaan,
                    'nilai_hps' => $hps,
                    'nominal_harga_akhir' => $hargaAkhir,
                    'nomor_memo_ppbj' => ($jalur === PaketPengadaan::ROUTING_PPK) ? null : $lockedPaket->nomor_memo_ppbj,
                    'file_dokumen_pengadaan' => $dokumenPengadaanBaru ?? $lockedPaket->file_dokumen_pengadaan,
                    'id_vendor' => $idVendor,
                    'jalur_routing' => $jalur,
                    'id_user_ppk' => $idUserPpk,
                    'id_user_pp' => $idUserPp,
                    'status_paket' => $statusBaru,
                ]);

                $putaranBerikut = $lockedPaket->putaranReviuAktif();

                AuditLog::catat(
                    $user->id_user,
                    'PERBAIKAN_DOKUMEN_PENGADAAN',
                    'paket_pengadaan',
                    $lockedPaket->nomor_paket,
                    'perlu_perbaikan',
                    $statusBaru,
                    "Unit Pengadaan memperbaiki dokumen paket (Putaran ke-{$putaranBerikut}) dengan Perkiraan Harga Rp ".number_format($hps).': '.($validated['catatan_perbaikan_ppbj'] ?? 'Dokumen telah diperbaiki')
                );

                return $lockedPaket;
            });
        } catch (DomainException $exception) {
            if ($dokumenPengadaanBaru && Storage::disk('public')->exists($dokumenPengadaanBaru)) {
                Storage::disk('public')->delete($dokumenPengadaanBaru);
            }

            return back()->withErrors([
                'nilai_hps' => $exception->getMessage(),
            ])->withInput();
        }

        $putaranBerikut = $paket->putaranReviuAktif();
        $this->notificationService->notifyPendaftaranPaket($paket);

        return redirect()->route('paket.index')->with(
            'success',
            "Dokumen paket {$paket->nomor_paket} berhasil diperbaiki dan diteruskan kembali ke penelaah terkait (Putaran ke-{$putaranBerikut})."
        );
    }

    /**
     * Memeriksa apakah paket sudah melewati batas aman penyuntingan (memiliki SPK, kwitansi Belanja Langsung, BAST, pembayaran, atau selesai).
     *
     * @param  PaketPengadaan  $paket  Entitas paket yang diperiksa.
     * @return bool True bila paket sudah terkunci dari perubahan HPS/dokumen.
     *
     * Contoh pemanggilan:
     * `if ($this->isPaketLockedForEditing($paket)) { ... }`
     */
    private function isPaketLockedForEditing(PaketPengadaan $paket): bool
    {
        return $paket->kontrakSpk()->exists()
            || $paket->status_paket === PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI
            || $paket->status_paket === 'selesai'
            || ! empty($paket->nomor_kwitansi_belanja)
            || $paket->penerimaanBarang()->exists()
            || $paket->pembayaran()->exists();
    }

    /**
     * Menyimpan berkas unggahan dokumen pengadaan ke disk publik bila pengguna melampirkan file baru.
     *
     * @param  UploadedFile|null  $file  Berkas PDF atau gambar dokumen pengadaan.
     * @return string|null Path relatif di disk `public` atau null jika tidak ada unggahan baru.
     *
     * Contoh pemanggilan:
     * `$path = $this->simpanBerkasDokumenPaket($request->file('file_dokumen_pengadaan'));`
     */
    private function simpanBerkasDokumenPaket(?UploadedFile $file): ?string
    {
        if (! $file) {
            return null;
        }

        return $file->store('dokumen_pengadaan', 'public');
    }

    /**
     * Memetakan slug atau label metode pengadaan ke nama platform pelaksanaan resmi (`SPSE`, `Inaproc / E-Katalog`, `Belanja Langsung`).
     *
     * @param  string  $metodePengadaan  Metode pengadaan terpilih.
     * @return string Nama platform pengadaan.
     *
     * Contoh pemanggilan:
     * `$platform = $this->resolvePlatform('Tender');`
     */
    private function resolvePlatform(string $metodePengadaan): string
    {
        return match ($metodePengadaan) {
            PaketPengadaan::METODE_E_KATALOG, PaketPengadaan::METODE_NON_TENDER, 'Non-Tender Inaproc', 'E-Purchasing', 'Surat Pesanan' => 'Inaproc / E-Katalog',
            PaketPengadaan::METODE_SPSE, PaketPengadaan::METODE_TENDER, 'Tender SPSE', 'Tender', 'Seleksi' => 'SPSE',
            'Penunjukan Langsung' => 'Non-Tender',
            PaketPengadaan::METODE_BELANJA_LANGSUNG, 'Pengadaan Langsung' => 'Belanja Langsung',
            default => 'SPSE/Inaproc',
        };
    }
}
