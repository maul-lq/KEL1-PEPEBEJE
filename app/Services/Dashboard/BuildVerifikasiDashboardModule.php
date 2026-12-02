<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun modul dashboard Bidang II, Perencanaan (MAK/DIPA), dan Wakil Direktur II berbasis RBAC kumulatif.
 */

namespace App\Services\Dashboard;

use App\Models\AnggaranMAK;
use App\Models\MemoBayar;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\DB;

/**
 * Penyusun Modul Dashboard Verifikasi Awal & Anggaran
 *
 * Menyatukan pembangunan data modul Bidang II (`verifikasi_bidang2`), Bagian Perencanaan (`perencanaan`),
 * serta Wakil Direktur II (`verifikasi_wadir2`) tanpa pencabangan role eksklusif.
 *
 * Parameter konstruktor: `FormatCompactRupiah $rupiahFormatter` — pemformat nominal Rupiah ringkas kartu KPI.
 * Nilai kembali         : Payload `$data` dashboard yang diperkaya ketiga modul verifikasi bila diizinkan.
 *
 * Contoh pemanggilan:
 * `$data = app(BuildVerifikasiDashboardModule::class)->append($user, $data);`
 */
class BuildVerifikasiDashboardModule
{
    /**
     * Mengikat layanan pemformat nominal Rupiah untuk metrik pagu DIPA.
     *
     * @param  FormatCompactRupiah  $rupiahFormatter  Pemformat string nominal Rupiah ringkas.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$builder = app(BuildVerifikasiDashboardModule::class);`
     */
    public function __construct(
        public FormatCompactRupiah $rupiahFormatter
    ) {}

    /**
     * Menambahkan seluruh modul verifikasi awal dan perencanaan anggaran yang sesuai izin RBAC pengguna.
     *
     * @param  User  $user  Pengguna aktif yang dievaluasi izin RBAC-nya.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard terbarui.
     *
     * Contoh pemanggilan:
     * `$data = $builder->append($user, $data);`
     */
    public function append(User $user, array $data): array
    {
        $data = $this->appendBidang2($user, $data);
        $data = $this->appendPerencanaan($user, $data);

        return $this->appendWadir2($user, $data);
    }

