<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Melengkapi daftar riwayat aktivitas dengan data transaksi fallback dari permohonan,
 *             paket, penerimaan barang, dan pembayaran apabila jejak AuditLog belum tercatat.
 */

namespace App\Services\Laporan;

use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;

/**
 * Menambahkan entitas riwayat fallback secara kumulatif sesuai izin RBAC aktif pengguna.
 *
 * Tujuan: menjaga lini masa tab Riwayat Aktivitas tetap informatif untuk data historis atau
 * hasil seeder yang belum mempunyai baris lengkap di tabel AuditLog.
 *
 * Contoh pemanggilan:
 * `$riwayat = (new AppendFallbackRiwayat())->append($user, $riwayatList);`
 */
final class AppendFallbackRiwayat
{
    /**
     * Melengkapi entitas fallback apabila jejak AuditLog belum terisi untuk izin aktif.
     *
     * Tujuan: menambahkan entri ringkas dari tabel transaksi utama jika nomor referensinya belum
     * ada di `$riwayatList` sambil menghindari duplikasi nomor surat/paket.
     *
     * @param  User  $user  Pengguna yang meminta daftar riwayat aktivitas.
     * @param  array<int, array<string, mixed>>  $riwayatList  Daftar riwayat hasil pembacaan tabel AuditLog.
     * @return array<int, array<string, mixed>> Daftar riwayat setelah dilengkapi entitas fallback yang belum tercatat.
     *
     * Contoh pemanggilan:
     * `$riwayatList = (new AppendFallbackRiwayat())->append($user, $riwayatList);`
     */
    public function append(User $user, array $riwayatList): array
    {
        // indeks nomor surat/paket yang sudah muncul dari AuditLog agar fallback tidak memunculkan duplikat.
        $seen = collect($riwayatList)->pluck('nomor_surat')->filter()->flip()->all();

        if ($user->hasAnyPermission(['permohonan.create', 'permohonan.view_own']) && ! $user->hasPermission('permohonan.view_all')) {
            $items = PermohonanPengadaan::where('id_user', $user->id_user)
                ->where('status_permohonan', '!=', 'digantikan_oleh_revisi')
                ->latest('tanggal_pengajuan')->take(10)->get();
            foreach ($items as $p) {
                if (! isset($seen[$p->nomor_surat])) {
                    $seen[$p->nomor_surat] = true;
                    $pWaktu = $p->tanggal_pengajuan ? Carbon::parse($p->tanggal_pengajuan) : now();
                    $st = ($p->status_permohonan === 'ditolak') ? 'Ditolak' : (in_array($p->status_permohonan, ['disetujui', 'selesai'], true) ? 'Disetujui' : 'Dalam Proses');
                    $col = ($st === 'Disetujui') ? 'emerald' : (($st === 'Ditolak') ? 'rose' : 'blue');
                    $riwayatList[] = [
                        'id' => 'permohonan_'.md5($p->nomor_surat),
                        'waktu' => $pWaktu->translatedFormat('d M Y, H:i'),
                        'waktu_raw' => $pWaktu->toIso8601String(),
                        'tahun' => (int) $pWaktu->format('Y'),
                        'bulan' => (int) $pWaktu->format('m'),
                        'nama_pengadaan' => $p->judul_pengadaan,
                        'nomor_surat' => $p->nomor_surat,
                        'kode_unit' => $p->kode_unit,
                        'revisi' => ! empty($p->id_surat_asal_revisi) ? 'Revisi ke-1' : 'Revisi ke-0',
                        'aktivitas' => 'Pengajuan usulan unit (Status: '.ucwords(str_replace('_', ' ', (string) $p->status_permohonan)).')',
                        'jenis_aktivitas' => 'Pengajuan',
                        'status' => $st,
                        'status_color' => $col,
                        'link' => route('permohonan.index', ['selected' => $p->nomor_surat]),
                    ];
                }
            }
        }

        if ($user->hasPermission('reviu.pp')) {
            $items = PaketPengadaan::with('permohonan')
                ->where(fn (Builder $q) => $q->whereIn('jalur_routing', [PaketPengadaan::ROUTING_PP, 'pp_50_sd_200jt'])->orWhere('id_user_pp', $user->id_user))
                ->latest('created_at')->take(10)->get();
            foreach ($items as $pkt) {
                if (! isset($seen[$pkt->nomor_paket])) {
                    $seen[$pkt->nomor_paket] = true;
                    $pWaktu = $pkt->created_at ?? now();
                    $riwayatList[] = [
                        'id' => 'paket_pp_'.md5($pkt->nomor_paket),
                        'waktu' => $pWaktu->translatedFormat('d M Y, H:i'),
                        'waktu_raw' => $pWaktu->toIso8601String(),
                        'tahun' => (int) $pWaktu->format('Y'),
                        'bulan' => (int) $pWaktu->format('m'),
                        'nama_pengadaan' => $pkt->nama_paket,
                        'nomor_surat' => $pkt->nomor_paket,
                        'kode_unit' => $pkt->permohonan?->kode_unit ?? '',
                        'revisi' => 'Revisi ke-0',
                        'aktivitas' => 'Penanganan paket oleh Pejabat Pengadaan ('.ucwords(str_replace('_', ' ', (string) $pkt->status_paket)).')',
                        'jenis_aktivitas' => 'Pengadaan Langsung (PP)',
                        'status' => in_array($pkt->status_paket, ['spk_terbit', 'selesai'], true) ? 'Disetujui' : 'Dalam Proses',
                        'status_color' => in_array($pkt->status_paket, ['spk_terbit', 'selesai'], true) ? 'emerald' : 'blue',
                        'link' => route('paket.index', ['selected' => $pkt->nomor_paket]),
                    ];
                }
            }
        }

        if ($user->hasPermission('reviu.ppk')) {
            $items = PaketPengadaan::with('permohonan')
                ->where('id_user_ppk', $user->id_user)
                ->latest('created_at')->take(10)->get();
            foreach ($items as $pkt) {
                if (! isset($seen[$pkt->nomor_paket])) {
                    $seen[$pkt->nomor_paket] = true;
                    $pWaktu = $pkt->created_at ?? now();
                    $riwayatList[] = [
                        'id' => 'paket_ppk_'.md5($pkt->nomor_paket),
                        'waktu' => $pWaktu->translatedFormat('d M Y, H:i'),
                        'waktu_raw' => $pWaktu->toIso8601String(),
                        'tahun' => (int) $pWaktu->format('Y'),
                        'bulan' => (int) $pWaktu->format('m'),
                        'nama_pengadaan' => $pkt->nama_paket,
                        'nomor_surat' => $pkt->nomor_paket,
                        'kode_unit' => $pkt->permohonan?->kode_unit ?? '',
                        'revisi' => 'Revisi ke-0',
                        'aktivitas' => 'Komitmen pengadaan PPK ('.ucwords(str_replace('_', ' ', (string) $pkt->status_paket)).')',
                        'jenis_aktivitas' => 'Kontrak',
                        'status' => in_array($pkt->status_paket, ['spk_terbit', 'selesai'], true) ? 'Disetujui' : 'Dalam Proses',
                        'status_color' => in_array($pkt->status_paket, ['spk_terbit', 'selesai'], true) ? 'emerald' : 'blue',
                        'link' => route('paket.index', ['selected' => $pkt->nomor_paket]),
                    ];
                }
            }
        }

        if ($user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign'])) {
            $items = PenerimaanBarang::with(['paket.permohonan'])
                ->latest('tanggal_penerimaan')->take(10)->get();
            foreach ($items as $pb) {
                $suratKey = $pb->nomor_bast ?: 'BAST-'.$pb->id_penerimaan;
                if (! isset($seen[$suratKey])) {
                    $seen[$suratKey] = true;
                    $pWaktu = $pb->tanggal_penerimaan ? Carbon::parse($pb->tanggal_penerimaan) : now();
                    $riwayatList[] = [
                        'id' => 'penerimaan_'.md5($suratKey),
                        'waktu' => $pWaktu->translatedFormat('d M Y, H:i'),
                        'waktu_raw' => $pWaktu->toIso8601String(),
                        'tahun' => (int) $pWaktu->format('Y'),
                        'bulan' => (int) $pWaktu->format('m'),
                        'nama_pengadaan' => $pb->paket?->nama_paket ?? 'Penerimaan Hasil Pengadaan',
                        'nomor_surat' => $suratKey,
                        'kode_unit' => $pb->paket?->permohonan?->kode_unit ?? 'LKP',
                        'revisi' => 'Revisi ke-0',
                        'aktivitas' => 'Penerimaan & serah terima barang',
                        'jenis_aktivitas' => 'Penerimaan',
                        'status' => 'Disetujui',
                        'status_color' => 'emerald',
                        'link' => route('penerimaan.index'),
                    ];
                }
            }
        }

        if ($user->hasAnyPermission(['pembayaran.pencairan_sp2d', 'pembayaran.pengajuan', 'pembayaran.spp_terbitkan'])) {
            $items = Pembayaran::with(['paket.vendor', 'paket.permohonan'])
                ->latest('tanggal_pengajuan')->take(10)->get();
            foreach ($items as $byr) {
                if (! isset($seen[$byr->nomor_pembayaran])) {
                    $seen[$byr->nomor_pembayaran] = true;
                    $pWaktu = $byr->tanggal_pengajuan ? Carbon::parse($byr->tanggal_pengajuan) : now();
                    $isDone = in_array($byr->status_pembayaran, ['lunas', 'selesai', 'pencairan_selesai'], true);
                    $riwayatList[] = [
                        'id' => 'bayar_'.md5($byr->nomor_pembayaran),
                        'waktu' => $pWaktu->translatedFormat('d M Y, H:i'),
                        'waktu_raw' => $pWaktu->toIso8601String(),
                        'tahun' => (int) $pWaktu->format('Y'),
                        'bulan' => (int) $pWaktu->format('m'),
                        'nama_pengadaan' => $byr->paket?->nama_paket ?? ('Tagihan '.($byr->paket?->vendor?->nama_vendor ?? 'Vendor')),
                        'nomor_surat' => $byr->nomor_pembayaran,
                        'kode_unit' => $byr->paket?->permohonan?->kode_unit ?? 'KEU',
                        'revisi' => 'Revisi ke-0',
                        'aktivitas' => 'Verifikasi tagihan & pencairan dana',
                        'jenis_aktivitas' => 'Pembayaran',
                        'status' => $isDone ? 'Disetujui' : 'Dalam Proses',
                        'status_color' => $isDone ? 'emerald' : 'blue',
                        'link' => route('pembayaran.index'),
                    ];
                }
            }
        }

        return $riwayatList;
    }
}
