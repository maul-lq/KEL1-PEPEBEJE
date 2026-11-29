<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun modul dashboard PPK, Koordinator PPBJ, Pemantauan PP, dan Pejabat Pengadaan (PP) berbasis RBAC.
 */

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;

/**
 * Penyusun Modul Dashboard Eksekusi Pengadaan (PPK, PPBJ, Monitoring PP, PP)
 *
 * Membangun statistik dan daftar antrean operasional untuk keempat peran pelaksana pengadaan
 * secara kumulatif sesuai daftar permission RBAC pengguna.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Payload `$data` dashboard yang diperkaya modul `ppk`, `ppbj`, `monitoring_pp`, dan `pp`.
 *
 * Contoh pemanggilan:
 * `$data = app(BuildPengadaanDashboardModule::class)->append($user, $data);`
 */
class BuildPengadaanDashboardModule
{
    /**
     * Menambahkan seluruh modul operasional pengadaan (PPK, PPBJ, Monitoring PP, dan PP) ke payload dashboard.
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
        $data = $this->appendPpk($user, $data);
        $data = $this->appendPpbj($user, $data);
        $data = $this->appendMonitoringPp($user, $data);

        return $this->appendPp($user, $data);
    }

    /**
     * Menyusun antrean persetujuan awal, dokumen pengadaan, dan memo pembayaran untuk modul PPK.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `ppk`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendPpk($user, $data);`
     */
    private function appendPpk(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['verifikasi.ppk_approve', 'reviu.ppk', 'pembayaran.memo_ppk'])) {
            return $data;
        }

        $data['active_modules'][] = 'ppk';
        $ppkAwalQuery = PermohonanPengadaan::withoutArchived()
            ->where('estimasi_total_pagu', '>', 0)
            ->where('id_user_ppk_awal', $user->id_user)
            ->whereIn('status_permohonan', [
                PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                PermohonanPengadaan::STATUS_REVIU_PARALEL,
            ])
            ->whereDoesntHave('verifikasiParalel', function ($q) {
                $q->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
                    ->where('status_keputusan', 'disetujui');
            });

        $ppkPaketBase = PaketPengadaan::query();
        if (! $user->hasPermission('paket.view_all')) {
            $ppkPaketBase->where('id_user_ppk', $user->id_user);
        }

        // menyelaraskan memo bayar PPK secara paralel dengan Wadir II (termasuk jalur Belanja Langsung via PPK awal/pengganti) tanpa prasyarat berjenjang.
        $ppkMemoQuery = MemoBayar::where('role_approver', MemoBayar::ROLE_PPK)
            ->whereIn('status_memo', [MemoBayar::STATUS_DIAJUKAN, MemoBayar::STATUS_MENUNGGU])
            ->whereHas('pembayaran', function ($q) use ($user) {
                $q->whereNotIn('status_pembayaran', ['ditolak', 'perlu_revisi', 'lunas'])
                    ->whereHas('paket', function ($pq) use ($user) {
                        $pq->where('id_user_ppk', $user->id_user)
                            ->orWhere(function ($awalQ) use ($user) {
                                $awalQ->whereNull('id_user_ppk')
                                    ->whereHas('permohonan', fn ($pmq) => $pmq->where('id_user_ppk_awal', $user->id_user));
                            });
                    });
            });

        $data['stats'] = array_merge($data['stats'], [
            'antrean_persetujuan_awal' => $user->hasPermission('verifikasi.ppk_approve') ? (clone $ppkAwalQuery)->count() : 0,
            // menyertakan seluruh jalur (termasuk Belanja Langsung <=50jt yang baru diajukan PPBJ) agar antrean Perlu Tindakan dashboard PPK sinkron dengan /reviu-pengadaan/ppk.
            'antrean_dokumen_pengadaan' => $user->hasPermission('reviu.ppk')
                ? (clone $ppkPaketBase)->where('status_paket', PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)->count()
                : 0,
            'total_paket_ppk' => $user->hasPermission('reviu.ppk') ? (clone $ppkPaketBase)->count() : 0,
            'tender_aktif' => $user->hasPermission('reviu.ppk')
                ? (clone $ppkPaketBase)
                    ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG)
                    ->whereNotIn('status_paket', ['selesai', 'perlu_perbaikan'])
                    ->count()
                : 0,
            'spk_aktif' => $user->hasPermission('reviu.ppk')
                ? (clone $ppkPaketBase)
                    ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG)
                    ->whereHas('kontrakSpk')
                    ->count()
                : 0,
            'memo_bayar_pending' => $user->hasPermission('pembayaran.memo_ppk') ? (clone $ppkMemoQuery)->count() : 0,
        ]);

        $data['antrean_dokumen_pengadaan_list'] = $user->hasPermission('reviu.ppk')
            ? (clone $ppkPaketBase)
                ->with(['permohonan.unit', 'vendor', 'ppUser', 'reviuDokumen.user'])
                ->where('status_paket', PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                ->latest('tanggal_registrasi_paket')
                ->take(5)
                ->get()
            : collect();
        $data['antrean_persetujuan_awal_list'] = $user->hasPermission('verifikasi.ppk_approve')
            ? (clone $ppkAwalQuery)->with(['unit', 'user', 'verifikasiParalel'])->latest('tanggal_pengajuan')->take(5)->get()
            : collect();
        $data['paket_komitmen'] = $user->hasPermission('reviu.ppk')
            ? (clone $ppkPaketBase)->with(['permohonan.unit', 'vendor', 'kontrakSpk'])->latest('tanggal_registrasi_paket')->take(10)->get()
            : collect();
        $data['antrean_memo'] = $user->hasPermission('pembayaran.memo_ppk')
            ? (clone $ppkMemoQuery)->with(['pembayaran.paket.vendor'])->latest('created_at')->take(5)->get()
            : collect();

        return $data;
    }

    /**
     * Menyusun antrean registrasi paket, kontrak/SPK, pengajuan bayar BAST, dan penerbitan SPP untuk Koordinator PPBJ.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `ppbj`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendPpbj($user, $data);`
     */
    private function appendPpbj(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['paket.create', 'paket.view_all', 'permohonan.split_jenis', 'spk.create', 'pembayaran.pengajuan', 'pembayaran.spp_terbitkan'])) {
            return $data;
        }

        $data['active_modules'][] = 'ppbj';
        $canCreatePaket = $user->hasPermission('paket.create');
        $canManagePaket = $user->hasAnyPermission(['paket.create', 'paket.view_all']);
        $canCreateSpk = $user->hasPermission('spk.create');
        $canPengajuanBayar = $user->hasPermission('pembayaran.pengajuan');
        $canTerbitSpp = $user->hasPermission('pembayaran.spp_terbitkan');

        $data['stats'] = array_merge($data['stats'], [
            'total_paket' => PaketPengadaan::forUser($user)->count(),
            'paket_proses' => PaketPengadaan::forUser($user)->where('status_paket', '!=', 'selesai')->count(),
            'paket_selesai_count' => PaketPengadaan::forUser($user)->where('status_paket', 'selesai')->count(),
            'routing_langsung' => PaketPengadaan::forUser($user)->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)->count(),
            'routing_pp' => PaketPengadaan::forUser($user)->where('jalur_routing', PaketPengadaan::ROUTING_PP)->count(),
            'routing_ppk' => PaketPengadaan::forUser($user)->where('jalur_routing', PaketPengadaan::ROUTING_PPK)->count(),
            'belum_spk' => PaketPengadaan::where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG)
                ->whereDoesntHave('kontrakSpk')
                ->count(),
            'usulan_siap_paket' => $canCreatePaket
                ? PermohonanPengadaan::withoutArchived()
                    ->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj'])
                    ->where('estimasi_total_pagu', '>', 0)
                    ->whereDoesntHave('paketPengadaan')
                    ->count()
                : 0,
            'bast_siap_bayar_count' => $canPengajuanBayar
                ? PenerimaanBarang::where('status_fisik', 'terima')
                    ->whereDoesntHave('paket.pembayaran')
                    ->count()
                : 0,
        ]);

        $data['bast_siap_bayar'] = $canPengajuanBayar
            ? PenerimaanBarang::with(['paket.vendor', 'paket.permohonan.unit', 'fotoDokumentasi'])
                ->where('status_fisik', 'terima')
                ->whereDoesntHave('paket.pembayaran')
                ->latest('tanggal_penerimaan')
                ->take(5)
                ->get()
            : collect();
        $data['siap_paket'] = $canCreatePaket
            ? PermohonanPengadaan::with('unit')
                ->withoutArchived()
                ->whereIn('status_permohonan', ['disetujui', 'diproses_ppbj'])
                ->where('estimasi_total_pagu', '>', 0)
                ->whereDoesntHave('paketPengadaan')
                ->latest('tanggal_pengajuan')
                ->take(5)
                ->get()
            : collect();
        $data['ppbj_upload_kontrak'] = $canCreateSpk
            ? PaketPengadaan::with(['permohonan.unit', 'vendor'])
                ->where('jalur_routing', '!=', PaketPengadaan::ROUTING_LANGSUNG)
                ->where('status_paket', PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ)
                ->whereDoesntHave('kontrakSpk')
                ->latest('updated_at')
                ->take(5)
                ->get()
            : collect();
        $data['ppbj_paket_revisi'] = $canManagePaket
            ? PaketPengadaan::with(['permohonan.unit', 'ppUser', 'ppkUser'])
                ->where('status_paket', 'perlu_perbaikan')
                ->latest('updated_at')
                ->take(5)
                ->get()
            : collect();
        $data['ppbj_belanja_langsung'] = $canManagePaket
            ? PaketPengadaan::with(['permohonan.unit'])
                ->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
                ->whereIn('status_paket', ['terdaftar', PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ])
                ->where(function ($q) {
                    $q->whereNull('nomor_kwitansi_belanja')->orWhere('nomor_kwitansi_belanja', '');
                })
                ->latest('tanggal_registrasi_paket')
                ->take(5)
                ->get()
            : collect();
        // menyaring tagihan siap SPP baik dari status warisan memo_disetujui maupun status aktif reviu_memo yang kedua memonya sudah disetujui.
        $data['ppbj_siap_spp'] = $canTerbitSpp
            ? Pembayaran::with(['paket.vendor', 'paket.permohonan.unit', 'memoBayar'])
                ->whereIn('status_pembayaran', ['memo_disetujui', 'reviu_memo'])
                ->latest('updated_at')
                ->get()
                ->filter(fn (Pembayaran $p): bool => $p->status_pembayaran === 'memo_disetujui'
                    || ($p->memoBayar->count() >= 2 && $p->memoBayar->where('status_memo', '!=', 'disetujui')->count() === 0))
                ->take(5)
                ->values()
            : collect();
        $data['ppbj_bayar_revisi'] = $canPengajuanBayar
            ? Pembayaran::with(['paket.vendor', 'memoBayar'])
                ->whereIn('status_pembayaran', ['ditolak', 'perlu_revisi'])
                ->latest('updated_at')
                ->take(5)
                ->get()
            : collect();
        $data['ppbj_recent_paket'] = PaketPengadaan::with(['permohonan.unit', 'vendor', 'ppkUser', 'ppUser'])
            ->latest('tanggal_registrasi_paket')
            ->take(10)
            ->get();

        return $data;
    }

    /**
     * Menyusun ringkasan pemantauan aktivitas Pejabat Pengadaan (PP) untuk pemegang izin `pp.monitoring_aktivitas`.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `monitoring_pp`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendMonitoringPp($user, $data);`
     */
    private function appendMonitoringPp(User $user, array $data): array
    {
        if (! $user->canMonitorPp()) {
            return $data;
        }

        $data['active_modules'][] = 'monitoring_pp';
        $data['stats'] = array_merge($data['stats'], [
            'pp_total' => PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)->count(),
            'pp_dalam_reviu' => PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)
                ->whereIn('status_paket', ['terdaftar', 'reviu_dokumen', 'perlu_perbaikan'])
                ->count(),
            'pp_menunggu_ppk' => PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)
                ->where('status_paket', PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                ->count(),
            'pp_siap_belanja' => PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_PP)
                ->whereIn('status_paket', [
                    PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                    PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                    'reviu_dokumen_disetujui',
                ])
                ->count(),
        ]);
        $data['pp_monitoring_list'] = PaketPengadaan::with([
            'vendor',
            'ppUser',
            'ppkUser',
            'reviuDokumen' => fn ($rq) => $rq->where('role_reviewer', 'pp')->latest('putaran_ke'),
        ])
            ->where(function ($q) {
                $q->where('jalur_routing', PaketPengadaan::ROUTING_PP)
                    ->orWhereNotNull('id_user_pp');
            })
            ->latest('updated_at')
            ->take(8)
            ->get();
        $data['pp_audit_logs'] = AuditLog::with('user')
            ->where(function ($q) {
                $q->whereHas('user', function ($uq) {
                    $uq->whereHas('roleEntity', fn ($rq) => $rq->where('nama_role', 'pp')
                        ->orWhereHas('permissions', fn ($pq) => $pq->where('nama_permission', 'reviu.pp')));
                })->orWhere('jenis_aksi', 'like', '%_PP%');
            })
            ->latest('waktu_log')
            ->take(6)
            ->get();

        return $data;
    }

    /**
     * Menyusun antrean negosiasi dan daftar paket milik Pejabat Pengadaan (PP).
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `pp`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendPp($user, $data);`
     */
    private function appendPp(User $user, array $data): array
    {
        if (! $user->hasPermission('reviu.pp')) {
            return $data;
        }

        $data['active_modules'][] = 'pp';
        $ppScope = function ($q) use ($user) {
            $q->whereIn('jalur_routing', [PaketPengadaan::ROUTING_PP, 'pp_50_sd_200jt'])
                ->orWhere('id_user_pp', $user->id_user);
        };

        $data['stats'] = array_merge($data['stats'], [
            'total_paket_pp' => PaketPengadaan::where($ppScope)->count(),
            'paket_negosiasi' => PaketPengadaan::where($ppScope)
                ->whereIn('status_paket', ['terdaftar', 'reviu_dokumen', 'menunggu_reviu_pp', 'perlu_perbaikan'])
                ->count(),
            'paket_spk' => PaketPengadaan::where($ppScope)
                ->whereIn('status_paket', [
                    PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK,
                    PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                    PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                    'spk_terbit',
                    'penerimaan_selesai',
                    'pengajuan_pembayaran',
                    'perintah_bayar',
                ])
                ->count(),
            'paket_selesai' => PaketPengadaan::where($ppScope)->where('status_paket', 'selesai')->count(),
        ]);

        $data['antrean_negosiasi'] = PaketPengadaan::with(['permohonan.unit', 'vendor'])
            ->where($ppScope)
            ->whereIn('status_paket', [
                'terdaftar',
                'reviu_dokumen',
                'menunggu_reviu_pp',
                'perlu_perbaikan',
                PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
            ])
            ->latest('updated_at')
            ->take(8)
            ->get();
        $data['riwayat_paket_pp'] = PaketPengadaan::with(['permohonan.unit', 'vendor', 'kontrakSpk'])
            ->where($ppScope)
            ->latest('updated_at')
            ->take(10)
            ->get();

        return $data;
    }
}
