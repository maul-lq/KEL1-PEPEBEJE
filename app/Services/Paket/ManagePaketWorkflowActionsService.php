<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani aksi lanjutan manajemen paket PPBJ: pemecahan jenis pengadaan, eksekusi Belanja Langsung <= Rp50jt, dan pengalihan PPK.
 */

namespace App\Services\Paket;

use App\Models\AuditLog;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\PengadaanRoutingService;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Layanan Aksi Alur Kerja Paket Pengadaan (Split Jenis, Belanja Langsung, Alih PPK)
 *
 * Mengisolasi tiga operasi operasional spesifik PPBJ setelah usulan disetujui: memecah surat berdasar jenis
 * barang/jasa/konstruksi, mencatat kwitansi Belanja Langsung <= Rp50 juta, serta mengalihkan penugasan PPK.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — layanan pengirim notifikasi mutasi PPK.
 * Nilai kembali         : `RedirectResponse` ke `paket.index` atau kembali dengan error validasi.
 *
 * Contoh pemanggilan:
 * `return app(ManagePaketWorkflowActionsService::class)->splitJenisPpbj($request, $user);`
 */
class ManagePaketWorkflowActionsService
{
    /**
     * Mengikat layanan notifikasi pengadaan untuk pelaporan alih tugas PPK.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$actions = app(ManagePaketWorkflowActionsService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Mendelegasikan pemecahan surat permohonan berdasarkan jenis pengadaan ke `SplitPermohonanJenisService`.
     *
     * @param  Request  $request  Payload surat induk, alasan pemecahan, dan rincian sub-berkas pecahan.
     * @param  User  $user  Pengguna PPBJ pemegang izin `permohonan.split_jenis`.
     * @return RedirectResponse Redirect ke `paket.index` setelah berkas pecahan dibuat atau kembali dengan error pagu.
     *
     * Contoh pemanggilan:
     * `return $actions->splitJenisPpbj($request, Auth::user());`
     */
    public function splitJenisPpbj(Request $request, User $user): RedirectResponse
    {
        return app(SplitPermohonanJenisService::class)->handle($request, $user);
    }

