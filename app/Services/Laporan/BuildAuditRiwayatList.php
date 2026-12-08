<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun daftar Riwayat Aktivitas terpadu menggunakan union scope RBAC atas tabel
 *             AuditLog dan melengkapinya dengan data transaksi fallback.
 */

namespace App\Services\Laporan;

use App\Models\AuditLog;
use App\Models\PaketPengadaan;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Mengambil, menyaring secara RBAC, dan memformat entri AuditLog ke format UI Riwayat Aktivitas.
 *
 * Tujuan: mengisolasi kueri union audit log lintas entitas serta pemetaan tautan cepatnya agar
 * perubahan hak akses audit hanya menyentuh satu kelas khusus.
 *
 * Contoh pemanggilan:
 * `$list = (new BuildAuditRiwayatList(new AppendFallbackRiwayat()))->build($user);`
 */
final class BuildAuditRiwayatList
{
    /**
     * Menyuntikkan penyedia entitas fallback riwayat.
     *
     * @param  AppendFallbackRiwayat  $fallbackRiwayat  Pemasok entri fallback ketika log audit belum lengkap.
     */
    public function __construct(private AppendFallbackRiwayat $fallbackRiwayat) {}

    /**
     * Membangun daftar Riwayat Aktivitas menggunakan gabungan query (union scope)
     * seluruh izin RBAC aktif pengguna.
     *
     * Tujuan: menghimpun log audit sesuai irisan izin pengguna lalu melengkapinya dengan
     * entitas fallback agar lini masa aktivitas tetap informatif meski log lama belum lengkap.
     *
     * @param  User  $user  Pengguna yang meminta daftar riwayat aktivitas.
     * @return array<int, array<string, mixed>> Maksimal 80 item riwayat terurut terbaru ke terlama.
     *
     * Contoh pemanggilan:
     * `$riwayat = $builder->build($user);`
     */
    public function build(User $user): array
    {
        $user->loadMissing(['unit', 'roleEntity.permissions']);

        $auditQuery = AuditLog::with('user')->latest('waktu_log');
        $hasGlobalAudit = $user->hasPermission('audit_log.view');

        // Jika pengguna bukan auditor global, batasi kueri audit pada entitas miliknya dan modul izin aktifnya.
        if (! $hasGlobalAudit) {
            $ownPermohonanNomor = PermohonanPengadaan::where('id_user', $user->id_user)->pluck('nomor_surat');
            $ownPaketNomor = PaketPengadaan::whereIn('nomor_surat', $ownPermohonanNomor)->pluck('nomor_paket');
            $ppPaketNomor = $user->hasPermission('reviu.pp')
                ? PaketPengadaan::where(fn (Builder $q) => $q->whereIn('jalur_routing', [PaketPengadaan::ROUTING_PP, 'pp_50_sd_200jt'])->orWhere('id_user_pp', $user->id_user))->pluck('nomor_paket')
                : collect();
            $ppkPaketNomor = $user->hasPermission('reviu.ppk')
                ? PaketPengadaan::where('id_user_ppk', $user->id_user)->pluck('nomor_paket')
                : collect();

            $auditQuery->where(function (Builder $q) use ($user, $ownPermohonanNomor, $ownPaketNomor, $ppPaketNomor, $ppkPaketNomor) {
                $q->where('id_user', $user->id_user);

                if ($user->hasAnyPermission(['permohonan.view_all', 'verifikasi.bidang_2_view', 'verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide'])) {
                    $q->orWhereIn('nama_entitas', ['permohonan_pengadaan', 'verifikasi_paralel'])
                        ->orWhere('jenis_aksi', 'like', '%TELAAH%')
                        ->orWhere('jenis_aksi', 'like', '%WADIR%')
                        ->orWhere('jenis_aksi', 'like', '%BIDANG_2%')
                        ->orWhere('jenis_aksi', 'like', '%AJUKAN%');
                } elseif ($user->hasAnyPermission(['permohonan.create', 'permohonan.view_own', 'permohonan.revisi'])) {
                    if ($ownPermohonanNomor->isNotEmpty()) {
                        $q->orWhere(fn (Builder $sub) => $sub->where('nama_entitas', 'permohonan_pengadaan')->whereIn('id_entitas', $ownPermohonanNomor));
                    }
                    if ($ownPaketNomor->isNotEmpty()) {
                        $q->orWhere(fn (Builder $sub) => $sub->where('nama_entitas', 'paket_pengadaan')->whereIn('id_entitas', $ownPaketNomor));
                    }
                }

                if ($user->hasAnyPermission(['anggaran.mak_view', 'anggaran.mak_manage', 'anggaran.mak_alokasi', 'anggaran.mak_lock', 'permohonan.split_mak'])) {
                    $q->orWhereIn('nama_entitas', ['anggaran_mak', 'alokasi_mak'])
                        ->orWhere('jenis_aksi', 'like', '%MAK%')
                        ->orWhere('jenis_aksi', 'like', '%ANGGARAN%');
                }

                if ($user->hasAnyPermission(['paket.create', 'paket.view_all', 'spk.create', 'pp.monitoring_aktivitas'])) {
                    $q->orWhereIn('nama_entitas', ['paket_pengadaan', 'vendor', 'kontrak_spk', 'reminder_pengadaan'])
                        ->orWhere('jenis_aksi', 'like', '%PPBJ%')
                        ->orWhere('jenis_aksi', 'like', '%PAKET%')
                        ->orWhere('jenis_aksi', 'like', '%ROUTING%');
                }

                if ($user->hasPermission('reviu.pp')) {
                    $q->orWhere('jenis_aksi', 'like', '%_PP%')
                        ->orWhere('jenis_aksi', 'like', '%NEGOSIASI%');
                    if ($ppPaketNomor->isNotEmpty()) {
                        $q->orWhere(fn (Builder $sub) => $sub->where('nama_entitas', 'paket_pengadaan')->whereIn('id_entitas', $ppPaketNomor));
                    }
                }

                if ($user->hasPermission('reviu.ppk')) {
                    $q->orWhere('jenis_aksi', 'like', '%PPK%')
                        ->orWhere('jenis_aksi', 'like', '%APPROVAL_LELANG%');
                    if ($ppkPaketNomor->isNotEmpty()) {
                        $q->orWhere(fn (Builder $sub) => $sub->where('nama_entitas', 'paket_pengadaan')->whereIn('id_entitas', $ppkPaketNomor));
                    }
                }

                if ($user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign'])) {
                    $q->orWhereIn('nama_entitas', ['penerimaan_barang', 'kontrak_spk'])
                        ->orWhere('jenis_aksi', 'like', '%BAST%')
                        ->orWhere('jenis_aksi', 'like', '%PENERIMAAN%');
                }

                if ($user->hasAnyPermission(['pembayaran.pengajuan', 'pembayaran.memo_ppk', 'pembayaran.memo_wadir2', 'pembayaran.spp_terbitkan', 'pembayaran.pencairan_sp2d'])) {
                    $q->orWhereIn('nama_entitas', ['pembayaran', 'memo_bayar', 'transaksi_pencairan'])
                        ->orWhere('jenis_aksi', 'like', '%BAYAR%')
                        ->orWhere('jenis_aksi', 'like', '%CAIR%')
                        ->orWhere('jenis_aksi', 'like', '%SP2D%')
                        ->orWhere('jenis_aksi', 'like', '%MEMO_BAYAR%')
                        ->orWhere('jenis_aksi', 'like', '%SPP%');
                }

                if ($user->hasAnyPermission(['admin.approval_registrasi', 'admin.user_manage', 'admin.role_manage'])) {
                    $q->orWhereIn('nama_entitas', ['users', 'roles', 'permissions'])
                        ->orWhere('jenis_aksi', 'like', '%USER%')
                        ->orWhere('jenis_aksi', 'like', '%ROLE%')
                        ->orWhere('jenis_aksi', 'like', '%REGISTRASI%');
                }
            });
        }

        $auditLogsRaw = $auditQuery->take(80)->get();
        $permohonanLookup = PermohonanPengadaan::with('unit')->get()->keyBy('nomor_surat');
        $paketLookup = PaketPengadaan::with('permohonan.unit')->get()->keyBy('nomor_paket');

        $riwayatList = [];
        foreach ($auditLogsRaw as $log) {
            $riwayatList[] = $this->formatAuditLogItem($log, $permohonanLookup, $paketLookup, $user);
        }

        $riwayatList = $this->fallbackRiwayat->append($user, $riwayatList);

        usort($riwayatList, fn (array $a, array $b): int => strcmp((string) ($b['waktu_raw'] ?? ''), (string) ($a['waktu_raw'] ?? '')));

        return array_slice($riwayatList, 0, 80);
    }

