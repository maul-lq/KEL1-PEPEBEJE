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
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\DokumenUploadRule;
use App\Services\PengadaanNotificationService;
use App\Services\PengadaanRoutingService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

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
     * Memecah satu surat permohonan disetujui menjadi surat anak baru berdasarkan jenis pengadaan sambil mengurangi pagu induk.
     *
     * @param  Request  $request  Payload surat induk, nomor baru, judul, jenis split, pagu pecahan, dan alasan.
     * @param  User  $user  Pengguna PPBJ pemegang izin `permohonan.split_jenis`.
     * @return RedirectResponse Redirect ke `paket.index` setelah berkas pecahan dibuat.
     *
     * Contoh pemanggilan:
     * `return $actions->splitJenisPpbj($request, Auth::user());`
     */
    public function splitJenisPpbj(Request $request, User $user): RedirectResponse
    {
        $nomorInduk = $request->input('nomor_surat_induk');
        if (! $request->filled('nomor_surat_baru') && $nomorInduk) {
            $countChild = PermohonanPengadaan::where('nomor_surat_induk_split', $nomorInduk)->count();
            $request->merge(['nomor_surat_baru' => $nomorInduk.'.PBJ.'.($countChild + 1)]);
        }

        $validated = $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'nomor_surat_baru' => ['required', 'string', 'max:100', 'unique:permohonan_pengadaan,nomor_surat'],
            'judul_pengadaan' => ['required', 'string', 'max:255'],
            'jenis_pengadaan_split' => ['required', 'string', 'in:barang,jasa,konstruksi,jasa_lainnya,jasa_konsultansi,pekerjaan_konstruksi'],
            'estimasi_total_pagu' => ['required', 'numeric', 'min:1'],
            'alasan_pemecahan' => ['required', 'string'],
        ]);

        $induk = PermohonanPengadaan::findOrFail($validated['nomor_surat_induk']);

        $nominalSplit = (float) $validated['estimasi_total_pagu'];
        $induk->estimasi_total_pagu = max(0, (float) ($induk->estimasi_total_pagu ?? 0) - $nominalSplit);
        $induk->save();

        $anak = PermohonanPengadaan::create([
            'nomor_surat' => $validated['nomor_surat_baru'],
            'judul_pengadaan' => $validated['judul_pengadaan'],
            'perihal' => $validated['judul_pengadaan'],
            'tujuan_pengadaan_ringkas' => $induk->tujuan_pengadaan_ringkas,
            'file_permohonan' => $induk->file_permohonan,
            'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
            'status_anggaran' => $induk->status_anggaran ?? 'tersedia',
            'revisi_ke' => 0,
            'estimasi_total_pagu' => $validated['estimasi_total_pagu'],
            'anggaran_diajukan' => $validated['estimasi_total_pagu'],
            'kode_unit' => $induk->kode_unit,
            'id_user' => $induk->id_user,
            'id_user_ppk_awal' => $induk->id_user_ppk_awal,
            'nomor_memo_cek_mak' => $induk->nomor_memo_cek_mak,
            'nomor_memo_ketersediaan_mak' => $induk->nomor_memo_ketersediaan_mak,
            'nomor_surat_induk_split' => $induk->nomor_surat,
            'tanggal_pemecahan' => now(),
            'alasan_pemecahan' => $validated['alasan_pemecahan'],
            'kode_mak' => $induk->kode_mak,
            'jenis_pengadaan_split' => $validated['jenis_pengadaan_split'],
        ]);

        AuditLog::catat(
            $user->id_user,
            'SPLIT_BERKAS_JENIS_PPBJ',
            'permohonan_pengadaan',
            $anak->nomor_surat,
            $induk->nomor_surat,
            PermohonanPengadaan::STATUS_DISETUJUI,
            'Pemecahan berkas oleh PPBJ berdasarkan jenis pengadaan '.$validated['jenis_pengadaan_split'].': '.$validated['alasan_pemecahan']
        );

        return redirect()->route('paket.index')->with(
            'success',
            "Berkas berhasil dipecah menjadi surat baru {$anak->nomor_surat} untuk jenis pengadaan ".strtoupper($validated['jenis_pengadaan_split']).'.'
        );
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
            'file_kwitansi_belanja' => ['nullable', DokumenUploadRule::pdfOrImage()],
        ]);

        $paket = PaketPengadaan::with('permohonan')->where('nomor_paket', $validated['nomor_paket'])->firstOrFail();

        if ($paket->jalur_routing !== PaketPengadaan::ROUTING_LANGSUNG) {
            return back()->withErrors([
                'nomor_paket' => 'Belanja Langsung hanya berlaku untuk paket hingga Rp 50.000.000.',
            ])->withInput();
        }

        // mewajibkan dokumen pengadaan sudah disetujui PPK sebelum belanja langsung dieksekusi.
        if (! in_array($paket->status_paket, [
            PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            'disetujui',
            PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
        ], true)) {
            return back()->withErrors([
                'nomor_paket' => 'Dokumen paket ini belum disetujui PPK. Unit Pengadaan baru dapat mengunggah kwitansi setelah persetujuan PPK.',
            ])->withInput();
        }

        $hpsLama = (float) ($paket->nilai_hps ?: $paket->alokasi_pagu_paket);
        $hargaAkhir = isset($validated['nominal_harga_akhir'])
            ? (float) $validated['nominal_harga_akhir']
            : (float) ($paket->nominal_harga_akhir ?: $hpsLama);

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

        $kwitansiPath = $request->hasFile('file_kwitansi_belanja')
            ? $request->file('file_kwitansi_belanja')->store('kwitansi_belanja', 'public')
            : ('kwitansi_belanja/kwitansi_'.str_replace(['/', '\\'], '_', $paket->nomor_paket).'.pdf');

        $legalitasPath = $request->hasFile('file_dokumen_legalitas')
            ? $request->file('file_dokumen_legalitas')->store('vendor_legalitas', 'public')
            : null;

        $selisihEfisiensi = DB::transaction(function () use ($validated, $paket, $user, $hpsLama, $hargaAkhir, $kwitansiPath, $legalitasPath): float {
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
                $paket->id_vendor = $vendor->id;
            } elseif (! empty($validated['id_vendor'])) {
                $paket->id_vendor = $validated['id_vendor'];
            }

            $statusLama = $paket->status_paket;
            $paket->nomor_kwitansi_belanja = $validated['nomor_kwitansi_belanja'];
            $paket->file_kwitansi_belanja = $kwitansiPath;
            $paket->nominal_harga_akhir = $hargaAkhir;
            $paket->nilai_hasil_negosiasi = $hargaAkhir;
            $paket->dieksekusi_belanja_oleh = $user->id_user;
            $paket->tanggal_eksekusi_belanja = now();
            $paket->status_paket = PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI;

            $efisiensi = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir($paket, $hpsLama, $hargaAkhir);

            $paket->save();

            $infoEfisiensi = $efisiensi > 0
                ? ' (Perkiraan Harga disesuaikan dari Rp '.number_format($hpsLama, 0, ',', '.').' menjadi Rp '.number_format($hargaAkhir, 0, ',', '.').'; efisiensi Rp '.number_format($efisiensi, 0, ',', '.').' dikembalikan ke MAK)'
                : '';

            AuditLog::catat(
                $user->id_user,
                'EKSEKUSI_BELANJA_LANGSUNG_KWITANSI',
                'paket_pengadaan',
                $paket->nomor_paket,
                $statusLama,
                PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI,
                "PPBJ mengeksekusi Belanja Langsung paket {$paket->nomor_paket} dengan Kwitansi {$paket->nomor_kwitansi_belanja} (tanpa Kontrak/SPK).{$infoEfisiensi}"
            );

            return $efisiensi;
        });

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
            'kode_paket' => ['required'],
            'id_user_ppk_baru' => ['required', 'exists:users,id_user'],
            'alasan_pengalihan' => ['required', 'string'],
        ]);

        $paket = PaketPengadaan::where('nomor_paket', $validated['kode_paket'])->firstOrFail();

        $ppkBaru = User::findOrFail($validated['id_user_ppk_baru']);
        if (! $ppkBaru->isEligiblePpk()) {
            return back()->withErrors(['id_user_ppk_baru' => 'User tujuan pengalihan harus memiliki hak akses PPK.']);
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
