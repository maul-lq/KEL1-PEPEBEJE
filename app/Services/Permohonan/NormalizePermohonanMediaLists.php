<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menormalkan daftar lampiran dokumen usulan, foto dokumentasi barang, bukti pembayaran
 *             keuangan, serta penyimpanan upload multi-file lampiran permohonan.
 */

namespace App\Services\Permohonan;

use App\Models\PermohonanPengadaan;
use Illuminate\Http\Request;

/**
 * Mengelola transformasi media dokumen lampiran, foto serah terima, dan bukti pembayaran permohonan.
 *
 * Tujuan: memisahkan pemetaan daftar media UI dan utilitas penyimpanan multi-upload dari
 * kelas Eloquent `PermohonanPengadaan` maupun controller CRUD.
 *
 * Contoh pemanggilan:
 * `$docs = NormalizePermohonanMediaLists::dokumenLampiran($permohonan);`
 */
final class NormalizePermohonanMediaLists
{
    /**
     * menormalkan daftar dokumen lampiran (baik dari kolom JSON `dokumen_lampiran` maupun 3 kolom file lawas) menjadi format seragam untuk modal pratinjau.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return array<int, array{name: string, path: string, url: string, type: string, colorClass: string, size: string, label: string}> mengembalikan array daftar lampiran lengkap dengan kelas warna badge tipe berkas.
     *
     * Contoh pemanggilan:
     * `$docs = NormalizePermohonanMediaLists::dokumenLampiran($permohonan);`
     */
    public static function dokumenLampiran(PermohonanPengadaan $permohonan): array
    {
        if (! empty($permohonan->dokumen_lampiran) && is_array($permohonan->dokumen_lampiran)) {
            return array_map(function ($doc) {
                $ext = strtoupper($doc['type'] ?? pathinfo($doc['path'] ?? '', PATHINFO_EXTENSION) ?: 'PDF');
                $badgeColor = 'bg-[#0969da]';
                if ($ext === 'PDF') {
                    $badgeColor = 'bg-rose-600';
                } elseif (in_array($ext, ['XLS', 'XLSX', 'CSV'], true)) {
                    $badgeColor = 'bg-emerald-600';
                } elseif (in_array($ext, ['PNG', 'JPG', 'JPEG', 'WEBP'], true)) {
                    $badgeColor = 'bg-sky-500';
                }

                $fileName = $doc['name'] ?? basename($doc['path'] ?? 'Dokumen.pdf');

                return [
                    'name' => $fileName,
                    'path' => $doc['path'] ?? '',
                    'url' => ! empty($doc['url']) ? $doc['url'] : asset('storage/'.($doc['path'] ?? '')),
                    'type' => $ext,
                    'colorClass' => $badgeColor,
                    'size' => $doc['size'] ?? 'Berkas',
                    'label' => $fileName,
                ];
            }, $permohonan->dokumen_lampiran);
        }

        // menyediakan fallback ke kolom file tunggal terdahulu supaya data lama sebelum kolom JSON dokumen_lampiran tetap tampil di UI.
        $list = [];
        if (! empty($permohonan->file_surat_permohonan)) {
            $name = basename($permohonan->file_surat_permohonan);
            $list[] = [
                'name' => $name,
                'path' => $permohonan->file_surat_permohonan,
                'url' => asset('storage/'.$permohonan->file_surat_permohonan),
                'type' => 'PDF',
                'colorClass' => 'bg-rose-600',
                'size' => 'Berkas',
                'label' => $name,
            ];
        }
        if (! empty($permohonan->file_kak)) {
            $name = basename($permohonan->file_kak);
            $list[] = [
                'name' => $name,
                'path' => $permohonan->file_kak,
                'url' => asset('storage/'.$permohonan->file_kak),
                'type' => 'PDF',
                'colorClass' => 'bg-rose-600',
                'size' => 'Berkas',
                'label' => $name,
            ];
        }
        if (! empty($permohonan->file_spesifikasi_teknis)) {
            $name = basename($permohonan->file_spesifikasi_teknis);
            $list[] = [
                'name' => $name,
                'path' => $permohonan->file_spesifikasi_teknis,
                'url' => asset('storage/'.$permohonan->file_spesifikasi_teknis),
                'type' => 'PDF',
                'colorClass' => 'bg-rose-600',
                'size' => 'Berkas',
                'label' => $name,
            ];
        }

        return $list;
    }

