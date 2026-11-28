<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller PaketPengadaanController yang mengatur endpoint HTTP registrasi, pemecahan jenis, Belanja Langsung, perbaikan, dan mutasi PPK melalui layanan domain Paket.
 */

namespace App\Http\Controllers;

use App\Models\PermohonanPengadaan;
use App\Services\Paket\ManagePaketWorkflowActionsService;
use App\Services\Paket\QueryPaketPengadaanService;
use App\Services\Paket\StoreAndUpdatePaketService;
use App\Services\PengadaanNotificationService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

/**
 * Controller Manajemen Paket Pengadaan (PaketPengadaanController)
 *
 * Menyediakan lapisan gerbang otorisasi RBAC dan delegasi rute `/paket-pengadaan/*` ke layanan domain Paket
 * sambil mempertahankan seluruh metode alias resource (`index`, `create`, `store`, `show`, `edit`, `update`).
 *
 * Parameter konstruktor: Layanan notifikasi dan tiga layanan domain Paket Pengadaan.
 * Nilai kembali         : View halaman paket atau RedirectResponse hasil pemrosesan aksi paket.
 *
 * Contoh pemanggilan:
 * `Route::post('/paket-pengadaan', [PaketPengadaanController::class, 'storePaket'])->middleware('role:ppbj');`
 */
