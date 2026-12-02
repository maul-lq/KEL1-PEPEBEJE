<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani validasi otorisasi anti-IDOR per kategori dokumen serta menghasilkan aliran biner PDF resmi untuk diunduh.
 */

namespace App\Services\DokumenPdf;

use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\PenerimaanBarang;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Storage;

/**
 * Layanan Otorisasi dan Streaming Dokumen PDF Resmi
 *
 * Mengisolasi seluruh pengecekan izin akses lintas jenis dokumen (`permohonan`, `paket`, `spk`, `bast`, `transfer`)
 * beserta pembentukan byte stream PDF ringkas agar HomeController tetap fokus pada routing HTTP.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Respons HTTP `application/pdf` siap unduh dengan header `Content-Disposition`.
 *
 * Contoh pemanggilan:
 * `return app(AuthorizeAndStreamPdfService::class)->stream($user, 'spk', $id);`
 */
class AuthorizeAndStreamPdfService
{
    /**
     * Memverifikasi hak akses dokumen berdasarkan kategori lalu menghasilkan aliran biner PDF-1.4 siap unduh.
     *
     * @param  User|null  $user  Pengguna yang meminta unduhan PDF.
     * @param  string  $jenis  Kategori dokumen (`permohonan`, `paket`, `spk`, `bast`, atau `transfer`).
     * @param  string  $id  Nomor surat atau referensi dokumen target.
     * @return Response Respons biner PDF berstatus 200.
     *
     * Contoh pemanggilan:
     * `return $pdfService->stream(Auth::user(), 'bast', 'BAST-001');`
     */
    public function stream(?User $user, string $jenis, string $id): Response
    {
        if (! $user || ! $user->hasPermission('dokumen.unduh_pdf')) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin untuk mengunduh dokumen PDF.');
        }

        $jenisKey = strtolower(trim($jenis));
        $candidateIds = array_values(array_unique([$id, urldecode($id), rawurldecode($id)]));

        $uploadedPdfPath = null;
        // memverifikasi keberadaan entitas dan otorisasi per jenis dokumen agar endpoint PDF tidak menjadi celah IDOR lintas peran.
        match ($jenisKey) {
            'permohonan' => $this->authorizePermohonanPdfAccess($user, $candidateIds),
            'paket' => $this->authorizePaketPdfAccess($user, $candidateIds),
            'spk' => $this->authorizeSpkPdfAccess($user, $candidateIds),
            'bast' => $uploadedPdfPath = $this->authorizeBastPdfAccess($user, $candidateIds),
            'transfer' => $this->authorizeTransferPdfAccess($user, $candidateIds),
            default => abort(404, 'Jenis dokumen PDF tidak dikenali.'),
        };

        $safeId = preg_replace('/[^A-Za-z0-9._-]+/', '_', $id) ?: 'dokumen';
        $filename = "Dokumen_{$jenisKey}_{$safeId}.pdf";

        // menyalurkan berkas PDF asli yang diunggah petugas (misalnya BAST bertanda tangan) bila sudah tersedia di storage publik.
        if (is_string($uploadedPdfPath) && $uploadedPdfPath !== '' && Storage::disk('public')->exists($uploadedPdfPath)) {
            $ext = strtolower(pathinfo($uploadedPdfPath, PATHINFO_EXTENSION));
            $contentType = $ext === 'pdf'
                ? 'application/pdf'
                : (Storage::disk('public')->mimeType($uploadedPdfPath) ?: 'application/pdf');
            $downloadName = $ext === 'pdf' ? $filename : "Dokumen_{$jenisKey}_{$safeId}.{$ext}";

            return response(Storage::disk('public')->get($uploadedPdfPath), 200, [
                'Content-Type' => $contentType,
                'Content-Disposition' => 'attachment; filename="'.$downloadName.'"',
            ]);
        }
        $title = strtoupper('DOKUMEN RESMI '.str_replace('_', ' ', $jenisKey));
        $subtitle = "Nomor Dokumen / Referensi: {$id}";
        $meta = 'Politeknik Negeri Jakarta - Diunduh pada '.now()->format('d/m/Y H:i:s');