    /**
     * mengumpulkan seluruh foto dokumentasi fisik barang dari paket terkait agar dapat ditampilkan pada mode layar penuh tracking permohonan.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return array<int, array{url: string, path: string, keterangan: string|null, nomor_bast: string|null, tanggal: string|null}> mengembalikan daftar foto dokumentasi barang lengkap dengan nomor BAST.
     *
     * Contoh pemanggilan:
     * `$fotos = NormalizePermohonanMediaLists::fotoDokumentasiBarang($permohonan);`
     */
    public static function fotoDokumentasiBarang(PermohonanPengadaan $permohonan): array
    {
        $paketList = $permohonan->relationLoaded('paketPengadaan')
            ? $permohonan->paketPengadaan
            : $permohonan->paketPengadaan()->with('penerimaanBarang.fotoDokumentasi')->get();

        $fotoList = [];

        foreach ($paketList as $paket) {
            $penerimaanList = $paket->penerimaanBarang;
            foreach ($penerimaanList as $penerimaan) {
                foreach ($penerimaan->fotoDokumentasi as $foto) {
                    $fotoList[] = [
                        'url' => asset('storage/'.$foto->foto_dokumentasi),
                        'path' => $foto->foto_dokumentasi,
                        'keterangan' => $foto->keterangan_foto,
                        'nomor_bast' => $penerimaan->nomor_bast,
                        'tanggal' => $penerimaan->tanggal_penerimaan ? date('d/m/Y', strtotime($penerimaan->tanggal_penerimaan)) : null,
                    ];
                }
            }
        }

        return $fotoList;
    }