class PaketPengadaanController extends Controller
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan dan tiga layanan domain paket melalui DI Laravel.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @param  QueryPaketPengadaanService  $queryService  Penyusun query dan view data paket pengadaan.
     * @param  StoreAndUpdatePaketService  $storeUpdateService  Pelaksana registrasi dan perbaikan paket beserta sinkronisasi MAK.
     * @param  ManagePaketWorkflowActionsService  $actionsService  Pelaksana split jenis, belanja langsung, dan alih PPK.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(PaketPengadaanController::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService,
        public QueryPaketPengadaanService $queryService,
        public StoreAndUpdatePaketService $storeUpdateService,
        public ManagePaketWorkflowActionsService $actionsService
    ) {}

    /**
     * Menampilkan daftar paket pengadaan terisolasi sesuai peran, daftar permohonan siap dipaketkan, serta paket perbaikan.
     *
     * @param  Request  $request  Query pencarian `q`/`search` serta filter `status`, `jalur_routing`, dan `jenis_pengadaan`.
     * @return View Mengembalikan tampilan Blade `paket.index`.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan?jalur_routing=pp_50jt_sd_200jt`
     */
    public function paketIndex(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission([
            'paket.create',
            'paket.view_all',
            'paket.view_assigned',
            'paket.reassign_ppk',
            'permohonan.split_jenis',
            'reviu.pp',
            'reviu.ppk',
            'spk.create',
            'pp.monitoring_aktivitas',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin membuka daftar paket pengadaan.');
        }

        return view('paket.index', $this->queryService->indexViewData($request, $user));
    }

    /**
     * Menyediakan metode alias `index` yang meneruskan langsung ke `paketIndex`.
     *
     * @param  Request  $request  Objek request beserta query filter.
     * @return View Tampilan Blade `paket.index`.
     *
     * Contoh pemanggilan:
     * `$controller->index($request);`
     */
    public function index(Request $request): View
    {
        return $this->paketIndex($request);
    }

    /**
     * Memecah satu surat permohonan disetujui menjadi surat anak baru berdasarkan jenis pengadaan.
     *
     * @param  Request  $request  Payload surat induk, nomor surat baru unik, judul, jenis split, pagu pecahan, dan alasan.
     * @return RedirectResponse Mengarahkan kembali ke `paket.index` setelah surat pecahan dan log audit tersimpan.
     *
     * Contoh pemanggilan:
     * `POST /paket-pengadaan/split-jenis`
     */
    public function splitJenisPpbj(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('permohonan.split_jenis')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memecah usulan berdasarkan jenis pengadaan.');
        }

        return $this->actionsService->splitJenisPpbj($request, $user);
    }

    /**
     * Menyiapkan halaman pembuatan paket baru beserta daftar permohonan ACC penuh, PPK, PP, dan vendor.
     *
     * @return View Mengembalikan tampilan Blade `paket.create`.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan/create`
     */
    public function paketCreate(): View
    {
        if (! Auth::user()?->hasPermission('paket.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin membuat paket pengadaan.');
        }

        return view('paket.create', $this->queryService->createViewData());
    }

    /**
     * Menyediakan metode alias `create` yang meneruskan langsung ke `paketCreate`.
     *
     * @return View Tampilan Blade `paket.create`.
     *
     * Contoh pemanggilan:
     * `$controller->create();`
     */
    public function create(): View
    {
        return $this->paketCreate();
    }

    /**
     * Menyimpan paket pengadaan baru, menyinkronkan selisih nilai HPS ke saldo MAK, dan menetapkan routing.
     *
     * @param  Request  $request  Data kode paket, permohonan asal, jenis/metode pengadaan, nilai HPS > 0, dan penugasan pejabat.
     * @return RedirectResponse Redirect ke `paket.index` jika berhasil atau kembali dengan pesan validasi saldo MAK.
     *
     * Contoh pemanggilan:
     * `POST /paket-pengadaan`
     */
    public function storePaket(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin menyimpan paket pengadaan.');
        }

        return $this->storeUpdateService->storePaket($request, $user);
    }

    /**
     * Menyediakan metode alias `store` yang meneruskan langsung ke `storePaket`.
     *
     * @param  Request  $request  Payload pendaftaran paket baru.
     * @return RedirectResponse Hasil redirect dari `storePaket`.
     *
     * Contoh pemanggilan:
     * `$controller->store($request);`
     */
    public function store(Request $request): RedirectResponse
    {
        return $this->storePaket($request);
    }

    /**
     * Mencatat pelaksanaan Belanja Langsung (<= Rp50 juta) dengan kwitansi dan rekanan inline tanpa Kontrak/SPK.
     *
     * @param  Request  $request  Payload kwitansi belanja langsung, legalitas vendor opsional, harga akhir, dan jadwal pengiriman.
     * @return RedirectResponse Redirect ke `paket.index` setelah reminder dibangkitkan.
     *
     * Contoh pemanggilan:
     * `POST /paket-pengadaan/belanja-langsung`
     */
    public function storeBelanjaLangsungWeb(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mencatat pelaksanaan Belanja Langsung.');
        }

        return $this->actionsService->executeBelanjaLangsung($request, $user);
    }

    /**
     * Menyediakan metode alias `belanjaLangsung` yang meneruskan langsung ke `storeBelanjaLangsungWeb`.
     *
     * @param  Request  $request  Payload eksekusi Belanja Langsung.
     * @return RedirectResponse Hasil redirect dari `storeBelanjaLangsungWeb`.
     *
     * Contoh pemanggilan:
     * `$controller->belanjaLangsung($request);`
     */
    public function belanjaLangsung(Request $request): RedirectResponse
    {
        return $this->storeBelanjaLangsungWeb($request);
    }

    /**
     * Mengalihkan penugasan PPK pada suatu paket ke akun PPK aktif lain dan memberi tahu PPK pengganti.
     *
     * @param  Request  $request  Payload kode paket, ID user PPK tujuan, dan alasan pengalihan tugas.
     * @return RedirectResponse Redirect ke `paket.index` dengan konfirmasi pengalihan PPK.
     *
     * Contoh pemanggilan:
     * `POST /paket-pengadaan/reassign-ppk`
     */
    public function reassignPpkWeb(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.reassign_ppk')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengalihkan penugasan PPK.');
        }

        return $this->actionsService->reassignPpk($request, $user);
    }

    /**
     * Menyediakan metode alias `reassignPpk` yang meneruskan langsung ke `reassignPpkWeb`.
     *
     * @param  Request  $request  Payload mutasi PPK.
     * @return RedirectResponse Hasil redirect dari `reassignPpkWeb`.
     *
     * Contoh pemanggilan:
     * `$controller->reassignPpk($request);`
     */
    public function reassignPpk(Request $request): RedirectResponse
    {
        return $this->reassignPpkWeb($request);
    }

    /**
     * Menampilkan formulir revisi dokumen pengadaan oleh PPBJ untuk paket yang dikembalikan PP atau PPK.
     *
     * @param  string  $id  Nomor paket (`nomor_paket`).
     * @return View Mengembalikan tampilan Blade `paket.edit`.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan/{id}/edit`
     */
    public function paketEdit(string $id): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk mengubah dokumen pengadaan.');
        }

        return view('paket.edit', $this->queryService->editViewData($id));
    }

    /**
     * Menyediakan metode alias `edit` yang meneruskan langsung ke `paketEdit`.
     *
     * @param  string  $id  Nomor paket pengadaan target.
     * @return View Tampilan Blade `paket.edit`.
     *
     * Contoh pemanggilan:
     * `$controller->edit($nomorPaket);`
     */
    public function edit(string $id): View
    {
        return $this->paketEdit($id);
    }

    /**
     * Memperbarui dokumen paket hasil perbaikan PPBJ dan menyelaraskan selisih HPS terhadap saldo MAK.
     *
     * @param  Request  $request  Payload pembaruan nama, metode, HPS > 0, vendor, dan pejabat pelaksana.
     * @param  string  $id  Nomor paket target perbaikan.
     * @return RedirectResponse Redirect ke `paket.index` setelah perbaikan dan notifikasi penugasan dikirim.
     *
     * Contoh pemanggilan:
     * `PUT /paket-pengadaan/{id}`
     */
    public function paketUpdate(Request $request, string $id): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.create')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses untuk memperbarui paket pengadaan.');
        }

        return $this->storeUpdateService->updatePaket($request, $id, $user);
    }

    /**
     * Menyediakan metode alias `update` yang meneruskan langsung ke `paketUpdate`.
     *
     * @param  Request  $request  Payload pembaruan paket.
     * @param  string  $id  Nomor paket target.
     * @return RedirectResponse Hasil redirect dari `paketUpdate`.
     *
     * Contoh pemanggilan:
     * `$controller->update($request, $nomorPaket);`
     */
    public function update(Request $request, string $id): RedirectResponse
    {
        return $this->paketUpdate($request, $id);
    }

    /**
     * Menampilkan rincian lengkap siklus paket pengadaan setelah memverifikasi izin `PaketPengadaanPolicy::view`.
     *
     * @param  Request  $request  Request detail paket dari pengguna aktif.
     * @param  string  $id  Nomor paket target.
     * @return View Tampilan Blade `paket.show` atau gagal 403 bila Policy menolak.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan/{id}`
     */
    public function paketShow(Request $request, string $id): View
    {
        return view('paket.show', $this->queryService->showViewData($id, Auth::user()));
    }

    /**
     * Menyediakan metode alias `show` yang meneruskan langsung ke `paketShow`.
     *
     * @param  Request  $request  Objek request detail paket.
     * @param  string  $id  Nomor paket target.
     * @return View Tampilan Blade `paket.show`.
     *
     * Contoh pemanggilan:
     * `$controller->show($request, $nomorPaket);`
     */
    public function show(Request $request, string $id): View
    {
        return $this->paketShow($request, $id);
    }

    /**
     * Menampilkan halaman mandiri pemecahan permohonan berdasarkan jenis pengadaan bagi PPBJ.
     *
     * @return View Mengembalikan tampilan Blade `paket.split_jenis`.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan/split-jenis`
     */
    public function splitJenisCreate(): View
    {
        if (! Auth::user()?->hasPermission('permohonan.split_jenis')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin memecah usulan berdasarkan jenis pengadaan.');
        }

        $permohonanDisetujui = PermohonanPengadaan::where('status_permohonan', PermohonanPengadaan::STATUS_DISETUJUI)->get();

        return view('paket.split_jenis', compact('permohonanDisetujui'));
    }

    /**
     * Menampilkan halaman mandiri pengalihan penugasan PPK dengan menyaring paket sesuai cakupan akses pengguna.
     *
     * @param  Request  $request  Request halaman alih tugas PPK.
     * @return View Tampilan Blade `paket.reassign`.
     *
     * Contoh pemanggilan:
     * `GET /paket-pengadaan/reassign-ppk`
     */
    public function reassignPpkCreate(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('paket.reassign_ppk')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengalihkan penugasan PPK.');
        }

        return view('paket.reassign', $this->queryService->reassignViewData($user));
    }

    /**
     * Menyelaraskan status permohonan yang sudah memiliki MAK serta persetujuan Wadir 2 dan PPK ke status disetujui.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller->syncAllPermohonanDisetujuiParalel();`
     */
    public function syncAllPermohonanDisetujuiParalel(): void
    {
        $this->queryService->syncAllPermohonanDisetujuiParalel();
    }
}
