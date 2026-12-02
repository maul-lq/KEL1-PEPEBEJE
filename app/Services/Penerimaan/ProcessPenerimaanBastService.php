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
use App\Models\Reminder;
use App\Models\User;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\PengadaanRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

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

        $kondisiInput = (string) ($request->input('status_fisik') ?: $request->input('kondisi_barang') ?: 'terima');
        $isTerimaInput = in_array($kondisiInput, ['terima', 'diterima_lengkap', 'sesuai'], true);
        $canSignBast = $user->hasPermission('penerimaan.bast_sign');
        // hanya mewajibkan dan menerbitkan berkas BAST bertanda tangan PDF saat barang dinyatakan sesuai serta pengguna memegang izin penerimaan.bast_sign.
        $langsungSahkanBast = $canSignBast && $isTerimaInput;

        $validated = $request->validate([
            'nomor_kontrak_spk' => ['required_without:nomor_paket', 'nullable', 'exists:kontrak_spk,nomor_spk'],
            'nomor_paket' => ['required_without:nomor_kontrak_spk', 'nullable', 'exists:paket_pengadaan,nomor_paket'],
            'nomor_bast' => ['required', 'string', 'max:100', 'unique:penerimaan_barang,nomor_bast'],
            'tanggal_terima' => ['required', 'date'],
            'kondisi_barang' => ['nullable', 'string', 'in:terima,diterima_lengkap,sesuai,tidak_sesuai'],
            'status_fisik' => ['nullable', 'string', 'in:terima,diterima_lengkap,sesuai,tidak_sesuai'],
            'kategori_belanja' => ['nullable', 'string', 'in:belanja_barang,belanja_modal'],
            'foto_barang' => ['nullable'],
            'foto_barang.*' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'keterangan_foto' => ['nullable', 'string', 'max:255'],
            'file_bast_signed' => $this->bastSignedRules($langsungSahkanBast),
            'catatan_pemeriksaan' => ['nullable', 'string'],
        ], $this->bastSignedMessages());

        $isTidakSesuai = ! $isTerimaInput;

        // mewajibkan rincian kerusakan/kekurangan/uji lanjutan saat kondisi barang tidak sesuai agar tindak lanjut memiliki dasar jelas.
        if ($isTidakSesuai && empty(trim((string) ($validated['catatan_pemeriksaan'] ?? '')))) {
            return back()->withErrors([
                'catatan_pemeriksaan' => 'Catatan pemeriksaan barang wajib diisi saat kondisi barang tidak sesuai.',
            ])->withInput();
        }

        $nomorPaket = $validated['nomor_paket'] ?? null;
        if (empty($nomorPaket)) {
            $spk = KontrakSPK::where('nomor_spk', $validated['nomor_kontrak_spk'])->firstOrFail();
            $nomorPaket = $spk->nomor_paket;
        }

        $statusFisikFinal = ! $isTerimaInput
            ? $kondisiInput
            : ($canSignBast ? $kondisiInput : PenerimaanBarang::STATUS_MENUNGGU_BAST);

        $bastSignedPath = null;
        $tokenHmac = null;
        // memakai satu stempel waktu (dibulatkan ke detik sesuai presisi kolom timestamp) untuk waktu inspeksi dan payload HMAC agar token bisa dihitung ulang dari data tersimpan.
        $waktuInspeksi = now()->startOfSecond();
        if ($langsungSahkanBast) {
            $bastSignedPath = $request->file('file_bast_signed')->store('bast', 'public');
            $tokenHmac = PenerimaanBarang::generateSignatureToken($validated['nomor_bast'], $user->id_user, $waktuInspeksi->toIso8601String());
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
            'file_penerimaan_pihak3' => null,
            'catatan_pemeriksaan' => $validated['catatan_pemeriksaan'] ?? null,
            'waktu_selesai_inspeksi' => $waktuInspeksi,
        ]);

        $this->simpanFotoDokumentasi($request, $penerimaan, $validated['keterangan_foto'] ?? null);

        $paket = PaketPengadaan::with('vendor')->find($nomorPaket);
        if ($paket) {
            $paket->status_paket = match (true) {
                $langsungSahkanBast => 'penerimaan_selesai',
                $isTerimaInput => 'pemeriksaan_fisik',
                $isTidakSesuai => 'penerimaan_tidak_sesuai',
                default => 'penerimaan_pending',
            };
            $paket->save();
        }

        if ($isTidakSesuai) {
            $namaVendor = $paket?->vendor?->nama_vendor ?? 'Rekanan Penyedia';
            $namaPaket = $paket?->nama_paket ?? $nomorPaket;

            // mempertahankan jadwal pengingat aktif (H+3) agar paket tidak sesuai tetap terpantau hingga barang pengganti dinyatakan sesuai.
            Reminder::updateOrCreate(
                [
                    'nomor_paket' => $nomorPaket,
                    'tipe_reminder' => Reminder::TIPE_PENGIRIMAN,
                    'parent_reminder_id' => null,
                ],
                [
                    'waktu_trigger' => now()->addDays(3)->startOfDay(),
                    'interval_bulan' => null,
                    'is_recurring' => false,
                    'is_active' => true,
                    'last_triggered_at' => null,
                    'target_permissions' => ['penerimaan.bast_create', 'paket.create', 'spk.create', 'reviu.ppk'],
                    'judul_alert' => "Tindak Lanjut Barang Tidak Sesuai: {$namaPaket}",
                    'pesan_alert' => "Paket {$nomorPaket} ({$penerimaan->nomor_bast}, Penyedia: {$namaVendor}) masih berstatus tidak sesuai. Catatan: {$penerimaan->catatan_pemeriksaan}",
                ]
            );

            AuditLog::catat(
                $user->id_user,
                'LAPORAN_BARANG_TIDAK_SESUAI',
                'penerimaan_barang',
                $penerimaan->nomor_bast,
                null,
                PenerimaanBarang::STATUS_TIDAK_SESUAI,
                "Pemeriksaan fisik paket {$nomorPaket} mencatat kondisi barang tidak sesuai (Penyedia: {$namaVendor}): {$penerimaan->catatan_pemeriksaan}"
            );

            $this->notificationService->notifyBarangTidakSesuai($penerimaan);

            return redirect()->route('penerimaan.index')->with(
                'success',
                "Laporan ketidaksesuaian barang nomor {$penerimaan->nomor_bast} berhasil disimpan. Pengingat tindak lanjut aktif dan notifikasi telah dikirim ke Unit Pengadaan dan PPK."
            );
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
        // mencari entitas BAST terlebih dahulu agar ID tidak dikenal tetap menghasilkan 404 sebelum validasi berkas.
        $penerimaan = PenerimaanBarang::findOrFail($idPenerimaan);

        if ($penerimaan->status_fisik === PenerimaanBarang::STATUS_TERIMA && ! empty($penerimaan->ttd_digital_bast)) {
            return redirect()->route('penerimaan.index')
                ->with('error', "Berita Acara Serah Terima {$penerimaan->nomor_bast} sudah disahkan sebelumnya.");
        }

        if (in_array($penerimaan->status_fisik, [PenerimaanBarang::STATUS_TIDAK_SESUAI, PenerimaanBarang::STATUS_PENDING], true)) {
            return redirect()->route('penerimaan.index')
                ->with('error', "Catatan pemeriksaan {$penerimaan->nomor_bast} berstatus {$penerimaan->status_fisik}. Lakukan pemeriksaan ulang setelah barang pengganti tiba.");
        }

        $validated = $request->validate([
            'file_bast_signed' => $this->bastSignedRules(true),
            'catatan_pemeriksaan' => ['nullable', 'string'],
        ], $this->bastSignedMessages());

        $bastSignedPath = $request->file('file_bast_signed')->store('bast', 'public');

        $statusLama = $penerimaan->status_fisik;
        $penerimaan->status_fisik = PenerimaanBarang::STATUS_TERIMA;
        // waktu inspeksi lama dipertahankan dan hanya diisi bila kosong, lalu hash diikat ke pemeriksa fisik (id_user baris ini), bukan ke pengesah yang tercatat di audit log.
        $penerimaan->waktu_selesai_inspeksi ??= now()->startOfSecond();
        $penerimaan->ttd_digital_bast = $penerimaan->computeSignatureToken();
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
     * Mengubah status catatan pemeriksaan `tidak_sesuai` menjadi `terima` (atau `menunggu_bast`) pada baris yang sama setelah barang pengganti dinyatakan sesuai.
     *
     * @param  Request  $request  Payload opsional tanggal terima baru, foto barang pengganti, berkas BAST, dan catatan pemeriksaan terbaru.
     * @param  int  $idPenerimaan  Primary key `id_penerimaan` yang sedang dalam tindak lanjut ketidaksesuaian.
     * @param  User  $user  Petugas pemegang izin `penerimaan.bast_create` (dan opsional `penerimaan.bast_sign`).
     * @return RedirectResponse Redirect ke `penerimaan.index` setelah status serah terima diperbarui.
     *
     * Contoh pemanggilan:
     * `return $service->resolveTidakSesuai($request, $id, Auth::user());`
     */
    public function resolveTidakSesuai(Request $request, int $idPenerimaan, User $user): RedirectResponse
    {
        $penerimaan = PenerimaanBarang::findOrFail($idPenerimaan);

        if (! in_array($penerimaan->status_fisik, [PenerimaanBarang::STATUS_TIDAK_SESUAI, PenerimaanBarang::STATUS_PENDING], true)) {
            return redirect()->route('penerimaan.index')
                ->with('error', "Catatan pemeriksaan {$penerimaan->nomor_bast} tidak berada dalam status tindak lanjut barang tidak sesuai.");
        }

        $canSignBast = $user->hasPermission('penerimaan.bast_sign');

        $validated = $request->validate([
            'tanggal_terima' => ['nullable', 'date'],
            'foto_barang' => ['nullable'],
            'foto_barang.*' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'keterangan_foto' => ['nullable', 'string', 'max:255'],
            'file_bast_signed' => $this->bastSignedRules($canSignBast),
            'catatan_pemeriksaan' => ['nullable', 'string'],
        ], $this->bastSignedMessages());

        $statusLama = $penerimaan->status_fisik;

        if (! empty($validated['tanggal_terima'])) {
            $penerimaan->tanggal_penerimaan = $validated['tanggal_terima'];
        }
        if (! empty(trim((string) ($validated['catatan_pemeriksaan'] ?? '')))) {
            $penerimaan->catatan_pemeriksaan = trim((string) $validated['catatan_pemeriksaan']);
        }
        $penerimaan->waktu_selesai_inspeksi = now()->startOfSecond();

        if ($canSignBast) {
            $penerimaan->status_fisik = PenerimaanBarang::STATUS_TERIMA;
            // hash diikat ke pemeriksa tercatat dan waktu inspeksi ulang barang pengganti agar bisa dihitung ulang lewat verifyTtdDigital().
            $penerimaan->ttd_digital_bast = $penerimaan->computeSignatureToken();
            $penerimaan->file_bast_signed = $request->file('file_bast_signed')->store('bast', 'public');
        } else {
            $penerimaan->status_fisik = PenerimaanBarang::STATUS_MENUNGGU_BAST;
        }
        $penerimaan->save();

        if ($request->hasFile('foto_barang')) {
            $this->simpanFotoDokumentasi($request, $penerimaan, $validated['keterangan_foto'] ?? 'Foto barang pengganti sesuai');
        }

        $paket = PaketPengadaan::find($penerimaan->nomor_paket);
        if ($paket) {
            $paket->status_paket = $canSignBast ? 'penerimaan_selesai' : 'pemeriksaan_fisik';
            $paket->save();
        }

        if ($canSignBast) {
            AuditLog::catat(
                $user->id_user,
                'PERBARUI_TIDAK_SESUAI_TERIMA',
                'penerimaan_barang',
                $penerimaan->nomor_bast,
                $statusLama,
                PenerimaanBarang::STATUS_TERIMA,
                "Barang pengganti paket {$penerimaan->nomor_paket} dinyatakan sesuai; BAST {$penerimaan->nomor_bast} disahkan dan diteruskan ke Unit Pengadaan."
            );

            PengadaanRoutingService::deactivateForPaket($penerimaan->nomor_paket, true);
            $this->notificationService->notifyPenerimaanBarang($penerimaan);

            return redirect()->route('penerimaan.index')->with(
                'success',
                "Barang pada serah terima {$penerimaan->nomor_bast} dinyatakan sesuai. BAST resmi telah disahkan dan diteruskan ke Unit Pengadaan."
            );
        }

        AuditLog::catat(
            $user->id_user,
            'PERBARUI_TIDAK_SESUAI_MENUNGGU_BAST',
            'penerimaan_barang',
            $penerimaan->nomor_bast,
            $statusLama,
            PenerimaanBarang::STATUS_MENUNGGU_BAST,
            "Barang pengganti paket {$penerimaan->nomor_paket} dinyatakan sesuai; menunggu pengesahan BAST {$penerimaan->nomor_bast}."
        );

        return redirect()->route('penerimaan.index')->with(
            'success',
            "Barang pada nomor {$penerimaan->nomor_bast} telah dinyatakan sesuai dan masuk ke antrean pengesahan BAST."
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

    /**
     * Menyusun aturan validasi berkas BAST bertanda tangan (`file_bast_signed`) yang wajib PDF saat pengesahan berlangsung.
     *
     * @param  bool  $required  Menandakan apakah BAST langsung disahkan pada langkah ini.
     * @return array<int, mixed> Daftar aturan validasi Laravel untuk field `file_bast_signed`.
     *
     * Contoh pemanggilan:
     * `'file_bast_signed' => $this->bastSignedRules($langsungSahkanBast)`
     */
    private function bastSignedRules(bool $required): array
    {
        return [
            Rule::requiredIf($required),
            'nullable',
            DokumenUploadRule::strictPdfClosure('Bukti serah terima bertanda tangan harus berupa dokumen resmi berformat PDF.'),
        ];
    }

    /**
     * Menyediakan pesan error berbahasa Indonesia saat berkas PDF BAST bertanda tangan belum diunggah.
     *
     * @return array<string, string> Peta pesan validasi khusus `file_bast_signed`.
     *
     * Contoh pemanggilan:
     * `$request->validate($rules, $this->bastSignedMessages());`
     */
    private function bastSignedMessages(): array
    {
        return [
            'file_bast_signed.required' => 'Bukti serah terima bertanda tangan berformat PDF wajib diunggah.',
        ];
    }
}
