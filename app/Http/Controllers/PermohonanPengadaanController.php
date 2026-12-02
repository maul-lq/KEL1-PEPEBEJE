<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller ini bangun untuk mengelola siklus pengajuan permohonan pengadaan
 *             unit kerja, mencakup daftar riwayat, detail pelacakan, pengajuan baru, revisi surat,
 *             pembatalan, serta sinkronisasi kelulusan verifikasi paralel menuju PPBJ.
 */

namespace App\Http\Controllers;

use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\Unit;
use App\Models\User;
use App\Rules\DokumenUploadRule;
use App\Services\Permohonan\QueryFilteredPermohonan;
use App\Services\Permohonan\RevisePermohonanUsulan;
use App\Services\Permohonan\StorePermohonanUsulan;
use App\Services\Permohonan\SyncParalelApprovalPermohonan;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;

/**
 * Mengelola siklus pengajuan usulan surat permohonan pengadaan barang dan jasa oleh unit kerja.
 *
 * Tujuan: mengorkestrasi alur CRUD permohonan, revisi pasca penolakan tanpa pemotongan pagu MAK ganda,
 * serta evaluasi kelulusan paralel ke layanan domain di `app/Services/Permohonan`.
 *
 * Contoh pemanggilan:
 * `$response = app(PermohonanPengadaanController::class)->permohonanIndex($request);`
 */
class PermohonanPengadaanController extends Controller
{
    /**
     * Menginisialisasi dependensi layanan alur permohonan ke dalam controller.
     *
     * @param  StorePermohonanUsulan  $storeUsulan  Layanan penciptaan usulan baru dan inisialisasi verifikasi.
     * @param  RevisePermohonanUsulan  $reviseUsulan  Layanan pembaruan revisi dan penyesuaian saldo MAK.
     * @param  SyncParalelApprovalPermohonan  $syncApproval  Layanan sinkronisasi kelulusan paralel menuju PPBJ.
     * @return void
     */
    public function __construct(
        protected StorePermohonanUsulan $storeUsulan,
        protected RevisePermohonanUsulan $reviseUsulan,
        protected SyncParalelApprovalPermohonan $syncApproval,
    ) {}

    /**
     * Memuat koleksi permohonan pengadaan beserta relasi tracking dan isolasi unit kerja.
     *
     * Tujuan: menyaring usulan agar pengusul tanpa izin `permohonan.view_all` hanya dapat
     * melihat berkas miliknya sendiri serta menyembunyikan surat induk yang sudah digantikan revisi.
     *
     * @param  Request  $request  Permintaan HTTP dari pengguna terautentikasi.
     * @return View Halaman indeks permohonan dengan daftar berkas dan rincian tracking.
     *
     * Contoh pemanggilan:
     * `$view = $this->permohonanIndex($request);`
     */
    public function permohonanIndex(Request $request): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission(['permohonan.view_own', 'permohonan.view_all'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk melihat daftar permohonan pengadaan.');
        }

        $permohonanList = QueryFilteredPermohonan::buildQuery($request, $user)
            ->latest('tanggal_pengajuan')
            ->paginate(15)
            ->withQueryString();
        $units = Unit::all();
        $makList = AnggaranMAK::orderBy('kode_mak')->get();
        $ppkUsers = User::eligibleForPpk()->get();

        return view('permohonan.index', compact('permohonanList', 'user', 'units', 'makList', 'ppkUsers'));
    }

    /**
     * Menampilkan halaman detail lengkap satu surat permohonan beserta riwayat tahapan 8 siklus.
     *
     * @param  string  $id  Nomor surat target (mendukung path ter-encode `%2F`).
     * @return View Halaman detail permohonan.
     *
     * Contoh pemanggilan:
     * `$view = $this->permohonanShow($nomorSurat);`
     */
    public function permohonanShow(string $id): View
    {
        $user = Auth::user();
        if (! $user || ! $user->hasAnyPermission(['permohonan.view_own', 'permohonan.view_all'])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk melihat detail permohonan pengadaan.');
        }

        // menerima nomor surat asli maupun hasil encoding %2F agar nomor surat bertanda garis miring tetap dapat dibuka.
        $candidateIds = array_values(array_unique([$id, urldecode($id), rawurldecode($id)]));

        $permohonan = PermohonanPengadaan::with([
            'unit',
            'user',
            'indukSplit',
            'anakSplit',
            'alokasiMak',
            'verifikasiParalel.user',
            'paketPengadaan.penerimaanBarang.fotoDokumentasi',
            'paketPengadaan.pembayaran.transaksiPencairan',
            'paket.kontrak.penerimaan',
        ])->whereIn('nomor_surat', $candidateIds)
            ->firstOrFail();

        // mencegah IDOR: pemegang permohonan.view_own tanpa view_all hanya boleh membuka detail surat yang ia buat sendiri.
        if (! $user->hasPermission('permohonan.view_all') && (int) $permohonan->id_user !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Anda hanya dapat melihat detail permohonan yang Anda ajukan sendiri.');
        }

        $makList = AnggaranMAK::orderBy('kode_mak')->get();
        $ppkUsers = User::eligibleForPpk()->get();

        return view('permohonan.show', compact('permohonan', 'makList', 'ppkUsers'));
    }

