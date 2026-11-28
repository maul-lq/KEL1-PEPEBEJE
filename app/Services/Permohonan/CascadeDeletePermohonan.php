<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Membersihkan seluruh relasi hilir ke hulu milik PermohonanPengadaan (pembayaran,
 *             BAST, kontrak, reviu, reminder, notifikasi, verifikasi, alokasi MAK) beserta berkas fisiknya.
 */

namespace App\Services\Permohonan;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\DokumentasiPenerimaanBarang;
use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\Reminder;
use App\Models\ReviuDokumen;
use App\Models\TransaksiPencairan;
use App\Models\VerifikasiParalel;
use Illuminate\Support\Facades\Storage;

/**
 * Menangani pembersihan berjenjang (cascade cleanup) data turunan dan file fisik saat permohonan dihapus.
 *
 * Tujuan: memulihkan saldo MAK teralokasi serta mencegah record maupun berkas storage yatim
 * di seluruh tabel hilir PBJ.
 *
 * Contoh pemanggilan:
 * `CascadeDeletePermohonan::cleanupRelationsAndFiles($permohonan);`
 */
final class CascadeDeletePermohonan
{
    /**
     * membersihkan seluruh entitas anak dari hilir ke hulu (pembayaran -> BAST -> SPK -> paket -> verifikasi -> alokasi MAK) beserta file fisiknya sebelum baris induk dihapus.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan yang sedang dibatalkan/dihapus.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `CascadeDeletePermohonan::cleanupRelationsAndFiles($permohonan);`
     */
    public static function cleanupRelationsAndFiles(PermohonanPengadaan $permohonan): void
    {
        $nomorSurat = $permohonan->nomor_surat;
        $paketList = PaketPengadaan::where('nomor_surat', $nomorSurat)->get();

        foreach ($paketList as $paket) {
            $nomorPaket = $paket->nomor_paket;

            $pembayaranList = Pembayaran::where('nomor_paket', $nomorPaket)->get();
            $nomorPembayaranList = $pembayaranList->pluck('nomor_pembayaran')->all();

            foreach ($pembayaranList as $pembayaran) {
                $nomorPembayaran = $pembayaran->nomor_pembayaran;

                $memoList = MemoBayar::where('nomor_pembayaran', $nomorPembayaran)->get();
                foreach ($memoList as $memo) {
                    if (! empty($memo->file_memo) && Storage::disk('public')->exists($memo->file_memo)) {
                        Storage::disk('public')->delete($memo->file_memo);
                    }
                    $memo->delete();
                }

                $pencairan = TransaksiPencairan::where('nomor_pembayaran', $nomorPembayaran)->first();
                if ($pencairan) {
                    if (! empty($pencairan->file_bukti_transfer) && Storage::disk('public')->exists($pencairan->file_bukti_transfer)) {
                        Storage::disk('public')->delete($pencairan->file_bukti_transfer);
                    }
                    $pencairan->delete();
                }

                $pembayaranFiles = [
                    $pembayaran->file_dokumen_penunjang,
                    $pembayaran->file_spp,
                    $pembayaran->file_kwitansi,
                    $pembayaran->file_invoice,
                ];
                foreach ($pembayaranFiles as $filePath) {
                    if (! empty($filePath) && Storage::disk('public')->exists($filePath)) {
                        Storage::disk('public')->delete($filePath);
                    }
                }

                $pembayaran->delete();
            }

            $penerimaanList = PenerimaanBarang::where('nomor_paket', $nomorPaket)->get();
            foreach ($penerimaanList as $penerimaan) {
                $fotoList = DokumentasiPenerimaanBarang::where('id_penerimaan', $penerimaan->id_penerimaan)->get();
                foreach ($fotoList as $foto) {
                    if (! empty($foto->foto_dokumentasi) && Storage::disk('public')->exists($foto->foto_dokumentasi)) {
                        Storage::disk('public')->delete($foto->foto_dokumentasi);
                    }
                    $foto->delete();
                }

                if (! empty($penerimaan->file_bast_signed) && Storage::disk('public')->exists($penerimaan->file_bast_signed)) {
                    Storage::disk('public')->delete($penerimaan->file_bast_signed);
                }
                if (! empty($penerimaan->file_penerimaan_pihak3) && Storage::disk('public')->exists($penerimaan->file_penerimaan_pihak3)) {
                    Storage::disk('public')->delete($penerimaan->file_penerimaan_pihak3);
                }

                $penerimaan->delete();
            }

            $kontrak = KontrakSPK::where('nomor_paket', $nomorPaket)->first();
            if ($kontrak) {
                if (! empty($kontrak->file_spk) && Storage::disk('public')->exists($kontrak->file_spk)) {
                    Storage::disk('public')->delete($kontrak->file_spk);
                }
                $kontrak->delete();
            }

            ReviuDokumen::where('nomor_paket', $nomorPaket)->delete();

            $reminderList = Reminder::where('nomor_paket', $nomorPaket)
                ->when(! empty($nomorPembayaranList), fn ($q) => $q->orWhereIn('nomor_pembayaran', $nomorPembayaranList))
                ->get();
            $reminderIds = $reminderList->pluck('id_reminder')->all();
            if (! empty($reminderIds)) {
                Reminder::whereIn('parent_reminder_id', $reminderIds)->update(['parent_reminder_id' => null]);
            }
            foreach ($reminderList as $reminder) {
                NotifikasiUser::where('id_reminder', $reminder->id_reminder)->delete();
                $reminder->delete();
            }

            if (! empty($paket->file_dokumen_pengadaan) && Storage::disk('public')->exists($paket->file_dokumen_pengadaan)) {
                Storage::disk('public')->delete($paket->file_dokumen_pengadaan);
            }
            if (! empty($paket->file_kwitansi_belanja) && Storage::disk('public')->exists($paket->file_kwitansi_belanja)) {
                Storage::disk('public')->delete($paket->file_kwitansi_belanja);
            }

            $paket->delete();
        }

        // melepas tautan split/revisi pada surat turunan lebih dulu agar self-referencing FK tidak menghalangi penghapusan surat induk.
        PermohonanPengadaan::where('nomor_surat_induk_split', $nomorSurat)->update(['nomor_surat_induk_split' => null]);
        PermohonanPengadaan::where('nomor_surat_revisi', $nomorSurat)->update(['nomor_surat_revisi' => null]);

        $verifikasiList = VerifikasiParalel::where('nomor_surat', $nomorSurat)->get();
        foreach ($verifikasiList as $verifikasi) {
            if (! empty($verifikasi->file_memo) && Storage::disk('public')->exists($verifikasi->file_memo)) {
                Storage::disk('public')->delete($verifikasi->file_memo);
            }
            $verifikasi->delete();
        }

        // memulihkan sisa_pagu_mak sebelum menghapus baris alokasi agar pembatalan permohonan tidak meninggalkan saldo MAK menggantung.
        $alokasiList = AlokasiMAK::where('nomor_surat', $nomorSurat)->get();
        foreach ($alokasiList as $alokasi) {
            if ($mak = AnggaranMAK::find($alokasi->kode_mak)) {
                $mak->sisa_pagu_mak = (float) $mak->sisa_pagu_mak + (float) $alokasi->nominal_alokasi;
                $mak->save();
            }
            $alokasi->delete();
        }

        $permohonanFiles = [
            $permohonan->file_permohonan,
            $permohonan->file_kak,
            $permohonan->file_spesifikasi_teknis,
            $permohonan->file_memo_cek_mak,
            $permohonan->file_memo_ketersediaan_mak,
        ];

        if (! empty($permohonan->dokumen_lampiran) && is_array($permohonan->dokumen_lampiran)) {
            foreach ($permohonan->dokumen_lampiran as $doc) {
                if (! empty($doc['path'])) {
                    $permohonanFiles[] = $doc['path'];
                }
            }
        }

        foreach ($permohonanFiles as $filePath) {
            if (! empty($filePath) && Storage::disk('public')->exists($filePath)) {
                Storage::disk('public')->delete($filePath);
            }
        }
    }
}
