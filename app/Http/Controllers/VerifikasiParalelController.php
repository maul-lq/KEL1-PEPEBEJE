<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller VerifikasiParalelController yang mengatur antrean dan keputusan verifikasi awal melalui layanan domain Verifikasi.
 */

namespace App\Http\Controllers;

use App\Models\AnggaranMAK;
use App\Services\PengadaanNotificationService;
use App\Services\Verifikasi\AllocateAndSplitMakService;
use App\Services\Verifikasi\ManageMakPerencanaanService;
use App\Services\Verifikasi\ProcessParalelDecisionService;
use App\Services\Verifikasi\QueryVerifikasiQueuesService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Verifikasi Berantai & Persetujuan Awal (VerifikasiParalelController)
 *
 * Menyediakan titik masuk HTTP yang ringkas dan mendelegasikan kueri antrean, pengelolaan rekening MAK,
 * alokasi/pecah MAK, serta keputusan paralel Wadir II & PPK awal ke `App\Services\Verifikasi`.
 *
 * Parameter konstruktor: Layanan notifikasi pengadaan dan empat layanan domain Verifikasi.
 * Nilai kembali         : View halaman verifikasi atau RedirectResponse keputusan.
 *
 * Contoh pemanggilan:
 * `Route::post('/verifikasi/wadir-2/keputusan', [VerifikasiParalelController::class, 'keputusanWadir2']);`
 */
class VerifikasiParalelController extends Controller
{
    /**
     * Menyuntikkan layanan notifikasi dan seluruh layanan domain verifikasi awal melalui DI Laravel.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @param  QueryVerifikasiQueuesService  $queryQueuesService  Penyusun daftar antrean verifikasi.
     * @param  ManageMakPerencanaanService  $manageMakService  Pengelola rekening master MAK (tambah, kunci, buka).
     * @param  AllocateAndSplitMakService  $allocateSplitService  Pelaksana alokasi, penahanan, dan split MAK.
     * @param  ProcessParalelDecisionService  $paralelDecisionService  Pelaksana keputusan Wadir II & PPK awal.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(VerifikasiParalelController::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public QueryVerifikasiQueuesService $queryQueuesService,
        public ManageMakPerencanaanService $manageMakService,
        public AllocateAndSplitMakService $allocateSplitService,
        public ProcessParalelDecisionService $paralelDecisionService
    ) {}

    /**
     * Menampilkan daftar permohonan masuk beserta filter pencarian pada halaman Staf Bidang 2.
     *
     * @param  Request  $request  Query kata kunci atau filter status permohonan.
     * @return View Halaman `verifikasi.bidang_2` dengan koleksi `$permohonanMasuk`.
     *
     * Contoh pemanggilan:
     * `GET /verifikasi/bidang-2`
     */
    public function verifikasiBidang2(Request $request): View
    {
        if (! Auth::user()?->hasPermission('verifikasi.bidang_2_view')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memantau antrean berkas usulan masuk.');
        }

        $permohonanMasuk = $this->queryQueuesService->bidang2Queue($request);

        return view('verifikasi.bidang_2', compact('permohonanMasuk'));
    }

    /**
     * Menampilkan antrean keputusan persetujuan kegiatan Wakil Direktur II.
     *
     * @return View Halaman `verifikasi.wadir_2` dengan variabel `$permohonanAntrean`.
     *
     * Contoh pemanggilan:
     * `GET /verifikasi/wadir-2`
     */
    public function verifikasiWadir2(): View
    {
        if (! Auth::user()?->hasAnyPermission(['verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin melihat antrean persetujuan Wakil Direktur II.');
        }

        $permohonanAntrean = $this->queryQueuesService->wadir2Queue();

        return view('verifikasi.wadir_2', compact('permohonanAntrean'));
    }

    /**
     * Memproses keputusan Wakil Direktur II (ACC Kegiatan / Tolak / Revisi).
     *
     * @param  Request  $request  Payload keputusan Wadir II, catatan alasan, dan memo opsional.
     * @return RedirectResponse Redirect kembali ke antrean verifikasi Wadir II.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/wadir-2/keputusan`
     */
    public function keputusanWadir2(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('verifikasi.wadir_2_decide')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memutuskan persetujuan usulan Wadir II.');
        }

        return $this->paralelDecisionService->decideWadir2($request, $user);
    }

