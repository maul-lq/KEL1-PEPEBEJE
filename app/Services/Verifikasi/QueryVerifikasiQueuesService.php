<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun data antrean dan pencarian untuk seluruh antarmuka verifikasi awal (Bidang II, Wadir II, PPK awal, dan Perencanaan).
 */

namespace App\Services\Verifikasi;

use App\Models\AnggaranMAK;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Kueri Antrean Verifikasi Awal
 *
 * Memisahkan pembangunan query antrean Bidang II, Wadir II, PPK terpilih, serta Perencanaan (MAK & PPK)
 * dari `VerifikasiParalelController` tanpa mengubah struktur variabel yang dikirim ke masing-masing Blade.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Koleksi `PermohonanPengadaan` atau array variabel lengkap untuk view verifikasi.
 *
 * Contoh pemanggilan:
 * `$permohonanMasuk = app(QueryVerifikasiQueuesService::class)->bidang2Queue($request);`
 */
class QueryVerifikasiQueuesService
{
    /**
     * Mengambil daftar usulan masuk untuk Staf Bidang II beserta pencarian case-insensitive lintas driver database.
     *
     * @param  Request  $request  Query `keyword` dan `status` opsional.
     * @return Collection<int, PermohonanPengadaan> Koleksi permohonan masuk Bidang II.
     *
     * Contoh pemanggilan:
     * `$permohonanMasuk = $queryService->bidang2Queue($request);`
     */
    public function bidang2Queue(Request $request): Collection
    {
        $query = PermohonanPengadaan::with(['unit', 'user', 'verifikasiParalel', 'paketPengadaan.penerimaanBarang.fotoDokumentasi'])
            ->where('status_permohonan', '!=', 'digantikan_oleh_revisi'); // kecualikan surat lama yang telah digantikan revisi agar daftar pemantauan bebas duplikat.

        if ($request->filled('keyword')) {
            $keyword = trim((string) $request->keyword);
            if ($keyword !== '') {
                $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
                $query->where(function ($q) use ($keyword, $likeOperator) {
                    // pakai operator ilike di PostgreSQL agar pencarian tetap case-insensitive tanpa memanggil kolom virtual perihal.
                    $q->where('nomor_surat', $likeOperator, "%{$keyword}%")
                        ->orWhere('judul_pengadaan', $likeOperator, "%{$keyword}%")
                        ->orWhere('tujuan_pengadaan_ringkas', $likeOperator, "%{$keyword}%");
                });
            }
        }

        if ($request->filled('status') && $request->status !== 'Semua') {
            $query->where('status_permohonan', $request->status);
        }

        return $query->latest('tanggal_pengajuan')->get();
    }

    /**
     * Mengambil antrean keputusan persetujuan kegiatan untuk Wakil Direktur II pasca penetapan MAK.
     *
     * @return Collection<int, PermohonanPengadaan> Antrean usulan tahap persetujuan awal Wadir II.
     *
     * Contoh pemanggilan:
     * `$permohonanAntrean = $queryService->wadir2Queue();`
     */
    public function wadir2Queue(): Collection
    {
        // hanya memuat usulan yang sudah selesai diperiksa Bagian Perencanaan agar verifikasi paralel Wadir 2 dan PPK berjalan berurutan pasca-MAK.
        return PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'verifikasiParalel'])
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->latest('tanggal_pengajuan')
            ->get();
    }

    /**
     * Mengambil antrean persetujuan awal usulan yang ditugaskan khusus ke akun PPK tertentu.
     *
     * @param  User  $user  Akun PPK aktif (`id_user_ppk_awal`).
     * @return Collection<int, PermohonanPengadaan> Daftar usulan terisolasi untuk PPK tersebut.
     *
     * Contoh pemanggilan:
     * `$permohonanAntrean = $queryService->ppkAwalQueue($user);`
     */
    public function ppkAwalQueue(User $user): Collection
    {
        return PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'verifikasiParalel'])
            ->where('id_user_ppk_awal', $user->id_user)
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->latest('tanggal_pengajuan')
            ->get();
    }

    /**
     * Menyiapkan seluruh antrean belum ber-MAK, daftar sudah ber-MAK, daftar rekening MAK, dan kandidat PPK aktif.
     *
     * @return array<string, mixed> Array berisi `permohonanAntrean`, `permohonanSudahMak`, `makList`, dan `ppkUsers`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->perencanaanViewData();`
     */
    public function perencanaanViewData(): array
    {
        // pisahkan antrean usulan yang belum memperoleh alokasi MAK atau kembali untuk pemeriksaan anggaran pasca-revisi/ditahan.
        $permohonanAntrean = PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'verifikasiParalel.user', 'anggaranMak'])
            ->where(function ($q) {
                $q->whereIn('status_permohonan', [
                    PermohonanPengadaan::STATUS_DIAJUKAN,
                    'draft',
                    PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                    PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
                    PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
                    'hold',
                ])->orWhere(function ($legacy) {
                    $legacy->where('status_permohonan', PermohonanPengadaan::STATUS_REVIU_PARALEL)
                        ->where(fn ($noMak) => $noMak->whereNull('kode_mak')->orWhere('kode_mak', ''));
                });
            })
            ->latest('tanggal_pengajuan')
            ->get();

        // pisahkan usulan yang sudah memiliki kode MAK untuk keperluan audit/monitoring.
        $permohonanSudahMak = PermohonanPengadaan::with(['unit', 'user', 'anggaranMak', 'ppkAwal', 'verifikasiParalel.user'])
            ->whereNotNull('kode_mak')
            ->where('kode_mak', '!=', '')
            ->whereNotIn('status_permohonan', [
                PermohonanPengadaan::STATUS_DITOLAK,
                'digantikan_oleh_revisi',
            ])
            ->latest('updated_at')
            ->get();

        $makList = AnggaranMAK::orderBy('kode_mak')->get();
        $ppkUsers = User::eligibleForPpk()->get();

        return compact('permohonanAntrean', 'permohonanSudahMak', 'makList', 'ppkUsers');
    }
}
