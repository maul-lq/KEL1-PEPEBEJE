<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyaring kueri daftar surat permohonan pengadaan berdasarkan kata kunci pencarian,
 *             pemisahan status pra/pasca-MAK, jenis pengadaan, dan tanggal pengajuan.
 */

namespace App\Services\Permohonan;

use App\Models\PermohonanPengadaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Membangun kueri Eloquent daftar permohonan lengkap dengan isolasi RBAC dan penyaringan filter UI.
 *
 * Tujuan: mengekstrak penyaringan kompleks (`diajukan` pra-MAK vs `reviu_paralel` pasca-MAK,
 * `ilike` PostgreSQL vs `like` SQLite, dan validasi tanggal YYYY-MM-DD) dari controller.
 *
 * Contoh pemanggilan:
 * `$query = QueryFilteredPermohonan::buildQuery($request, $user);`
 */
final class QueryFilteredPermohonan
{
    /**
     * Membangun kueri dasar daftar permohonan dengan relasi tracking dan seluruh filter query string aktif.
     *
     * @param  Request  $request  Permintaan HTTP berisi parameter pencarian, status, jenis, dan tanggal.
     * @param  User  $user  Pengguna terautentikasi untuk isolasi scope kepemilikan RBAC.
     * @return Builder Query builder siap dipaginasi ke tampilan tracking permohonan.
     *
     * Contoh pemanggilan:
     * `$permohonanList = QueryFilteredPermohonan::buildQuery($request, $user)->latest('tanggal_pengajuan')->paginate(15)->withQueryString();`
     */
    public static function buildQuery(Request $request, User $user): Builder
    {
        $query = PermohonanPengadaan::with([
            'unit',
            'user',
            'verifikasiParalel.user',
            'suratAsalRevisi',
            'indukSplit',
            'anakSplit',
            'alokasiMak.anggaranMak',
            'paketPengadaan.reviuDokumen',
            'paketPengadaan.kontrakSpk',
            'paketPengadaan.penerimaanBarang.fotoDokumentasi',
            'paketPengadaan.pembayaran.transaksiPencairan',
            'paketPengadaan.reminders',
        ])
            ->withoutArchived() // menyembunyikan arsip revisi maupun berkas induk terpecah supaya daftar aktif hanya memuat berkas yang berjalan.
            ->forUser($user);

        // mendukung pencarian server-side via parameter q maupun keyword yang case-insensitive di PostgreSQL (ilike) dan SQLite (like).
        $search = trim((string) ($request->filled('q') ? $request->input('q') : $request->input('keyword', '')));
        if ($search !== '') {
            $likeOperator = DB::connection()->getDriverName() === 'pgsql' ? 'ilike' : 'like';
            $query->where(function ($q) use ($search, $likeOperator) {
                $q->where('nomor_surat', $likeOperator, "%{$search}%")
                    ->orWhere('judul_pengadaan', $likeOperator, "%{$search}%")
                    ->orWhere('tujuan_pengadaan_ringkas', $likeOperator, "%{$search}%")
                    ->orWhereHas('unit', fn ($unitQuery) => $unitQuery->where('nama_unit', $likeOperator, "%{$search}%"));
            });
        }

        // memisahkan permohonan yang belum ditetapkan pos anggarannya (Diajukan) dari yang sudah masuk pemeriksaan anggaran atau persetujuan (Dalam Proses).
        if ($request->filled('status') && $request->input('status') !== 'all') {
            $statusFilter = strtolower(trim((string) $request->input('status')));
            $preMakLegacyStatuses = [
                PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            ];
            match ($statusFilter) {
                'diajukan' => $query->where(function ($sub) use ($preMakLegacyStatuses) {
                    $sub->whereIn('status_permohonan', [
                        PermohonanPengadaan::STATUS_DIAJUKAN,
                        'draft',
                    ])->orWhere(function ($legacyPreMak) use ($preMakLegacyStatuses) {
                        $legacyPreMak->whereIn('status_permohonan', $preMakLegacyStatuses)
                            ->where(fn ($noMak) => $noMak->whereNull('kode_mak')->orWhere('kode_mak', ''))
                            ->whereDoesntHave('alokasiMak')
                            ->whereDoesntHave('paketPengadaan')
                            ->whereDoesntHave('verifikasiParalel', fn ($vp) => $vp->whereNotIn('status_keputusan', ['menunggu', '']));
                    });
                }),
                'reviu_paralel' => $query->where(function ($sub) use ($preMakLegacyStatuses) {
                    $sub->whereIn('status_permohonan', [
                        PermohonanPengadaan::STATUS_REVIU_PARALEL,
                        PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                        PermohonanPengadaan::STATUS_PENDING_ANGGARAN,
                        'hold',
                    ])->orWhere(function ($postMak) use ($preMakLegacyStatuses) {
                        $postMak->whereIn('status_permohonan', $preMakLegacyStatuses)
                            ->where(function ($hasProgress) {
                                $hasProgress->where(fn ($makFilled) => $makFilled->whereNotNull('kode_mak')->where('kode_mak', '!=', ''))
                                    ->orWhereHas('alokasiMak')
                                    ->orWhereHas('paketPengadaan')
                                    ->orWhereHas('verifikasiParalel', fn ($vp) => $vp->whereNotIn('status_keputusan', ['menunggu', '']));
                            });
                    });
                }),
                'perlu_revisi', 'revisi' => $query->whereIn('status_permohonan', ['perlu_revisi', 'revisi']),
                'disetujui' => $query->whereIn('status_permohonan', [
                    PermohonanPengadaan::STATUS_DISETUJUI,
                    PermohonanPengadaan::STATUS_DIPROSES_PPBJ,
                    'paket_terdaftar',
                    'disetujui_wadir2_dan_ppk',
                ]),
                'selesai' => $query->whereIn('status_permohonan', [
                    PermohonanPengadaan::STATUS_SELESAI,
                    'sp2d_lunas',
                    'cair',
                ]),
                default => $query->where('status_permohonan', $statusFilter),
            };
        }

        // mendukung parameter jenis maupun type pada jenis_pengadaan_split ataupun paket pengadaan terkait.
        $jenisFilter = trim((string) ($request->filled('jenis') ? $request->input('jenis') : $request->input('type', '')));
        if ($jenisFilter !== '' && $jenisFilter !== 'all') {
            $query->where(function ($q) use ($jenisFilter) {
                $q->where('jenis_pengadaan_split', $jenisFilter)
                    ->orWhereHas('paketPengadaan', fn ($pq) => $pq->where('jenis_pengadaan', $jenisFilter));
            });
        }

        // menyaring tanggal pengajuan hanya jika format YYYY-MM-DD valid agar PostgreSQL tidak melempar kesalahan sintaks tipe date.
        if ($request->filled('tanggal')) {
            $tanggalFilter = trim((string) $request->input('tanggal'));
            if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $tanggalFilter) === 1) {
                $query->whereDate('tanggal_pengajuan', $tanggalFilter);
            }
        }

        return $query;
    }
}