    /**
     * mengumpulkan seluruh bukti keuangan (kwitansi belanja langsung, bukti transfer SP2D, kwitansi termin, dan invoice) untuk halaman detail permohonan.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan target.
     * @return array<int, array{url: string, path: string, label: string, nomor: string|null, nominal: float|null, tanggal: string|null, tipe: string}> mengembalikan daftar bukti pembayaran yang terurut per paket dan termin.
     *
     * Contoh pemanggilan:
     * `$bukti = NormalizePermohonanMediaLists::buktiPembayaran($permohonan);`
     */
    public static function buktiPembayaran(PermohonanPengadaan $permohonan): array
    {
        $paketList = $permohonan->relationLoaded('paketPengadaan')
            ? $permohonan->paketPengadaan
            : $permohonan->paketPengadaan()->with(['pembayaran.transaksiPencairan'])->get();

        $buktiList = [];

        foreach ($paketList as $paket) {
            if ($paket->file_kwitansi_belanja) {
                $buktiList[] = [
                    'url' => asset('storage/'.$paket->file_kwitansi_belanja),
                    'path' => $paket->file_kwitansi_belanja,
                    'label' => 'Kwitansi Belanja Langsung',
                    'nomor' => $paket->nomor_kwitansi_belanja,
                    'nominal' => (float) ($paket->nominal_harga_akhir ?: $paket->nilai_hps),
                    'tanggal' => $paket->tanggal_eksekusi_belanja ? date('d/m/Y', strtotime($paket->tanggal_eksekusi_belanja)) : null,
                    'tipe' => 'kwitansi',
                ];
            }

            $pembayaranList = $paket->relationLoaded('pembayaran')
                ? $paket->pembayaran
                : $paket->pembayaran()->with('transaksiPencairan')->get();

            foreach ($pembayaranList as $pembayaran) {
                if ($pembayaran->transaksiPencairan && $pembayaran->transaksiPencairan->file_bukti_transfer) {
                    $buktiList[] = [
                        'url' => asset('storage/'.$pembayaran->transaksiPencairan->file_bukti_transfer),
                        'path' => $pembayaran->transaksiPencairan->file_bukti_transfer,
                        'label' => 'Bukti Transfer Bank',
                        'nomor' => $pembayaran->transaksiPencairan->nomor_transaksi_bank,
                        'nominal' => (float) $pembayaran->transaksiPencairan->nominal_transfer,
                        'tanggal' => $pembayaran->transaksiPencairan->tanggal_transfer ? date('d/m/Y', strtotime($pembayaran->transaksiPencairan->tanggal_transfer)) : null,
                        'tipe' => 'sp2d',
                    ];
                }

                if ($pembayaran->file_kwitansi) {
                    $buktiList[] = [
                        'url' => asset('storage/'.$pembayaran->file_kwitansi),
                        'path' => $pembayaran->file_kwitansi,
                        'label' => 'Kwitansi Pembayaran Termin '.$pembayaran->tahap_termin,
                        'nomor' => $pembayaran->nomor_kwitansi,
                        'nominal' => (float) $pembayaran->nominal_pengajuan,
                        'tanggal' => $pembayaran->tanggal_pengajuan ? date('d/m/Y', strtotime($pembayaran->tanggal_pengajuan)) : null,
                        'tipe' => 'kwitansi',
                    ];
                }

                if ($pembayaran->file_invoice) {
                    $buktiList[] = [
                        'url' => asset('storage/'.$pembayaran->file_invoice),
                        'path' => $pembayaran->file_invoice,
                        'label' => 'Invoice Rekanan Penyedia',
                        'nomor' => $pembayaran->nomor_invoice,
                        'nominal' => (float) $pembayaran->nominal_pengajuan,
                        'tanggal' => $pembayaran->tanggal_pengajuan ? date('d/m/Y', strtotime($pembayaran->tanggal_pengajuan)) : null,
                        'tipe' => 'invoice',
                    ];
                }
            }
        }

        return $buktiList;
    }

    /**
     * Menyimpan berkas multi-upload `dokumen_lampiran[]` dan membangun array metadata lampiran.
     *
     * Tujuan: memisahkan penyimpanan fisik multi-file lampiran ke folder publik agar data JSON
     * lampiran permohonan menyimpan nama asli, path penyimpanan, tipe MIME, dan ukuran seragam.
     *
     * @param  Request  $request  Permintaan HTTP yang membawa array file `dokumen_lampiran`.
     * @return array<int, array{name: string, path: string, url: string, type: string, size: string, label: string}> Daftar metadata lampiran tersimpan.
     *
     * Contoh pemanggilan:
     * `$lampiran = NormalizePermohonanMediaLists::storeUploadedLampiran($request);`
     */
    public static function storeUploadedLampiran(Request $request): array
    {
        $entries = [];

        if (! $request->hasFile('dokumen_lampiran')) {
            return $entries;
        }

        foreach ($request->file('dokumen_lampiran') as $file) {
            if (! $file || ! $file->isValid()) {
                continue;
            }

            $originalName = $file->getClientOriginalName();
            $ext = strtoupper($file->getClientOriginalExtension());
            $sizeBytes = $file->getSize();
            $sizeFormatted = ($sizeBytes > 1048576)
                ? number_format($sizeBytes / 1048576, 1).' MB'
                : number_format($sizeBytes / 1024, 0).' KB';
            $path = $file->store('lampiran_permohonan', 'public');

            $entries[] = [
                'name' => $originalName,
                'path' => $path,
                'url' => asset('storage/'.$path),
                'type' => $ext,
                'size' => $sizeFormatted,
                'label' => $originalName,
            ];
        }

        return $entries;
    }
}
