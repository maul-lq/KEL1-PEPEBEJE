<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani penyimpanan paket pengadaan baru dan pembaruan dokumen paket hasil perbaikan beserta sinkronisasi selisih HPS terhadap saldo MAK.
 */

namespace App\Services\Paket;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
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
        public PengadaanNotificationService $notificationService
    ) {}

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
            'nominal_harga_perkiraan' => ['nullable', 'numeric', 'min:0'],
            'nominal_harga_akhir' => ['nullable', 'numeric', 'min:0'],
            'nama_vendor' => ['nullable', 'string', 'max:255'],
            'id_vendor' => ['nullable'],
            'nomor_memo_ppbj' => ['nullable', 'string', 'max:100'],
            'id_user_ppk' => ['nullable', 'exists:users,id_user'],
            'id_user_pp' => ['nullable', 'exists:users,id_user'],
            'file_dokumen_pengadaan' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ], [], [
            'kode_paket' => 'nomor paket',
            'nilai_hps' => 'nilai hps',
        ]);

        $permohonan = PermohonanPengadaan::with('anggaranMak')->findOrFail($validated['nomor_surat']);
        $hps = (float) $validated['nilai_hps'];
        $paguAwal = (float) ($permohonan->estimasi_total_pagu ?? 0);
        $selisih = $hps - $paguAwal;
        $mak = $permohonan->kode_mak ? AnggaranMAK::find($permohonan->kode_mak) : null;

        // menyinkronkan sisa pagu MAK terhadap selisih HPS pada permohonan asal.
        if ($mak) {
            if ($selisih > 0) {
                if ((float) $mak->sisa_pagu_mak < $selisih) {
                    return back()->withErrors([
                        'nilai_hps' => 'Perkiraan Harga (Rp '.number_format($hps, 0, ',', '.').') melebihi anggaran awal permohonan (Rp '.number_format($paguAwal, 0, ',', '.').') dan sisa pos anggaran '.$mak->kode_mak.' tidak mencukupi (tersisa Rp '.number_format($mak->sisa_pagu_mak, 0, ',', '.').').',
                    ])->withInput();
                }
                $mak->sisa_pagu_mak = max(0, (float) $mak->sisa_pagu_mak - $selisih);
                $mak->save();
            } elseif ($selisih < 0) {
                $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + abs($selisih);
                $mak->save();
            }

            $alokasi = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
                ->where('kode_mak', $mak->kode_mak)
                ->first();
            if ($alokasi) {
                $alokasi->nominal_alokasi = $hps;
                $alokasi->save();
            }
        }

        $permohonan->estimasi_total_pagu = $hps;
        $permohonan->save();

        $jalur = PaketPengadaan::tentukanRouting($hps);
        $inheritedPpk = $validated['id_user_ppk'] ?? $permohonan->id_user_ppk_awal;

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
        $hargaPerkiraan = isset($validated['nominal_harga_perkiraan']) ? (float) $validated['nominal_harga_perkiraan'] : $hps;
        $hargaAkhir = isset($validated['nominal_harga_akhir']) ? (float) $validated['nominal_harga_akhir'] : null;

        $idVendor = $validated['id_vendor'] ?? null;
        if (! empty($validated['nama_vendor'])) {
            $v = Vendor::firstOrCreate(['nama_vendor' => trim($validated['nama_vendor'])]);
            $idVendor = $v->id;
        }

        // jalur 50-200jt masuk ke antrean reviu dokumen PP; jalur lainnya langsung ke antrean persetujuan dokumen PPK.
        $statusAwal = ($jalur === PaketPengadaan::ROUTING_PP)
            ? PaketPengadaan::STATUS_REVIU_DOKUMEN
            : PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK;

        $dokumenPengadaanPath = $this->simpanBerkasDokumenPaket($request->file('file_dokumen_pengadaan'));

        $paket = PaketPengadaan::create([
            'kode_paket' => $validated['kode_paket'],
            'nomor_paket' => $validated['kode_paket'],
            'nama_paket' => $validated['nama_paket'],
            'nomor_surat' => $validated['nomor_surat'],
            'jenis_pengadaan' => Str::lower(str_replace(' ', '_', $validated['jenis_pengadaan'])),
            'platform_pengadaan' => $platform,
            'mekanisme_pengadaan' => $metodePengadaan,
            'metode_pengadaan' => $metodePengadaan,
            'nilai_hps' => $hps,
            'alokasi_pagu_paket' => $hps,
            'nominal_harga_perkiraan' => $hargaPerkiraan,
            'nominal_harga_akhir' => $hargaAkhir,
            'nilai_hasil_negosiasi' => $hargaAkhir,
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
            $paket->kode_paket,
            null,
            'terdaftar',
            "PPBJ mendaftarkan paket {$paket->kode_paket} metode {$metodePengadaan} HPS Rp ".number_format($hps)." jalur routing {$jalur}"
        );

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

        // menolak perubahan paket apabila alokasi MAK sudah dikunci permanen setelah dokumen kontrak terbit.
        if (
            ! empty($paket->nomor_surat)
            && AlokasiMAK::where('nomor_surat', $paket->nomor_surat)->where('is_locked', true)->exists()
        ) {
            return back()->withErrors([
                'nilai_hps' => 'Alokasi pos anggaran paket ini telah dikunci permanen setelah dokumen kontrak terbit sehingga tidak dapat diubah.',
            ])->withInput();
        }

        $validated = $request->validate([
            'nama_paket' => ['required', 'string', 'max:255'],
            'jenis_pengadaan' => ['required', 'string'],
            'metode_pengadaan' => ['required', 'string'],
            'nilai_hps' => ['required', 'numeric', 'min:1'],
            'nominal_harga_perkiraan' => ['nullable', 'numeric', 'min:0'],
            'nominal_harga_akhir' => ['nullable', 'numeric', 'min:0'],
            'nama_vendor' => ['nullable', 'string', 'max:255'],
            'id_vendor' => ['nullable'],
            'id_user_ppk' => ['nullable', 'exists:users,id_user'],
            'id_user_pp' => ['nullable', 'exists:users,id_user'],
            'catatan_perbaikan_ppbj' => ['nullable', 'string'],
            'file_dokumen_pengadaan' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ], [], [
            'nilai_hps' => 'nilai hps',
        ]);

        $hps = (float) $validated['nilai_hps'];
        $hpsLama = (float) $paket->nilai_hps;
        $selisih = $hps - $hpsLama;
        $mak = $paket->permohonan?->kode_mak ? AnggaranMAK::find($paket->permohonan->kode_mak) : null;

        if ($mak && $selisih != 0) {
            if ($selisih > 0) {
                if ((float) $mak->sisa_pagu_mak < $selisih) {
                    return back()->withErrors([
                        'nilai_hps' => 'Penyesuaian Perkiraan Harga melebihi sisa pos anggaran '.$mak->kode_mak.' yang tersedia (tersisa Rp '.number_format($mak->sisa_pagu_mak, 0, ',', '.').').',
                    ])->withInput();
                }
                $mak->sisa_pagu_mak = max(0, (float) $mak->sisa_pagu_mak - $selisih);
                $mak->save();
            } else {
                $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + abs($selisih);
                $mak->save();
            }

            if ($paket->nomor_surat) {
                $alokasi = AlokasiMAK::where('nomor_surat', $paket->nomor_surat)
                    ->where('kode_mak', $mak->kode_mak)
                    ->first();
                if ($alokasi) {
                    $alokasi->nominal_alokasi = $hps;
                    $alokasi->save();
                }
            }
        }

        $jalur = PaketPengadaan::tentukanRouting($hps);

        $idVendor = $validated['id_vendor'] ?? $paket->id_vendor;
        if (! empty($validated['nama_vendor'])) {
            $v = Vendor::firstOrCreate(['nama_vendor' => trim($validated['nama_vendor'])]);
            $idVendor = $v->id;
        }

        $idUserPpk = $validated['id_user_ppk'] ?? $paket->id_user_ppk;
        $idUserPp = ($jalur === PaketPengadaan::ROUTING_PP)
            ? ($validated['id_user_pp'] ?? $paket->id_user_pp ?? User::withRole(User::ROLE_PP)->where('status_aktif', true)->first()?->id_user)
            : null;

        $platform = $this->resolvePlatform($validated['metode_pengadaan']);

        // jalur 50-200jt kembali ke reviu dokumen PP; jalur Belanja Langsung & Tender kembali ke persetujuan dokumen PPK.
        $statusBaru = ($jalur === PaketPengadaan::ROUTING_PP)
            ? PaketPengadaan::STATUS_REVIU_DOKUMEN
            : PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK;

        $dokumenPengadaanBaru = $this->simpanBerkasDokumenPaket($request->file('file_dokumen_pengadaan'));

        $paket->update([
            'nama_paket' => $validated['nama_paket'],
            'jenis_pengadaan' => Str::lower(str_replace(' ', '_', $validated['jenis_pengadaan'])),
            'platform_pengadaan' => $platform,
            'mekanisme_pengadaan' => $validated['metode_pengadaan'],
            'metode_pengadaan' => $validated['metode_pengadaan'],
            'nilai_hps' => $hps,
            'alokasi_pagu_paket' => $hps,
            'nominal_harga_perkiraan' => $validated['nominal_harga_perkiraan'] ?? $hps,
            'nominal_harga_akhir' => $validated['nominal_harga_akhir'] ?? null,
            'file_dokumen_pengadaan' => $dokumenPengadaanBaru ?? $paket->file_dokumen_pengadaan,
            'id_vendor' => $idVendor,
            'jalur_routing' => $jalur,
            'id_user_ppk' => $idUserPpk,
            'id_user_pp' => $idUserPp,
            'status_paket' => $statusBaru,
        ]);

        if ($paket->permohonan) {
            $paket->permohonan->estimasi_total_pagu = $hps;
            $paket->permohonan->save();
        }

        $putaranBerikut = $paket->putaranReviuAktif();

        AuditLog::catat(
            $user->id_user,
            'PERBAIKAN_DOKUMEN_PENGADAAN',
            'paket_pengadaan',
            $paket->nomor_paket,
            'perlu_perbaikan',
            $statusBaru,
            "Unit Pengadaan memperbaiki dokumen paket (Putaran ke-{$putaranBerikut}) dengan Perkiraan Harga Rp ".number_format($hps).': '.($validated['catatan_perbaikan_ppbj'] ?? 'Dokumen telah diperbaiki')
        );

        $this->notificationService->notifyPendaftaranPaket($paket);

        return redirect()->route('paket.index')->with(
            'success',
            "Dokumen paket {$paket->nomor_paket} berhasil diperbaiki dan diteruskan kembali ke penelaah terkait (Putaran ke-{$putaranBerikut})."
        );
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