    /**
     * Menyusun antrean telaah dan statistik pemantauan berkas masuk Staf Bidang II.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `verifikasi_bidang2`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendBidang2($user, $data);`
     */
    private function appendBidang2(User $user, array $data): array
    {
        if (! $user->hasPermission('verifikasi.bidang_2_view')) {
            return $data;
        }

        $data['active_modules'][] = 'verifikasi_bidang2';
        $data['stats'] = array_merge($data['stats'], [
            'menunggu_telaah' => PermohonanPengadaan::withoutArchived()->whereIn('status_permohonan', [
                'diajukan',
                PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            ])->count(),
            'reviu_paralel' => PermohonanPengadaan::withoutArchived()->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])->count(),
            'bidang2_disetujui' => PermohonanPengadaan::withoutArchived()->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj', 'selesai'])->count(),
            'total_berkas' => PermohonanPengadaan::withoutArchived()->count(),
        ]);

        $data['antrean_telaah'] = PermohonanPengadaan::with(['unit', 'user'])
            ->withoutArchived()
            ->whereIn('status_permohonan', [
                'diajukan',
                PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
            ])
            ->latest('tanggal_pengajuan')
            ->take(6)
            ->get();

        $data['bidang2_recent'] = PermohonanPengadaan::with(['unit', 'user'])
            ->withoutArchived()
            ->latest('updated_at')
            ->take(10)
            ->get();

        return $data;
    }

    /**
     * Menyusun pagu DIPA, daftar MAK, dan antrean penentuan pos anggaran untuk Bagian Perencanaan.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `perencanaan`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendPerencanaan($user, $data);`
     */
    private function appendPerencanaan(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['anggaran.mak_view', 'anggaran.mak_manage', 'anggaran.mak_alokasi', 'anggaran.mak_lock', 'permohonan.split_mak'])) {
            return $data;
        }

        $data['active_modules'][] = 'perencanaan';
        $canAlokasiPerencanaan = $user->hasAnyPermission(['anggaran.mak_alokasi', 'permohonan.split_mak']);

        $antreanMakBase = PermohonanPengadaan::withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_DIAJUKAN,
                PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
                'pending_anggaran',
            ])
            ->where(function ($q) {
                $q->whereIn('status_permohonan', [
                    PermohonanPengadaan::STATUS_DIAJUKAN,
                    PermohonanPengadaan::STATUS_MENUNGGU_BIDANG_2,
                    PermohonanPengadaan::STATUS_CEK_MAK_PERENCANAAN,
                    'pending_anggaran',
                ])
                    ->orWhereNull('kode_mak')
                    ->orWhere('kode_mak', '');
            })
            ->whereDoesntHave('verifikasiParalel', function ($q) {
                $q->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
                    ->where('status_keputusan', 'disetujui');
            });

        $totalPaguDipa = (float) AnggaranMAK::sum('pagu_anggaran');
        $sisaPaguDipa = (float) AnggaranMAK::sum('sisa_pagu_mak');

        $data['stats'] = array_merge($data['stats'], [
            'total_pagu_dipa' => $totalPaguDipa,
            'total_pagu_dipa_compact' => $this->rupiahFormatter->format($totalPaguDipa),
            'pagu_teralokasi' => (float) AnggaranMAK::sum(DB::raw('pagu_anggaran - sisa_pagu_mak')),
            'sisa_pagu_dipa' => $sisaPaguDipa,
            'sisa_pagu_dipa_compact' => $this->rupiahFormatter->format($sisaPaguDipa),
            'menunggu_mak' => $canAlokasiPerencanaan ? (clone $antreanMakBase)->count() : 0,
            'mak_locked' => AnggaranMAK::where('is_locked', true)->count(),
        ]);

        $data['antrean_mak'] = $canAlokasiPerencanaan
            ? (clone $antreanMakBase)
                ->with(['unit', 'user'])
                ->latest('tanggal_pengajuan')
                ->take(8)
                ->get()
            : collect();
        $data['daftar_mak'] = AnggaranMAK::latest('updated_at')->take(10)->get();

        return $data;
    }

    /**
     * Menyusun antrean disposisi usulan, antrean memo bayar, dan riwayat keputusan Wakil Direktur II.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `verifikasi_wadir2`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendWadir2($user, $data);`
     */
    private function appendWadir2(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide', 'pembayaran.memo_wadir2'])) {
            return $data;
        }

        $data['active_modules'][] = 'verifikasi_wadir2';
        $wadirAntreanQuery = PermohonanPengadaan::withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->where(function ($q) {
                $q->where('status_anggaran', 'tersedia')
                    ->orWhereHas('alokasiMak');
            })
            ->whereDoesntHave('verifikasiParalel', function ($q) {
                $q->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                    ->where('status_keputusan', 'disetujui');
            });

        $wadirMemoQuery = MemoBayar::where('role_approver', 'wadir_2')
            ->whereIn('status_memo', ['diajukan', 'menunggu'])
            ->whereHas('pembayaran', function ($q) {
                $q->whereNotIn('status_pembayaran', ['ditolak', 'perlu_revisi', 'lunas']);
            });

        $data['stats'] = array_merge($data['stats'], [
            'menunggu_persetujuan' => $user->hasAnyPermission(['verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide'])
                ? (clone $wadirAntreanQuery)->count()
                : 0,
            'memo_bayar_pending' => $user->hasPermission('pembayaran.memo_wadir2')
                ? (clone $wadirMemoQuery)->count()
                : 0,
            'total_disetujui' => PermohonanPengadaan::withoutArchived()->where(function ($q) {
                $q->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj', 'selesai'])
                    ->orWhereHas('verifikasiParalel', function ($vq) {
                        $vq->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
                            ->where('status_keputusan', 'disetujui');
                    });
            })->count(),
            'total_ditolak' => PermohonanPengadaan::withoutArchived()->whereIn('status_permohonan', ['ditolak', 'perlu_revisi', 'revisi'])->count(),
        ]);

        $data['antrean_disposisi'] = $user->hasAnyPermission(['verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide'])
            ? (clone $wadirAntreanQuery)->with(['unit', 'user'])->latest('tanggal_pengajuan')->take(6)->get()
            : collect();
        $data['antrean_memo_bayar'] = $user->hasPermission('pembayaran.memo_wadir2')
            ? (clone $wadirMemoQuery)->with(['pembayaran.paket.vendor', 'user'])->latest('created_at')->take(6)->get()
            : collect();

        $wadirRecentVerif = VerifikasiParalel::with('permohonan')
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->latest('updated_at')
            ->take(6)
            ->get()
            ->map(fn (VerifikasiParalel $vp): array => [
                'waktu' => $vp->tanggal_keputusan ? $vp->tanggal_keputusan->format('d M Y, H:i') : ($vp->updated_at?->format('d M Y, H:i') ?? '-'),
                'aktivitas' => 'Disposisi Usulan',
                'subjek' => $vp->permohonan?->judul_pengadaan ?? $vp->nomor_surat,
                'status' => ucwords(str_replace('_', ' ', $vp->status_keputusan ?? 'disetujui')),
                'sort_at' => $vp->tanggal_keputusan?->timestamp ?? ($vp->updated_at?->timestamp ?? 0),
            ]);

        $wadirRecentMemo = MemoBayar::with('pembayaran.paket')
            ->where('role_approver', 'wadir_2')
            ->where('status_memo', '!=', 'menunggu')
            ->latest('updated_at')
            ->take(6)
            ->get()
            ->map(fn (MemoBayar $m): array => [
                'waktu' => $m->tanggal_acc ? $m->tanggal_acc->format('d M Y, H:i') : ($m->updated_at?->format('d M Y, H:i') ?? '-'),
                'aktivitas' => 'Memo Bayar Wadir II',
                'subjek' => $m->pembayaran?->paket?->nama_paket ?? $m->nomor_pembayaran,
                'status' => ucwords(str_replace('_', ' ', $m->status_memo ?? 'disetujui')),
                'sort_at' => $m->tanggal_acc?->timestamp ?? ($m->updated_at?->timestamp ?? 0),
            ]);

        $wadirRecent = $wadirRecentVerif->concat($wadirRecentMemo)
            ->sortByDesc('sort_at')
            ->take(10)
            ->values();

        if ($wadirRecent->isEmpty()) {
            $wadirRecent = PermohonanPengadaan::withoutArchived()
                ->latest('updated_at')
                ->take(10)
                ->get()
                ->map(fn (PermohonanPengadaan $p): array => [
                    'waktu' => $p->updated_at?->format('d M Y, H:i') ?? '-',
                    'aktivitas' => 'Usulan Masuk',
                    'subjek' => $p->judul_pengadaan,
                    'status' => ucwords(str_replace('_', ' ', $p->status_permohonan)),
                    'sort_at' => $p->updated_at?->timestamp ?? 0,
                ]);
        }

        $data['wadir2_recent'] = $wadirRecent;

        return $data;
    }
}
