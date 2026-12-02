<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani penyimpanan pemeriksaan fisik barang (`penerimaan.bast_create`) serta pengesahan tanda tangan digital BAST (`penerimaan.bast_sign`).
 */

namespace App\Services\Penerimaan;

use App\Models\AuditLog;
use App\Models\DokumentasiPenerimaanBarang;
use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;
use App\Models\User;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\PengadaanRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

/**
 * Layanan Pemrosesan Pemeriksaan Fisik & Pengesahan BAST (ProcessPenerimaanBastService)
 *
 * Memisahkan wewenang pemeriksaan fisik/dokumentasi foto (`penerimaan.bast_create`) dari pengesahan tanda tangan
 * digital BAST (`penerimaan.bast_sign`), namun tetap mendukung proses 1 langkah langsung apabila pengguna memegang
 * kedua izin sekaligus (seperti peran Unit Perlengkapan bawaan).
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — pengirim notifikasi terbit BAST.
 * Nilai kembali         : `RedirectResponse` ke `penerimaan.index`.
 *
 * Contoh pemanggilan:
 * `return app(ProcessPenerimaanBastService::class)->storeInspeksiOrBast($request, Auth::user());`
 */
class ProcessPenerimaanBastService
{
    /**
     * Mengikat layanan notifikasi pengadaan untuk mengabari Unit Pengadaan dan pemohon saat BAST disahkan.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(ProcessPenerimaanBastService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Menyimpan hasil pemeriksaan fisik barang, unggahan foto, dan jenis belanja; serta langsung mengesahkan BAST bila pengguna juga memiliki `penerimaan.bast_sign`.
     *
     * @param  Request  $request  Payload paket/SPK, nomor BAST, tanggal terima, kondisi, kategori belanja, dan foto barang.
     * @param  User  $user  Petugas pemegang izin `penerimaan.bast_create`.
     * @return RedirectResponse Redirect ke `penerimaan.index` dengan status pemeriksaan atau pengesahan BAST.
     *
     * Contoh pemanggilan:
     * `return $service->storeInspeksiOrBast($request, Auth::user());`
     */
    public function storeInspeksiOrBast(Request $request, User $user): RedirectResponse
    {
        if (empty($request->nomor_bast)) {
            $request->merge(['nomor_bast' => 'BAST/'.date('Ymd').'/'.strtoupper(Str::random(6))]);
        }

        // menyinkronkan kedua nama field kondisi ('status_fisik' dan 'kondisi_barang') agar form baru maupun payload uji lama tetap terbaca.
        if ($request->filled('status_fisik') && ! $request->filled('kondisi_barang')) {
            $request->merge(['kondisi_barang' => $request->input('status_fisik')]);
        }
        if ($request->filled('kondisi_barang') && ! $request->filled('status_fisik')) {
            $request->merge(['status_fisik' => $request->input('kondisi_barang')]);
        }

        $validated = $request->validate([
            'nomor_kontrak_spk' => ['required_without:nomor_paket', 'nullable', 'exists:kontrak_spk,nomor_spk'],
            'nomor_paket' => ['required_without:nomor_kontrak_spk', 'nullable', 'exists:paket_pengadaan,nomor_paket'],
            'nomor_bast' => ['required', 'string', 'max:100', 'unique:penerimaan_barang,nomor_bast'],
            'tanggal_terima' => ['required', 'date'],
            'kondisi_barang' => ['nullable', 'string'],
            'status_fisik' => ['nullable', 'string'],
            'kategori_belanja' => ['nullable', 'string', 'in:belanja_barang,belanja_modal'],
            'foto_barang' => ['nullable'],
            'foto_barang.*' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'keterangan_foto' => ['nullable', 'string', 'max:255'],
            'file_bast_signed' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'file_penerimaan_pihak3' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'catatan_pemeriksaan' => ['nullable', 'string'],
        ]);

        $kondisiInput = $validated['status_fisik'] ?? $validated['kondisi_barang'] ?? 'terima';
        $isTerimaInput = in_array($kondisiInput, ['terima', 'diterima_lengkap', 'sesuai'], true);
        $canSignBast = $user->hasPermission('penerimaan.bast_sign');

        $nomorPaket = $validated['nomor_paket'] ?? null;
        if (empty($nomorPaket)) {
            $spk = KontrakSPK::where('nomor_spk', $validated['nomor_kontrak_spk'])->firstOrFail();
            $nomorPaket = $spk->nomor_paket;
        }

        $pihak3Path = $request->hasFile('file_penerimaan_pihak3')
            ? $request->file('file_penerimaan_pihak3')->store('pihak3', 'public')
            : null;

        // hanya menerbitkan tanda tangan digital dan mengesahkan BAST bila pengguna memegang izin penerimaan.bast_sign; jika tidak, tahan di menunggu_bast.
        $langsungSahkanBast = $canSignBast && $isTerimaInput;
        $statusFisikFinal = ! $isTerimaInput
            ? $kondisiInput
            : ($canSignBast ? $kondisiInput : PenerimaanBarang::STATUS_MENUNGGU_BAST);

        $bastSignedPath = null;
        $tokenHmac = null;
        if ($canSignBast) {
            $bastSignedPath = $request->hasFile('file_bast_signed')
                ? $request->file('file_bast_signed')->store('bast', 'public')
                : ('bast/'.str_replace(['/', '\\'], '_', $validated['nomor_bast']).'.pdf');
            $tokenHmac = PenerimaanBarang::generateSignatureToken($validated['nomor_bast'], $user->id_user);
        }

        $penerimaan = PenerimaanBarang::create([
            'nomor_bast' => $validated['nomor_bast'],
            'nomor_paket' => $nomorPaket,
            'id_user' => $user->id_user,
            'tanggal_penerimaan' => $validated['tanggal_terima'],
            'status_fisik' => $statusFisikFinal,
            'kategori_belanja' => $validated['kategori_belanja'] ?? PenerimaanBarang::KATEGORI_BELANJA_BARANG,
            'ttd_digital_bast' => $tokenHmac,
            'file_bast_signed' => $bastSignedPath,
            'file_penerimaan_pihak3' => $pihak3Path,
            'catatan_pemeriksaan' => $validated['catatan_pemeriksaan'] ?? null,
            'waktu_selesai_inspeksi' => now(),
        ]);

        $this->simpanFotoDokumentasi($request, $penerimaan, $validated['keterangan_foto'] ?? null);

        $paket = PaketPengadaan::find($nomorPaket);
        if ($paket) {
            $paket->status_paket = match (true) {
                $langsungSahkanBast => 'penerimaan_selesai',
                $isTerimaInput => 'pemeriksaan_fisik',
                default => 'penerimaan_pending',
            };
            $paket->save();
        }

        if (! $canSignBast && $isTerimaInput) {
            AuditLog::catat(
                $user->id_user,
                'INSPEKSI_FISIK_BARANG',
                'penerimaan_barang',
                $penerimaan->nomor_bast,
                null,
                PenerimaanBarang::STATUS_MENUNGGU_BAST,
                "Pemeriksaan fisik paket {$nomorPaket} selesai dicatat; menunggu pengesahan BAST."
            );

            return redirect()->route('penerimaan.index')->with(
                'success',
                "Hasil pemeriksaan fisik barang nomor {$penerimaan->nomor_bast} berhasil disimpan dan menunggu pengesahan BAST."
            );
        }

        AuditLog::catat(
            $user->id_user,
            'TERBITKAN_BAST_KIRIM_PPBJ',
            'penerimaan_barang',
            $penerimaan->nomor_bast,
            null,
            $penerimaan->status_fisik,
            "Unit Perlengkapan menerbitkan BAST {$penerimaan->nomor_bast} paket {$nomorPaket} dan mengirimkan dokumentasi ke Unit Pengadaan."
        );

        if ($langsungSahkanBast) {
            PengadaanRoutingService::deactivateForPaket($nomorPaket, true);
            $this->notificationService->notifyPenerimaanBarang($penerimaan);
        }

        return redirect()->route('penerimaan.index')->with(
            'success',
            "Bukti Serah Terima Barang nomor {$penerimaan->nomor_bast} dan foto dokumentasi berhasil disimpan & dikirim ke Unit Pengadaan."
        );
    }

