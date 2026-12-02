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
        $query = PermohonanPengadaan::with(['unit', 'user', 'indukSplit', 'verifikasiParalel', 'paketPengadaan.penerimaanBarang.fotoDokumentasi'])
            ->withoutArchived(); // kecualikan arsip revisi maupun berkas induk yang telah dipecah agar daftar pemantauan bebas duplikat.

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
        // hanya memuat usulan aktif berpagu > 0 yang sudah selesai ditetapkan pos anggarannya oleh Perencanaan agar berkas pecahan mentah tidak bocor lebih awal.
        return PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'indukSplit', 'verifikasiParalel'])
            ->withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->where(function ($q) {
                $q->where('status_anggaran', 'tersedia')
                    ->orWhereHas('alokasiMak');
            })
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
        return PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'indukSplit', 'verifikasiParalel'])
            ->withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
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
        // memuat usulan baru, revisi, ditahan, maupun berkas pecahan (cek_mak_perencanaan) yang menunggu penetapan pos anggaran, PPK, dan memo.
        $permohonanAntrean = PermohonanPengadaan::with(['unit', 'user', 'ppkAwal', 'indukSplit', 'verifikasiParalel.user', 'anggaranMak'])
            ->withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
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
                        ->where(fn ($belum) => $belum->whereNull('kode_mak')
                            ->orWhere('kode_mak', '')
                            ->orWhere('status_anggaran', '!=', 'tersedia'));
                });
            })
            ->latest('tanggal_pengajuan')
            ->get();

        // hanya menampilkan berkas aktif yang penetapan pos anggaran dan PPK-nya sudah disahkan (status_anggaran = tersedia).
        $permohonanSudahMak = PermohonanPengadaan::with(['unit', 'user', 'anggaranMak', 'ppkAwal', 'indukSplit', 'verifikasiParalel.user'])
            ->withoutArchived()
            ->whereNotNull('kode_mak')
            ->where('kode_mak', '!=', '')
            ->where('status_anggaran', 'tersedia')
            ->whereNotIn('status_permohonan', [
                PermohonanPengadaan::STATUS_DITOLAK,
                PermohonanPengadaan::STATUS_DIAJUKAN,
                'draft',
                PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
                PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
                'hold',
            ])
            ->latest('updated_at')
            ->get();

        $makList = AnggaranMAK::orderBy('kode_mak')->get();
        $ppkUsers = User::eligibleForPpk()->get();

        return compact('permohonanAntrean', 'permohonanSudahMak', 'makList', 'ppkUsers');
    }
}