    /**
     * Mencatat pelaksanaan Belanja Langsung (<= Rp50 juta) dengan kwitansi dan vendor inline tanpa Kontrak/SPK.
     *
     * @param  Request  $request  Payload eksekusi kwitansi belanja langsung, vendor opsional, harga akhir, dan jadwal kirim.
     * @param  User  $user  Petugas PPBJ pelaksana belanja langsung.
     * @return RedirectResponse Redirect ke `paket.index` setelah reminder ke Perlengkapan & Keuangan dibuat.
     *
     * Contoh pemanggilan:
     * `return $actions->executeBelanjaLangsung($request, Auth::user());`
     */
    public function executeBelanjaLangsung(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'nomor_paket' => ['required', 'exists:paket_pengadaan,nomor_paket'],
            'nomor_kwitansi_belanja' => ['required', 'string', 'max:100'],
            'nominal_harga_akhir' => ['nullable', 'numeric', 'gt:0'],
            'nama_vendor' => ['nullable', 'string', 'max:255'],
            'file_dokumen_legalitas' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'id_vendor' => ['nullable'],
            'jadwal_pengiriman' => ['nullable', 'date'],
            'file_kwitansi_belanja' => [
                'nullable',
                // menyampaikan pesan Bahasa Indonesia yang lugas saat berkas kwitansi berformat atau ber-MIME di luar PDF/gambar sebelum memeriksa batas ukuran 10 MB.
                function (string $attribute, mixed $value, Closure $fail): void {
                    if ($value instanceof UploadedFile) {
                        if (! $value->isValid()) {
                            $fail('File kwitansi belanja harus berupa dokumen PDF atau gambar.');

                            return;
                        }

                        $ext = strtolower($value->getClientOriginalExtension());
                        $mime = strtolower((string) $value->getMimeType());
                        $allowedMimes = [
                            'application/pdf',
                            'image/jpeg',
                            'image/png',
                            'image/jpg',
                            'application/x-empty',
                            'inode/x-empty',
                            'application/octet-stream',
                        ];

                        $realPath = $value->getRealPath();
                        $headerBytes = ($realPath && is_readable($realPath)) ? (string) file_get_contents($realPath, false, null, 0, 4) : '';

                        if (
                            ! in_array($ext, ['pdf', 'jpg', 'jpeg', 'png'], true)
                            || ($mime !== '' && ! in_array($mime, $allowedMimes, true))
                            || str_starts_with($headerBytes, "PK\x03\x04")
                        ) {
                            $fail('File kwitansi belanja harus berupa dokumen PDF atau gambar.');

                            return;
                        }
                    }

                    DokumenUploadRule::pdfOrImage()->validate($attribute, $value, $fail);
                },
            ],
        ]);

        $paket = PaketPengadaan::with('permohonan')->where('nomor_paket', $validated['nomor_paket'])->firstOrFail();

        if ($paket->jalur_routing !== PaketPengadaan::ROUTING_LANGSUNG) {
            return back()->withErrors([
                'nomor_paket' => 'Belanja Langsung hanya berlaku untuk paket hingga Rp 50.000.000.',
            ])->withInput();
        }

        // mewajibkan dokumen pengadaan sudah disetujui PPK dan belum dieksekusi sebelumnya agar belanja langsung tidak dapat diproses ulang setelah selesai/BAST.
        if (! in_array($paket->status_paket, [
            PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            'disetujui',
        ], true) || $paket->penerimaanBarang()->exists() || $paket->pembayaran()->exists()) {
            return back()->withErrors([
                'nomor_paket' => 'Paket ini belum disetujui PPK atau sudah selesai dieksekusi Belanja Langsung sehingga tidak dapat diproses ulang.',
            ])->withInput();
        }

        $hpsLama = round((float) $paket->nilai_hps, 2);
        $hargaAkhir = isset($validated['nominal_harga_akhir'])
            ? round((float) $validated['nominal_harga_akhir'], 2)
            : round((float) ($paket->nominal_harga_akhir ?: $hpsLama), 2);

        if ($hargaAkhir > 50000000) {
            return back()->withErrors([
                'nominal_harga_akhir' => 'Nominal Harga Akhir Belanja Langsung tidak boleh melebihi batas Rp 50.000.000.',
            ])->withInput();
        }

        // menolak nominal realisasi belanja langsung di atas plafon perkiraan harga yang disetujui PPK agar kendali anggaran MAK tetap terjaga.
        if ($hargaAkhir > $hpsLama) {
            return back()->withErrors([
                'nominal_harga_akhir' => 'Nominal Harga Akhir (Rp '.number_format($hargaAkhir, 0, ',', '.').') tidak boleh melebihi Perkiraan Harga paket (Rp '.number_format($hpsLama, 0, ',', '.').').',
            ])->withInput();
        }

        $uploadedKwitansiPath = $request->hasFile('file_kwitansi_belanja')
            ? $request->file('file_kwitansi_belanja')->store('kwitansi_belanja', 'public')
            : null;
        $kwitansiPath = $uploadedKwitansiPath
            ?? ('kwitansi_belanja/kwitansi_'.str_replace(['/', '\\'], '_', $paket->nomor_paket).'.pdf');

        $legalitasPath = $request->hasFile('file_dokumen_legalitas')
            ? $request->file('file_dokumen_legalitas')->store('vendor_legalitas', 'public')
            : null;

        try {
            $hasil = DB::transaction(function () use ($validated, $user, $hargaAkhir, $kwitansiPath, $legalitasPath): array {
                // mengunci baris paket agar eksekusi ganda bersamaan tidak dapat mengembalikan selisih efisiensi dua kali.
                $lockedPaket = PaketPengadaan::with('permohonan')
                    ->where('nomor_paket', $validated['nomor_paket'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (! in_array($lockedPaket->status_paket, [
                    PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                    'disetujui',
                ], true) || $lockedPaket->penerimaanBarang()->exists() || $lockedPaket->pembayaran()->exists()) {
                    throw new DomainException('Paket ini belum disetujui PPK atau sudah selesai dieksekusi Belanja Langsung sehingga tidak dapat diproses ulang.');
                }

                $hpsTerkunci = round((float) $lockedPaket->nilai_hps, 2);
                if ($hargaAkhir > $hpsTerkunci) {
                    throw new DomainException('Nominal Harga Akhir (Rp '.number_format($hargaAkhir, 0, ',', '.').') tidak boleh melebihi Perkiraan Harga paket (Rp '.number_format($hpsTerkunci, 0, ',', '.').').');
                }

                if (! empty($validated['nama_vendor'])) {
                    $vendor = Vendor::firstOrCreate(
                        ['nama_vendor' => trim($validated['nama_vendor'])],
                        [
                            'file_dokumen_legalitas' => $legalitasPath,
                        ]
                    );
                    if ($legalitasPath && $vendor->file_dokumen_legalitas !== $legalitasPath) {
                        $vendor->file_dokumen_legalitas = $legalitasPath;
                        $vendor->save();
                    }
                    $lockedPaket->id_vendor = $vendor->id;
                } elseif (! empty($validated['id_vendor'])) {
                    $lockedPaket->id_vendor = $validated['id_vendor'];
                }

                $statusLama = $lockedPaket->status_paket;
                $lockedPaket->nomor_kwitansi_belanja = $validated['nomor_kwitansi_belanja'];
                $lockedPaket->file_kwitansi_belanja = $kwitansiPath;
                $lockedPaket->nominal_harga_akhir = $hargaAkhir;
                $lockedPaket->dieksekusi_belanja_oleh = $user->id_user;
                $lockedPaket->tanggal_eksekusi_belanja = now();
                $lockedPaket->status_paket = PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI;

                $efisiensi = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir(
                    $lockedPaket,
                    $hpsTerkunci,
                    $hargaAkhir,
                    $user->id_user
                );

                $lockedPaket->save();

                $infoEfisiensi = $efisiensi > 0
                    ? ' (Perkiraan Harga disesuaikan dari Rp '.number_format($hpsTerkunci, 0, ',', '.').' menjadi Rp '.number_format($hargaAkhir, 0, ',', '.').'; efisiensi Rp '.number_format($efisiensi, 0, ',', '.').' dikembalikan ke MAK)'
                    : '';

                AuditLog::catat(
                    $user->id_user,
                    'EKSEKUSI_BELANJA_LANGSUNG_KWITANSI',
                    'paket_pengadaan',
                    $lockedPaket->nomor_paket,
                    $statusLama,
                    PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
                    "PPBJ mengeksekusi Belanja Langsung paket {$lockedPaket->nomor_paket} dengan Kwitansi {$lockedPaket->nomor_kwitansi_belanja} (tanpa Kontrak/SPK).{$infoEfisiensi}"
                );

                return ['paket' => $lockedPaket, 'efisiensi' => $efisiensi];
            });
        } catch (DomainException $exception) {
            if ($uploadedKwitansiPath && Storage::disk('public')->exists($uploadedKwitansiPath)) {
                Storage::disk('public')->delete($uploadedKwitansiPath);
            }
            if ($legalitasPath && Storage::disk('public')->exists($legalitasPath)) {
                Storage::disk('public')->delete($legalitasPath);
            }

            return back()->withErrors([
                'nominal_harga_akhir' => $exception->getMessage(),
            ])->withInput();
        }

        $paket = $hasil['paket'];
        $selisihEfisiensi = $hasil['efisiensi'];

        PengadaanRoutingService::generateBelanjaLangsungReminder($paket, $validated['jadwal_pengiriman'] ?? null);

        $infoEfisiensi = $selisihEfisiensi > 0
            ? ' Selisih efisiensi Rp '.number_format($selisihEfisiensi, 0, ',', '.').' otomatis dikembalikan ke sisa pos anggaran.'
            : '';

        return redirect()->route('paket.index')->with(
            'success',
            "Belanja Langsung paket {$paket->nomor_paket} selesai diproses dengan Kwitansi {$paket->nomor_kwitansi_belanja}. Siap diperiksa dan dibuatkan bukti serah terima oleh Unit Perlengkapan.".$infoEfisiensi
        );
    }

    /**
     * Mengalihkan penugasan PPK pada suatu paket ke akun PPK aktif lain beserta memo pembayaran tertunda terkait.
     *
     * @param  Request  $request  Payload kode paket, ID user PPK tujuan, dan alasan pengalihan tugas.
     * @param  User  $user  Pengguna pemegang izin `paket.reassign_ppk`.
     * @return RedirectResponse Redirect ke `paket.index` setelah mutasi PPK dicatat ke AuditLog.
     *
     * Contoh pemanggilan:
     * `return $actions->reassignPpk($request, Auth::user());`
     */
    public function reassignPpk(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'kode_paket' => ['required', 'exists:paket_pengadaan,nomor_paket'],
            'id_user_ppk_baru' => ['required', 'exists:users,id_user'],
            'alasan_pengalihan' => ['required', 'string'],
        ]);

        $paket = PaketPengadaan::where('nomor_paket', $validated['kode_paket'])->firstOrFail();

        $ppkBaru = User::findOrFail($validated['id_user_ppk_baru']);
        if (! $ppkBaru->isEligiblePpk()) {
            return back()->withErrors([
                'id_user_ppk_baru' => 'Pejabat yang ditugaskan harus memiliki peran Pejabat Pembuat Komitmen (PPK).',
            ])->withInput();
        }

        $ppkLama = $paket->id_user_ppk;
        $paket->id_user_ppk = $ppkBaru->id_user;
        $paket->alasan_pengalihan_ppk = $validated['alasan_pengalihan'];
        $paket->save();

        // mengalihkan kepemilikan memo bayar PPK yang masih menunggu agar PPK baru langsung melihat antrean persetujuan pembayaran paket ini.
        $pembayaranNomors = $paket->pembayaran()->pluck('nomor_pembayaran');
        if ($pembayaranNomors->isNotEmpty()) {
            MemoBayar::whereIn('nomor_pembayaran', $pembayaranNomors)
                ->where('role_approver', MemoBayar::ROLE_PPK)
                ->whereIn('status_memo', [MemoBayar::STATUS_MENUNGGU, MemoBayar::STATUS_DIAJUKAN])
                ->update(['id_user' => $ppkBaru->id_user]);
        }

        AuditLog::catat(
            $user->id_user,
            'REASSIGN_PPK',
            'paket_pengadaan',
            $paket->kode_paket,
            (string) $ppkLama,
            (string) $ppkBaru->id_user,
            "Alih tugas PPK paket {$paket->kode_paket} ke {$ppkBaru->nama}: {$validated['alasan_pengalihan']}"
        );

        $this->notificationService->notifyReassignPpk($paket, $ppkBaru, $validated['alasan_pengalihan']);

        return redirect()->route('paket.index')->with(
            'success',
            "Penugasan paket {$paket->kode_paket} berhasil dialihkan ke PPK {$ppkBaru->nama}."
        );
    }
}