    /**
     * Mengesahkan hasil pemeriksaan fisik menjadi Berita Acara Serah Terima (BAST) bertanda tangan digital oleh pemegang `penerimaan.bast_sign`.
     *
     * @param  Request  $request  Payload opsional berkas `file_bast_signed` dan catatan pengesahan.
     * @param  int  $idPenerimaan  Primary key `id_penerimaan` yang menunggu pengesahan BAST.
     * @param  User  $user  Pengguna pemegang izin `penerimaan.bast_sign`.
     * @return RedirectResponse Redirect ke `penerimaan.index` setelah BAST sah dan diteruskan ke Unit Pengadaan.
     *
     * Contoh pemanggilan:
     * `return $service->signBast($request, $id, Auth::user());`
     */
    public function signBast(Request $request, int $idPenerimaan, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'file_bast_signed' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'catatan_pemeriksaan' => ['nullable', 'string'],
        ]);

        $penerimaan = PenerimaanBarang::findOrFail($idPenerimaan);

        if ($penerimaan->status_fisik === PenerimaanBarang::STATUS_TERIMA && ! empty($penerimaan->ttd_digital_bast)) {
            return redirect()->route('penerimaan.index')
                ->with('error', "Berita Acara Serah Terima {$penerimaan->nomor_bast} sudah disahkan sebelumnya.");
        }

        $bastSignedPath = $request->hasFile('file_bast_signed')
            ? $request->file('file_bast_signed')->store('bast', 'public')
            : ($penerimaan->file_bast_signed ?: ('bast/'.str_replace(['/', '\\'], '_', $penerimaan->nomor_bast).'.pdf'));

        $statusLama = $penerimaan->status_fisik;
        $penerimaan->status_fisik = PenerimaanBarang::STATUS_TERIMA;
        $penerimaan->ttd_digital_bast = PenerimaanBarang::generateSignatureToken($penerimaan->nomor_bast, $user->id_user);
        $penerimaan->file_bast_signed = $bastSignedPath;
        if (! empty($validated['catatan_pemeriksaan'])) {
            $penerimaan->catatan_pemeriksaan = $validated['catatan_pemeriksaan'];
        }
        $penerimaan->save();

        $paket = PaketPengadaan::find($penerimaan->nomor_paket);
        if ($paket) {
            $paket->status_paket = 'penerimaan_selesai';
            $paket->save();
        }

        AuditLog::catat(
            $user->id_user,
            'TERBITKAN_BAST_KIRIM_PPBJ',
            'penerimaan_barang',
            $penerimaan->nomor_bast,
            $statusLama,
            PenerimaanBarang::STATUS_TERIMA,
            "BAST {$penerimaan->nomor_bast} paket {$penerimaan->nomor_paket} telah disahkan dan diteruskan ke Unit Pengadaan."
        );

        PengadaanRoutingService::deactivateForPaket($penerimaan->nomor_paket, true);
        $this->notificationService->notifyPenerimaanBarang($penerimaan);

        return redirect()->route('penerimaan.index')->with(
            'success',
            "Berita Acara Serah Terima nomor {$penerimaan->nomor_bast} berhasil disahkan dan diteruskan ke Unit Pengadaan."
        );
    }

    /**
     * Menyimpan seluruh berkas foto fisik barang atau membuat baris foto bawaan apabila pengguna tidak melampirkan foto.
     *
     * @param  Request  $request  Request pengunggahan `foto_barang`.
     * @param  PenerimaanBarang  $penerimaan  Record penerimaan induk foto.
     * @param  string|null  $keteranganInput  Keterangan opsional foto.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->simpanFotoDokumentasi($request, $penerimaan, $ket);`
     */
    private function simpanFotoDokumentasi(Request $request, PenerimaanBarang $penerimaan, ?string $keteranganInput): void
    {
        if ($request->hasFile('foto_barang')) {
            $files = is_array($request->file('foto_barang')) ? $request->file('foto_barang') : [$request->file('foto_barang')];
            $totalFiles = count($files);
            foreach ($files as $idx => $f) {
                $path = $f->store('dokumentasi_barang', 'public');
                DokumentasiPenerimaanBarang::create([
                    'id_penerimaan' => $penerimaan->id_penerimaan,
                    'foto_dokumentasi' => $path,
                    'keterangan_foto' => $keteranganInput
                        ? ($keteranganInput.($totalFiles > 1 ? ' (#'.($idx + 1).')' : ''))
                        : ('Foto fisik barang #'.($idx + 1)),
                ]);
            }

            return;
        }

        // menyisipkan record foto bawaan bila unggahan foto opsional tidak disertakan agar galeri BAST di UI tetap rapi.
        DokumentasiPenerimaanBarang::create([
            'id_penerimaan' => $penerimaan->id_penerimaan,
            'foto_dokumentasi' => 'dokumentasi_barang/item_default.jpg',
            'keterangan_foto' => $keteranganInput ?? 'Foto fisik barang item terlihat',
        ]);
    }
}