    /**
     * Memvalidasi izin pembuatan permohonan dan menyiapkan daftar unit kerja pada formulir.
     *
     * Tujuan: menolak akses dengan 403 bila pengguna tidak memiliki izin `permohonan.create`
     * agar hanya pengusul berwenang yang dapat membuka formulir pengajuan.
     *
     * @return View Halaman `permohonan.create` dengan variabel `$units`.
     *
     * Contoh pemanggilan:
     * `$view = $this->permohonanCreate();`
     */
    public function permohonanCreate(): View
    {
        if (! Auth::user()?->hasPermission('permohonan.create')) {
            abort(403, 'Akses Ditolak: Peran Anda tidak memiliki izin untuk membuat usulan permohonan.');
        }

        $units = Unit::all();

        return view('permohonan.create', compact('units'));
    }

    /**
     * Memvalidasi dan menyimpan usulan permohonan pengadaan baru beserta berkas KAK dan lampiran.
     *
     * Tujuan: mewajibkan izin `permohonan.create`, memastikan nomor surat unik, lalu mendelegasikan
     * penyimpanan file, inisialisasi verifikasi, dan pengiriman notifikasi ke `StorePermohonanUsulan`.
     *
     * @param  Request  $request  Permintaan POST pengajuan usulan baru.
     * @return RedirectResponse Redirect ke halaman daftar permohonan dengan flash status.
     *
     * Contoh pemanggilan:
     * `$response = $this->storePermohonan($request);`
     */
    public function storePermohonan(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('permohonan.create')) {
            abort(403, 'Akses Ditolak: Peran Anda tidak memiliki izin untuk mengajukan permohonan.');
        }

        $validated = $request->validate([
            'nomor_surat' => ['required', 'string', 'max:100', 'unique:permohonan_pengadaan,nomor_surat'],
            'perihal' => ['required', 'string', 'max:255'],
            'tujuan_pengadaan_ringkas' => ['nullable', 'string', 'max:500'],
            'anggaran_diajukan' => ['required', 'numeric', 'min:1'],
            'kode_unit' => ['required', 'string', 'exists:units,kode_unit'],
            'tanggal_pengajuan' => ['nullable', 'date'],
            'dokumen_lampiran' => ['nullable', 'array', 'max:5'],
            'dokumen_lampiran.*' => ['nullable', 'file', 'max:15360', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg'],
            'file_surat_permohonan' => ['nullable', DokumenUploadRule::pdfOnly()],
            'file_kak' => ['nullable', DokumenUploadRule::pdfOnly()],
            'file_spesifikasi_teknis' => ['nullable', DokumenUploadRule::pdfOnly()],
        ]);

        $permohonan = $this->storeUsulan->execute($request, $user, $validated);

        $redirectRoute = $user->hasAnyPermission(['permohonan.view_own', 'permohonan.view_all'])
            ? 'permohonan.index'
            : 'dashboard';

        return redirect()->route($redirectRoute)->with(
            'success',
            "Usulan permohonan nomor {$permohonan->nomor_surat} berhasil diajukan ke Bagian Perencanaan untuk penentuan pos anggaran dan penetapan PPK."
        );
    }