    /**
     * Menampilkan antrean persetujuan awal usulan pengadaan bagi akun PPK terpilih.
     *
     * @return View Halaman `verifikasi.ppk` berisi daftar `$permohonanAntrean`.
     *
     * Contoh pemanggilan:
     * `GET /verifikasi/ppk`
     */
    public function verifikasiPpk(): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('verifikasi.ppk_approve')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin melihat antrean persetujuan awal usulan PPK.');
        }

        $permohonanAntrean = $this->queryQueuesService->ppkAwalQueue($user);

        return view('verifikasi.ppk', compact('permohonanAntrean'));
    }

    /**
     * Memproses persetujuan awal usulan oleh PPK yang dipilih Perencanaan.
     *
     * @param  Request  $request  Payload keputusan PPK (`disetujui`/`ditolak`), alasan, dan memo.
     * @return RedirectResponse Redirect kembali ke halaman verifikasi PPK.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/ppk/keputusan`
     */
    public function keputusanPpkAwal(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('verifikasi.ppk_approve')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin menyetujui atau menolak usulan awal sebagai PPK.');
        }

        return $this->paralelDecisionService->decidePpkAwal($request, $user);
    }

    /**
     * Menampilkan antrean permohonan dan daftar MAK pada antarmuka Bagian Perencanaan.
     *
     * @return View Halaman `verifikasi.perencanaan` beserta antrean, daftar MAK, dan akun PPK aktif.
     *
     * Contoh pemanggilan:
     * `GET /verifikasi/perencanaan`
     */
    public function verifikasiPerencanaan(): View
    {
        if (! Auth::user()?->hasAnyPermission([
            'anggaran.mak_view',
            'anggaran.mak_manage',
            'anggaran.mak_alokasi',
            'anggaran.mak_lock',
            'permohonan.split_mak',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin membuka halaman verifikasi anggaran.');
        }

        return view('verifikasi.perencanaan', $this->queryQueuesService->perencanaanViewData());
    }

    /**
     * Mendaftarkan rekening MAK DIPA baru melalui antarmuka web oleh Bagian Perencanaan.
     *
     * @param  Request  $request  Input formulir penambahan pos anggaran MAK baru.
     * @return RedirectResponse Redirect ke halaman perencanaan dengan notifikasi berhasil.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/perencanaan/mak`
     */
    public function storeMakPerencanaan(Request $request): RedirectResponse
    {
        if (! Auth::user()?->hasPermission('anggaran.mak_manage')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin menambah pos anggaran baru.');
        }

        $mak = $this->manageMakService->storeMak($request);

        return redirect()->route('verifikasi.perencanaan')
            ->with('success', "Pos Anggaran {$mak->kode_mak} ({$mak->uraian_mak}) berhasil ditambahkan ke anggaran kampus.");
    }

    /**
     * Mengunci rekening MAK secara eksklusif oleh Bagian Perencanaan via antarmuka web.
     *
     * @param  AnggaranMAK  $anggaran_mak  Model rekening MAK target penguncian.
     * @return RedirectResponse Redirect kembali ke halaman perencanaan dengan pesan sukses.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/perencanaan/mak/{anggaran_mak}/lock`
     */
    public function lockMakWeb(AnggaranMAK $anggaran_mak): RedirectResponse
    {
        if (! Auth::user()?->hasPermission('anggaran.mak_lock')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengunci pos anggaran.');
        }

        $this->manageMakService->lockMak($anggaran_mak);

        return redirect()->route('verifikasi.perencanaan')
            ->with('success', "Pos Anggaran {$anggaran_mak->kode_mak} berhasil dikunci oleh Bagian Perencanaan.");
    }

    /**
     * Membuka kunci rekening MAK secara eksklusif oleh Bagian Perencanaan via antarmuka web.
     *
     * @param  AnggaranMAK  $anggaran_mak  Model rekening MAK yang hendak dibuka kuncinya.
     * @return RedirectResponse Redirect ke halaman verifikasi Perencanaan.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/perencanaan/mak/{anggaran_mak}/unlock`
     */
    public function unlockMakWeb(AnggaranMAK $anggaran_mak): RedirectResponse
    {
        if (! Auth::user()?->hasPermission('anggaran.mak_lock')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin membuka kunci pos anggaran.');
        }

        $this->manageMakService->unlockMak($anggaran_mak);

        return redirect()->route('verifikasi.perencanaan')
            ->with('success', "Kunci Pos Anggaran {$anggaran_mak->kode_mak} berhasil dibuka oleh Bagian Perencanaan.");
    }

    /**
     * Memproses pemeriksaan ketersediaan MAK, pemilihan akun PPK, dan pengiriman Memo Ketersediaan MAK.
     *
     * @param  Request  $request  Payload keputusan anggaran, kode MAK, nominal alokasi, dan akun PPK awal.
     * @return RedirectResponse Redirect kembali ke halaman perencanaan dengan status keputusan.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/perencanaan/alokasi`
     */
    public function alokasiMakPerencanaan(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('anggaran.mak_alokasi')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengalokasikan anggaran dan menetapkan PPK.');
        }

        return $this->allocateSplitService->allocateMak($request, $user);
    }

    /**
     * Memproses pemecahan (split) permohonan pengadaan berdasarkan pos anggaran MAK.
     *
     * @param  Request  $request  Data surat induk, alasan pemecahan, dan rincian item pecahan MAK.
     * @return RedirectResponse Redirect ke halaman perencanaan atau kembali dengan pesan validasi.
     *
     * Contoh pemanggilan:
     * `POST /verifikasi/perencanaan/split-mak`
     */
    public function splitMakPerencanaan(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('permohonan.split_mak')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memecah usulan berdasarkan pos anggaran.');
        }

        return $this->allocateSplitService->splitMak($request, $user);
    }
}