        // merakit byte stream PDF-1.4 minimal langsung di memori agar endpoint ini bebas overhead render view saat hanya butuh bukti cepat.
        $pdfStream = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n3 0 obj<</Type/Page/MediaBox[0 0 595 842]/Parent 2 0 R/Contents 4 0 R>>endobj\n4 0 obj<</Length 180>>stream\nBT /F1 12 Tf 50 800 Td (".addslashes($title).') Tj /F1 10 Tf 50 780 Td ('.addslashes($subtitle).') Tj /F1 8 Tf 50 760 Td ('.addslashes($meta).") Tj ET\nendstream\nendobj\nxref\n0 5\n0000000000 65535 f\n0000000009 00000 n\n0000000056 00000 n\n0000000111 00000 n\n0000000212 00000 n\ntrailer<</Size 5/Root 1 0 R>>\nstartxref\n430\n%%EOF";

        return response($pdfStream, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'attachment; filename="'.$filename.'"',
        ]);
    }

    /**
     * Memeriksa hak unduh PDF bukti permohonan agar pengguna `view_own` tidak dapat mengunduh surat unit lain.
     *
     * @param  User  $user  Pengguna yang meminta unduhan PDF permohonan.
     * @param  array<int, string>  $candidateIds  Variasi nomor surat mentah dan terdekode URL.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->authorizePermohonanPdfAccess($user, [$id]);`
     */
    private function authorizePermohonanPdfAccess(User $user, array $candidateIds): void
    {
        if (! $user->hasAnyPermission([
            'permohonan.view_own',
            'permohonan.view_all',
            'paket.create',
            'paket.view_all',
            'reviu.ppk',
            'verifikasi.wadir_2_view',
            'verifikasi.ppk_approve',
            'verifikasi.bidang_2_view',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin melihat atau mengunduh dokumen permohonan.');
        }

        $permohonan = PermohonanPengadaan::whereIn('nomor_surat', $candidateIds)->firstOrFail();

        if ($user->hasAnyPermission([
            'permohonan.view_all',
            'paket.create',
            'paket.view_all',
            'verifikasi.wadir_2_view',
            'verifikasi.bidang_2_view',
        ])) {
            return;
        }

        $isOwner = $user->hasPermission('permohonan.view_own') && (int) $permohonan->id_user === (int) $user->id_user;
        $isAssignedPpk = $user->hasAnyPermission(['verifikasi.ppk_approve', 'reviu.ppk'])
            && ((int) $permohonan->id_user_ppk_awal === (int) $user->id_user
                || PaketPengadaan::where('nomor_surat', $permohonan->nomor_surat)->where('id_user_ppk', $user->id_user)->exists());

        if (! $isOwner && ! $isAssignedPpk) {
            abort(403, 'Akses Ditolak: Anda hanya dapat mengunduh dokumen permohonan yang menjadi hak akses Anda.');
        }
    }

    /**
     * Memeriksa hak unduh PDF dokumen paket berdasarkan cakupan paket RBAC pengguna.
     *
     * @param  User  $user  Pengguna aktif peminta dokumen.
     * @param  array<int, string>  $candidateIds  Variasi nomor paket.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->authorizePaketPdfAccess($user, [$id]);`
     */
    private function authorizePaketPdfAccess(User $user, array $candidateIds): void
    {
        $paket = PaketPengadaan::whereIn('nomor_paket', $candidateIds)->firstOrFail();

        if (! PaketPengadaan::where('nomor_paket', $paket->nomor_paket)->forUser($user)->exists()) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki hak akses terhadap dokumen paket pengadaan ini.');
        }
    }

    /**
     * Memeriksa hak unduh PDF Kontrak atau SPK beserta isolasi penugasan PP dan PPK.
     *
     * @param  User  $user  Pengguna aktif peminta dokumen SPK.
     * @param  array<int, string>  $candidateIds  Variasi nomor SPK.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->authorizeSpkPdfAccess($user, [$id]);`
     */
    private function authorizeSpkPdfAccess(User $user, array $candidateIds): void
    {
        if (! $user->hasAnyPermission([
            'spk.create',
            'reviu.pp',
            'reviu.ppk',
            'paket.view_all',
            'paket.view_assigned',
            'penerimaan.view',
            'pembayaran.pengajuan',
            'pembayaran.spp_terbitkan',
            'monitoring.view',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengunduh dokumen Kontrak atau SPK.');
        }

        $spk = KontrakSPK::with('paket')->whereIn('nomor_spk', $candidateIds)->firstOrFail();

        if (! $user->hasAnyPermission(['paket.view_all', 'spk.create', 'penerimaan.view', 'pembayaran.pengajuan', 'pembayaran.spp_terbitkan'])
            && $user->hasAnyPermission(['paket.view_assigned', 'reviu.pp', 'reviu.ppk'])) {
            $isAssigned = $spk->paket && ((int) $spk->paket->id_user_ppk === (int) $user->id_user || (int) $spk->paket->id_user_pp === (int) $user->id_user);
            if (! $isAssigned) {
                abort(403, 'Akses Ditolak: Dokumen Kontrak atau SPK ini bukan bagian dari penugasan Anda.');
            }
        }
    }

    /**
     * Memeriksa hak unduh PDF dokumen Berita Acara Serah Terima (BAST) dan mengembalikan path berkas fisik bila tersedia.
     *
     * @param  User  $user  Pengguna aktif peminta dokumen BAST.
     * @param  array<int, string>  $candidateIds  Variasi nomor BAST.
     * @return string|null Path relatif di disk `public` apabila BAST bertanda tangan telah diunggah, atau null.
     *
     * Contoh pemanggilan:
     * `$path = $this->authorizeBastPdfAccess($user, [$id]);`
     */
    private function authorizeBastPdfAccess(User $user, array $candidateIds): ?string
    {
        if (! $user->hasAnyPermission([
            'penerimaan.view',
            'penerimaan.bast_create',
            'penerimaan.bast_sign',
            'paket.view_all',
            'paket.view_assigned',
            'spk.create',
            'pembayaran.pengajuan',
            'pembayaran.spp_terbitkan',
            'pembayaran.memo_ppk',
            'pembayaran.memo_wadir2',
            'pembayaran.pencairan_sp2d',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengunduh dokumen BAST.');
        }

        $penerimaan = PenerimaanBarang::whereIn('nomor_bast', $candidateIds)->firstOrFail();

        return $penerimaan->file_bast_signed;
    }

    /**
     * Memeriksa hak unduh PDF bukti transaksi pencairan atau transfer bank SP2D.
     *
     * @param  User  $user  Pengguna aktif peminta bukti transfer.
     * @param  array<int, string>  $candidateIds  Variasi nomor transaksi bank.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->authorizeTransferPdfAccess($user, [$id]);`
     */
    private function authorizeTransferPdfAccess(User $user, array $candidateIds): void
    {
        if (! $user->hasAnyPermission([
            'pembayaran.pencairan_sp2d',
            'pembayaran.spp_terbitkan',
            'pembayaran.pengajuan',
            'pembayaran.memo_wadir2',
            'pembayaran.memo_ppk',
            'laporan.rekapitulasi',
        ])) {
            abort(403, 'Akses Ditolak: Anda tidak memiliki izin mengunduh bukti transaksi pencairan.');
        }

        $transaksi = TransaksiPencairan::with('pembayaran.paket')
            ->whereIn('nomor_transaksi_bank', $candidateIds)
            ->firstOrFail();

        if ($user->hasPermission('pembayaran.memo_ppk')
            && ! $user->hasAnyPermission(['pembayaran.pencairan_sp2d', 'pembayaran.spp_terbitkan', 'pembayaran.pengajuan', 'pembayaran.memo_wadir2', 'laporan.rekapitulasi'])
            && (int) ($transaksi->pembayaran?->paket?->id_user_ppk) !== (int) $user->id_user) {
            abort(403, 'Akses Ditolak: Bukti transaksi pencairan ini bukan bagian dari paket PPK Anda.');
        }
    }
}
