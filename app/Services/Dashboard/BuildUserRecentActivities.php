<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun riwayat aktivitas terkini pengguna pengusul untuk widget dashboard dari AuditLog dan fallback permohonan.
 */

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Penyusun Riwayat Aktivitas Pengguna Dashboard
 *
 * Menggabungkan jejak log audit atas surat permohonan milik pengguna dengan daftar permohonan terbaru
 * sebagai cadangan agar lini waktu dashboard tidak kosong saat log belum tercukupi.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Koleksi terurut berisi maksimal 11 aktivitas unik terbaru pengguna.
 *
 * Contoh pemanggilan:
 * `$aktivitas = app(BuildUserRecentActivities::class)->handle($user);`
 */
class BuildUserRecentActivities
{
    /**
     * Mengambil dan memformat daftar aktivitas terbaru milik pengguna pengusul.
     *
     * @param  User  $user  Pengguna pengusul yang riwayat permohonannya ingin ditampilkan.
     * @return Collection<int, array<string, mixed>> Koleksi entri aktivitas unik maksimal 11 baris.
     *
     * Contoh pemanggilan:
     * `$items = $builder->handle($user);`
     */
    public function handle(User $user): Collection
    {
        $activities = collect();
        $userSuratList = PermohonanPengadaan::where('id_user', $user->id_user)->pluck('nomor_surat')->filter()->all();

        $permohonanMap = PermohonanPengadaan::where('id_user', $user->id_user)
            ->get()
            ->keyBy('nomor_surat');

        if (! empty($userSuratList)) {
            $logs = AuditLog::whereIn('id_entitas', $userSuratList)
                ->orWhere(function ($q) use ($user) {
                    $q->where('nama_entitas', 'permohonan_pengadaan')
                        ->where('id_user', $user->id_user);
                })
                ->latest('waktu_log')
                ->take(15)
                ->get();

            foreach ($logs as $log) {
                $permohonan = $permohonanMap->get($log->id_entitas)
                    ?? PermohonanPengadaan::where('nomor_surat', $log->id_entitas)->first();

                $aktivitasText = match ($log->jenis_aksi) {
                    'PERMOHONAN_CREATED', 'AJUKAN_PERMOHONAN' => 'Form diajukan',
                    'KIRIM_REVISI_PERMOHONAN' => 'Revisi diajukan',
                    'MEMO_CEK_MAK_B2_KE_PERENCANAAN', 'STATUS_UPDATED' => 'Form diperiksa',
                    'WADIR2_MINTA_REVISI', 'PPK_AWAL_TOLAK_USULAN', 'REVISI_PERMOHONAN' => 'Perlu perbaikan berkas',
                    'WADIR2_TOLAK_USULAN', 'PERMOHONAN_DITOLAK' => 'Form ditolak',
                    'HOLD_ANGGARAN_PERMOHONAN' => 'Anggaran ditahan',
                    'MEMO_KETERSEDIAAN_MAK_KE_WADIR2_PPK', 'ALOKASI_MAK_PERENCANAAN', 'PENETAPAN_MAK' => 'Pos anggaran ditetapkan',
                    'WADIR2_SETUJU_USULAN' => 'Disetujui Wadir II',
                    'PPK_AWAL_SETUJU_USULAN' => 'Disetujui PPK',
                    'PERSETUJUAN_PENUH_AWAL_KE_PPBJ', 'PERMOHONAN_DISETUJUI' => 'Form disetujui',
                    'PAKET_CREATED' => 'Penyusunan dokumen',
                    'KONTRAK_CREATED', 'KONTRAK_UPLOADED' => 'Pembuatan surat kontrak',
                    'PENERIMAAN_BARANG', 'PENERIMAAN_VERIFIKASI' => 'Penyerahan barang',
                    'PEMBAYARAN_SP2D', 'MEMO_BAYAR_CREATED' => 'Pembayaran',
                    default => ucwords(strtolower(str_replace('_', ' ', $log->jenis_aksi ?? 'Aktivitas'))),
                };

                $rawStatus = strtolower((string) ($log->nilai_baru ?? $permohonan?->status_permohonan ?? 'diajukan'));
                $statusLabel = match ($rawStatus) {
                    'diajukan' => 'Diajukan',
                    'disetujui' => 'Disetujui',
                    'ditolak' => 'Ditolak',
                    'revisi', 'perlu_revisi' => 'Perlu Revisi',
                    'selesai' => 'Selesai',
                    'dibayar' => 'Dibayar',
                    'diproses_ppbj' => 'Diproses Unit Pengadaan',
                    'menunggu_bidang_2', 'cek_mak_perencanaan', 'reviu_paralel', 'menunggu_acc_wadir_ppk', 'pending_anggaran' => 'Dalam Proses',
                    default => $permohonan ? ucwords(str_replace('_', ' ', $permohonan->status_permohonan)) : 'Dalam Proses',
                };

                $activities->push([
                    'waktu' => $log->waktu_log ? date('d M Y, H:i', strtotime($log->waktu_log)) : date('d M Y, H:i'),
                    'aktivitas' => $aktivitasText,
                    'nama_pengadaan' => $permohonan?->judul_pengadaan ?? $log->alasan ?? 'Pengadaan Unit',
                    'status' => $statusLabel,
                    'nomor_surat' => $log->id_entitas ?? $permohonan?->nomor_surat ?? '',
                ]);
            }
        }

        // melengkapi daftar dari permohonan langsung apabila log audit belum mencukupi 10 entri.
        if ($activities->count() < 10) {
            $userPermohonans = PermohonanPengadaan::with(['paket.kontrak', 'paket.pembayaran'])
                ->where('id_user', $user->id_user)
                ->where('status_permohonan', '!=', 'digantikan_oleh_revisi')
                ->latest('updated_at')
                ->take(10)
                ->get();

            foreach ($userPermohonans as $p) {
                $statusMap = match ($p->status_permohonan) {
                    'disetujui' => ['aktivitas' => 'Form disetujui', 'status' => 'Disetujui'],
                    'ditolak' => ['aktivitas' => 'Form ditolak', 'status' => 'Ditolak'],
                    'revisi', 'perlu_revisi' => ['aktivitas' => 'Perlu perbaikan berkas', 'status' => 'Perlu Revisi'],
                    'diproses_ppbj' => ['aktivitas' => 'Diproses Unit Pengadaan', 'status' => 'Diproses Unit Pengadaan'],
                    'selesai' => ['aktivitas' => 'Pengadaan selesai', 'status' => 'Selesai'],
                    'menunggu_bidang_2' => ['aktivitas' => 'Usulan Masuk', 'status' => 'Dalam Proses'],
                    'cek_mak_perencanaan' => ['aktivitas' => 'Cek Pos Anggaran', 'status' => 'Dalam Proses'],
                    'reviu_paralel', 'menunggu_acc_wadir_ppk' => ['aktivitas' => 'Reviu Pimpinan', 'status' => 'Dalam Proses'],
                    'diajukan' => ['aktivitas' => 'Form diajukan', 'status' => 'Diajukan'],
                    default => ['aktivitas' => 'Form diajukan', 'status' => 'Dalam Proses'],
                };

                $activities->push([
                    'waktu' => $p->updated_at ? $p->updated_at->format('d M Y, H:i') : ($p->tanggal_pengajuan ? date('d M Y, H:i', strtotime($p->tanggal_pengajuan)) : '-'),
                    'aktivitas' => $statusMap['aktivitas'],
                    'nama_pengadaan' => $p->judul_pengadaan,
                    'status' => $statusMap['status'],
                    'nomor_surat' => $p->nomor_surat,
                ]);
            }
        }

        return $activities->unique(fn ($item) => $item['waktu'].$item['aktivitas'].$item['nama_pengadaan'])->take(11)->values();
    }
}