    /**
     * Menjalankan logika revisi in-place atau migrasi nomor surat baru sambil mewarisi persetujuan aman.
     *
     * Tujuan: menjaga agar alokasi MAK yang sudah terpotong di Perencanaan serta persetujuan PPK
     * atau Wadir II yang belum menolak tetap terawat tanpa pemotongan saldo pagu MAK ganda.
     *
     * @param  Request  $request  Permintaan HTTP berisi nomor surat lama, perubahan field, dan unggahan baru.
     * @return RedirectResponse Redirect menuju daftar permohonan dengan nomor revisi terbaru.
     *
     * Contoh pemanggilan:
     * `$response = $this->revisiPermohonan($request);`
     */
    public function revisiPermohonan(Request $request): RedirectResponse
    {
        $user = Auth::user();
        if (! $user || ! $user->hasPermission('permohonan.revisi')) {
            abort(403, 'Akses Ditolak: Peran Anda tidak memiliki izin untuk mengajukan revisi permohonan.');
        }

        $validated = $request->validate([
            'nomor_surat_lama' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'nomor_surat_baru' => ['nullable', 'string', 'max:100'],
            'perihal' => ['required', 'string', 'max:255'],
            'tujuan_pengadaan_ringkas' => ['nullable', 'string', 'max:500'],
            'anggaran_diajukan' => ['required', 'numeric', 'min:1'],
            'keterangan_revisi' => ['nullable', 'string'],
            'file_kak' => ['nullable', DokumenUploadRule::pdfOnly()],
            'dokumen_lampiran' => ['nullable', 'array', 'max:5'],
            'dokumen_lampiran.*' => ['nullable', 'file', 'max:15360', 'mimes:pdf,doc,docx,xls,xlsx,png,jpg,jpeg'],
        ]);

        return $this->reviseUsulan->execute($request, $user, $validated);
    }

    /**
     * Memvalidasi kepemilikan atau izin hapus lalu menjalankan cascade delete permohonan dalam transaksi DB.
     *
     * Tujuan: membatasi penghapusan mandiri oleh pemilik (`permohonan.create`) hanya pada status Diajukan
     * sebelum penetapan MAK atau setelah Selesai agar alokasi anggaran dan proses berjalan tetap aman.
     *
     * @param  string  $id  Nomor surat permohonan target penghapusan.
     * @return RedirectResponse|JsonResponse Redirect ke daftar permohonan atau respons JSON bila diminta klien.
     *
     * Contoh pemanggilan:
     * `$response = $this->destroyPermohonan($nomorSurat);`
     */
    public function destroyPermohonan(string $id): RedirectResponse|JsonResponse
    {
        $user = Auth::user();
        // cek variasi urldecode karena nomor surat dinas sering memuat tanda garis miring (/).
        $permohonan = PermohonanPengadaan::where('nomor_surat', $id)
            ->orWhere('nomor_surat', urldecode($id))
            ->orWhere('nomor_surat', rawurldecode($id))
            ->firstOrFail();

        $canDeleteAny = $user && $user->hasPermission('permohonan.delete');

        if (! $canDeleteAny) {
            // hanya pemegang permohonan.delete (admin) yang boleh menghapus surat user lain; user biasa hanya boleh menghapus surat miliknya sendiri.
            if (! $user || ! $user->hasPermission('permohonan.create') || (int) $permohonan->id_user !== (int) $user->id_user) {
                abort(403, 'Akses Ditolak: Anda hanya dapat membatalkan permohonan milik sendiri.');
            }

            // menolak penghapusan di tengah proses supaya pemotongan MAK, persetujuan paralel, dan paket yang aktif tidak rusak.
            if (! $permohonan->canBeDeletedByOwner()) {
                abort(403, 'Akses Ditolak: Permohonan yang telah diverifikasi atau diproses paket tidak dapat dibatalkan.');
            }
        }

        $nomor = $permohonan->nomor_surat;

        DB::transaction(function () use ($permohonan) {
            $permohonan->cascadeDelete();
        });

        AuditLog::catat(
            $user->id_user,
            'HAPUS_PERMOHONAN',
            'permohonan_pengadaan',
            $nomor,
            null,
            'dihapus',
            "Pembatalan dan penghapusan usulan permohonan nomor {$nomor} oleh {$user->nama}"
        );

        $successMessage = "Usulan permohonan nomor {$nomor} berhasil dibatalkan dan dihapus.";

        if (request()->expectsJson()) {
            return response()->json([
                'status' => 'success',
                'message' => $successMessage,
            ]);
        }

        return redirect()->route('permohonan.index')->with('success', $successMessage);
    }

    /**
     * Melakukan sinkronisasi otomatis status usulan yang telah lolos seluruh syarat verifikasi paralel.
     *
     * Tujuan: mengevaluasi pola AND-join (MAK Perencanaan tersedia + ACC Wadir 2 + ACC PPK)
     * agar usulan yang sudah memenuhi tiga syarat tersebut langsung naik ke status `disetujui`.
     *
     * @return void
     *
     * Contoh pemanggilan:
     * `app(PermohonanPengadaanController::class)->syncAllPermohonanDisetujuiParalel();`
     */
    public function syncAllPermohonanDisetujuiParalel(): void
    {
        $this->syncApproval->syncAll();
    }
}