    /**
     * Mengubah satu baris record AuditLog menjadi item riwayat yang siap ditampilkan di UI.
     *
     * Tujuan: memetakan jenis entitas log ke judul pengadaan, unit kerja, warna lencana status,
     * dan tautan navigasi cepat menggunakan koleksi lookup in-memory agar terhindar dari kueri N+1.
     *
     * @param  AuditLog  $log  Entitas log audit yang akan diformat.
     * @param  Collection<string, PermohonanPengadaan>  $permohonanLookup  Peta permohonan terindeks nomor surat.
     * @param  Collection<string, PaketPengadaan>  $paketLookup  Peta paket terindeks nomor paket.
     * @param  User|null  $user  Pengguna aktif untuk memfilter tautan tujuan sesuai hak akses RBAC.
     * @return array<string, mixed> Struktur item riwayat terstandar untuk tab Riwayat Aktivitas.
     *
     * Contoh pemanggilan:
     * `$item = $this->formatAuditLogItem($log, $permohonanLookup, $paketLookup, $user);`
     */
    private function formatAuditLogItem(AuditLog $log, Collection $permohonanLookup, Collection $paketLookup, ?User $user = null): array
    {
        $nomorSurat = $log->id_entitas;
        $namaPengadaan = null;
        $kodeUnitLog = '';
        $canViewPermohonanList = $user?->hasAnyPermission(['permohonan.view_own', 'permohonan.view_all']) ?? false;
        $link = $canViewPermohonanList ? route('permohonan.index') : null;

        if ($log->nama_entitas === 'permohonan_pengadaan') {
            $permohonan = $permohonanLookup[$nomorSurat] ?? null;
            $namaPengadaan = $permohonan?->judul_pengadaan;
            $kodeUnitLog = $permohonan?->kode_unit ?? '';
            $canOpenSurat = $user && (
                $user->hasPermission('permohonan.view_all')
                || ($user->hasPermission('permohonan.view_own') && $permohonan && (int) $permohonan->id_user === (int) $user->id_user)
            );
            $link = $canOpenSurat ? route('permohonan.index', ['selected' => $nomorSurat]) : null;
        } elseif ($log->nama_entitas === 'paket_pengadaan') {
            $paket = $paketLookup[$log->id_entitas] ?? null;
            $nomorSurat = $paket?->nomor_surat ?? $log->id_entitas;
            $namaPengadaan = $paket?->nama_paket ?? $paket?->permohonan?->judul_pengadaan;
            $kodeUnitLog = $paket?->permohonan?->kode_unit ?? '';
            $canOpenPaket = $user && $user->hasAnyPermission([
                'paket.create',
                'paket.view_all',
                'paket.view_assigned',
                'paket.reassign_ppk',
                'permohonan.split_jenis',
                'reviu.pp',
                'reviu.ppk',
                'spk.create',
                'pp.monitoring_aktivitas',
            ]) && (! $paket || PaketPengadaan::where('nomor_paket', $paket->nomor_paket)->forUser($user)->exists());
            $link = $canOpenPaket ? route('paket.index', ['selected' => $log->id_entitas]) : null;
        } elseif ($log->nama_entitas === 'penerimaan_barang') {
            $namaPengadaan = $log->alasan ?: 'Pemeriksaan Fisik & Serah Terima';
            $link = ($user && $user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign']))
                ? route('penerimaan.index')
                : null;
        } elseif (in_array($log->nama_entitas, ['pembayaran', 'memo_bayar', 'transaksi_pencairan'], true)) {
            $namaPengadaan = $log->alasan ?: 'Verifikasi Tagihan & Pencairan Dana';
            $link = ($user && $user->hasAnyPermission(['pembayaran.pengajuan', 'pembayaran.memo_ppk', 'pembayaran.memo_wadir2', 'pembayaran.spp_terbitkan', 'pembayaran.pencairan_sp2d']))
                ? route('pembayaran.index')
                : null;
        } elseif (in_array($log->nama_entitas, ['anggaran_mak', 'alokasi_mak'], true)) {
            $namaPengadaan = $log->alasan ?: 'Alokasi Pos Anggaran';
            $link = ($user && $user->hasAnyPermission(['anggaran.mak_view', 'anggaran.mak_manage', 'anggaran.mak_alokasi', 'anggaran.mak_lock']))
                ? route('verifikasi.perencanaan')
                : null;
        } elseif (in_array($log->nama_entitas, ['users', 'roles', 'permissions'], true)) {
            $namaPengadaan = $log->alasan ?: 'Manajemen Akun / Hak Akses';
            if ($user && $user->hasPermission('admin.approval_registrasi')) {
                $link = route('admin.persetujuan-registrasi.index');
            } elseif ($user && $user->hasPermission('admin.user_manage')) {
                $link = route('admin.users.index');
            } else {
                $link = null;
            }
        }

        if (! $namaPengadaan) {
            $namaPengadaan = $log->alasan ?: ($log->jenis_aksi.' pada '.$log->nama_entitas);
        }

        $permohonan = $nomorSurat ? ($permohonanLookup[$nomorSurat] ?? null) : null;
        $revisiStr = ($permohonan && ! empty($permohonan->id_surat_asal_revisi)) ? 'Revisi ke-1' : 'Revisi ke-0';

        $statusText = 'Dalam Proses';
        $statusColor = 'blue';
        if (stripos($log->jenis_aksi, 'ACC') !== false || stripos($log->alasan ?? '', 'disetujui') !== false) {
            $statusText = 'Disetujui';
            $statusColor = 'emerald';
        } elseif (stripos($log->jenis_aksi, 'TOLAK') !== false || stripos($log->alasan ?? '', 'ditolak') !== false) {
            $statusText = 'Ditolak';
            $statusColor = 'rose';
        } elseif ($permohonan && in_array($permohonan->status_permohonan, ['disetujui', 'selesai'], true)) {
            $statusText = 'Disetujui';
            $statusColor = 'emerald';
        }

        $waktuCarbon = $log->waktu_log ?? now();

        return [
            'id' => 'log_'.$log->id_log,
            'waktu' => $waktuCarbon->translatedFormat('d M Y, H:i'),
            'waktu_raw' => $waktuCarbon->toIso8601String(),
            'tahun' => (int) $waktuCarbon->format('Y'),
            'bulan' => (int) $waktuCarbon->format('m'),
            'nama_pengadaan' => $namaPengadaan,
            'nomor_surat' => $nomorSurat ?? '',
            'kode_unit' => $kodeUnitLog ?: ($permohonan?->kode_unit ?? ''),
            'revisi' => $revisiStr,
            'aktivitas' => $log->alasan ?: ($log->jenis_aksi.' pada '.$log->nama_entitas),
            'jenis_aktivitas' => LaporanRowFormatter::resolveJenisAktivitas($log->jenis_aksi),
            'status' => $statusText,
            'status_color' => $statusColor,
            'link' => $link,
        ];
    }
}
