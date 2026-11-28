<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan ini menangani pengiriman notifikasi siklus pengajuan permohonan dan verifikasi paralel tahap 1–2 (Perencanaan, Bidang 2, Wadir II, PPK Awal).
 */

namespace App\Services\Notifikasi;

use App\Models\AnggaranMAK;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;

/**
 * Layanan Notifikasi Tahap Permohonan & Verifikasi Paralel (PermohonanLifecycleNotifier)
 *
 * memisahkan notifikasi fase pra-pemaketan agar perubahan alur disposisi Wadir II, Perencanaan,
 * dan PPK awal terisolasi rapi dari fase eksekusi kontrak dan pencairan dana.
 *
 * Parameter konstruktor: `$dispatcher` (NotificationChannelDispatcher).
 * Nilai kembali         : Instance layanan notifikasi tahap permohonan.
 *
 * Contoh pemanggilan:
 * `$permohonanNotifier->notifyKeputusanWadir2($permohonan, 'disetujui', $catatan);`
 */
class PermohonanLifecycleNotifier
{
    public function __construct(
        private readonly NotificationChannelDispatcher $dispatcher
    ) {}

    /**
     * memberi tahu Perencanaan dan pemantau Bidang 2 ketika unit kerja mengajukan permohonan pengadaan baru.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan baru.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPengajuanBaru($permohonan);`
     */
    public function notifyPengajuanBaru(PermohonanPengadaan $permohonan): void
    {
        $estimasi = number_format($permohonan->estimasi_total_pagu ?? $permohonan->anggaran_diajukan ?? 0, 0, ',', '.');
        $unitName = $permohonan->unit->nama_unit ?? $permohonan->kode_unit;

        $this->dispatcher->kirimKePeran(
            'perencanaan',
            "Usulan Pengadaan Baru (Cek Anggaran & PPK): {$permohonan->nomor_surat}",
            "Unit {$unitName} mengajukan permohonan baru: '{$permohonan->perihal}' (Estimasi Rp {$estimasi}). Silakan tentukan pos anggaran dan tetapkan PPK awal.",
            'verifikasi',
            $permohonan->nomor_surat
        );

        // mengirimkan informasi pasif bagi pemegang izin lihat usulan Bidang II tanpa instruksi verifikasi atau pembuatan memo.
        $this->dispatcher->kirimKePeran(
            'staff_bidang_2',
            "Pemantauan Usulan Pengadaan Baru: {$permohonan->nomor_surat}",
            "Unit {$unitName} mengajukan permohonan baru: '{$permohonan->perihal}' (Estimasi Rp {$estimasi}). Usulan sedang diteruskan ke Bagian Perencanaan.",
            'verifikasi',
            $permohonan->nomor_surat
        );
    }

    /**
     * memberi tahu Bagian Perencanaan dan pemantau Bidang II bahwa unit pengaju telah mengirimkan berkas revisi permohonan.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan hasil perbaikan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPengajuanRevisi($permohonanRevisi);`
     */
    public function notifyPengajuanRevisi(PermohonanPengadaan $permohonan): void
    {
        $unitName = $permohonan->unit->nama_unit ?? $permohonan->kode_unit;

        $this->dispatcher->kirimKePeran(
            'perencanaan',
            "Revisi Usulan Pengadaan: {$permohonan->nomor_surat}",
            "Unit {$unitName} memperbarui dokumen usulan pengadaan '{$permohonan->perihal}' (Revisi ke-{$permohonan->revisi_ke}). Silakan periksa kembali pos anggaran dan PPK terkait.",
            'verifikasi',
            $permohonan->nomor_surat
        );

        $this->dispatcher->kirimKePeran(
            'staff_bidang_2',
            "Pemantauan Revisi Usulan Pengadaan: {$permohonan->nomor_surat}",
            "Unit {$unitName} memperbarui dokumen usulan pengadaan '{$permohonan->perihal}' (Revisi ke-{$permohonan->revisi_ke}).",
            'verifikasi',
            $permohonan->nomor_surat
        );
    }

    /**
     * mengarahkan notifikasi revisi langsung ke Bagian Perencanaan apabila usulan yang direvisi sebelumnya sudah sampai tahap verifikasi MAK.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan hasil revisi.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyRevisiKePerencanaan($permohonanRevisi);`
     */
    public function notifyRevisiKePerencanaan(PermohonanPengadaan $permohonan): void
    {
        $judul = "Revisi Usulan Pengadaan (Pasca-Anggaran): {$permohonan->nomor_surat}";
        $unitName = $permohonan->unit->nama_unit ?? $permohonan->kode_unit;

        $pesan = "Unit {$unitName} telah memperbarui dokumen usulan pengadaan '{$permohonan->perihal}' (Revisi ke-{$permohonan->revisi_ke}). Silakan periksa ketersediaan pos anggaran dan teruskan ke pemeriksa terkait.";

        $this->dispatcher->kirimKePeran('perencanaan', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);

        // mengirimkan pemberitahuan baca-saja ke pemegang izin pantau Bidang II agar progres revisi tetap terpantau tanpa memberi tugas verifikasi.
        $this->dispatcher->kirimKePeran(
            'staff_bidang_2',
            "Pemantauan Revisi Usulan Pengadaan: {$permohonan->nomor_surat}",
            "Unit {$unitName} memperbarui dokumen usulan pengadaan '{$permohonan->perihal}' (Revisi ke-{$permohonan->revisi_ke}). Berkas sedang diperiksa kembali oleh Bagian Perencanaan.",
            'verifikasi',
            $permohonan->nomor_surat
        );
    }

    /**
     * memberi tahu Bagian Perencanaan ketika Staf Bidang 2 mengirim Memo Cek MAK untuk pemeriksaan pos anggaran.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan terkait.
     * @param  string|null  $nomorMemo  nomor memo referensi opsional.
     * @param  string|null  $catatan  catatan verifikator opsional.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyMemoCekMak($permohonan, $nomorMemo, $catatan);`
     */
    public function notifyMemoCekMak(PermohonanPengadaan $permohonan, ?string $nomorMemo = null, ?string $catatan = null): void
    {
        $memoRef = $nomorMemo ?: ($permohonan->nomor_memo_cek_mak ?: '-');
        $judul = "Memo Cek Anggaran dari Bidang 2: {$permohonan->nomor_surat}";
        $pesan = "Bidang 2 mengirimkan Memo Cek Anggaran ({$memoRef}) untuk usulan '{$permohonan->perihal}'. Catatan: ".($catatan ?: 'Mohon periksa/siapkan pos anggaran dan pilih PPK').'.';

        $this->dispatcher->kirimKePeran('perencanaan', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
    }

    /**
     * mendistribusikan hasil keputusan Wadir 2 (disetujui, ditolak, atau revisi) ke pihak berikutnya yang menunggu giliran.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan terkait.
     * @param  string  $keputusan  nilai keputusan ('disetujui', 'ditolak', atau 'revisi').
     * @param  string|null  $catatan  alasan keputusan wajib untuk penolakan/revisi.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyKeputusanWadir2($permohonan, 'disetujui', $catatan);`
     */
    public function notifyKeputusanWadir2(PermohonanPengadaan $permohonan, string $keputusan, ?string $catatan = null): void
    {
        if ($keputusan === 'revisi') {
            if ($permohonan->id_user) {
                $judul = "Usulan Pengadaan Diminta Revisi Wadir 2: {$permohonan->nomor_surat}";
                $pesan = "Usulan permohonan '{$permohonan->perihal}' diminta revisi oleh Wakil Direktur II. Alasan: ".($catatan ?: 'Perlu perbaikan berkas usulan').'. Silakan periksa catatan dan ajukan revisi.';

                $this->dispatcher->kirimKeUser($permohonan->id_user, $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
            }

            return;
        }

        if ($keputusan === 'ditolak') {
            $this->notifyPenolakanWadir2($permohonan, $catatan ?: 'Usulan tidak dilanjutkan');

            return;
        }

        // hanya meneruskan ke PPBJ bila persetujuan Wadir 2 dan PPK awal sudah lengkap; jika belum, beri tahu PPK awal atau Perencanaan.
        if ($permohonan->status_permohonan === PermohonanPengadaan::STATUS_DISETUJUI) {
            $this->notifyPersetujuanPenuh($permohonan, $permohonan->kode_mak);
        } elseif ($permohonan->id_user_ppk_awal) {
            $judul = "Persetujuan Wadir 2 Dicatat: {$permohonan->nomor_surat}";
            $pesan = "Wakil Direktur II telah menyetujui kegiatan '{$permohonan->perihal}'. Menunggu persetujuan usulan awal oleh PPK untuk diteruskan ke Unit Pengadaan.";

            $this->dispatcher->kirimKeUser($permohonan->id_user_ppk_awal, $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
        } else {
            $judul = "Persetujuan Wadir 2 Dicatat: {$permohonan->nomor_surat}";
            $pesan = "Wakil Direktur II telah menyetujui usulan '{$permohonan->perihal}'. Menunggu penyelesaian verifikasi anggaran oleh Bagian Perencanaan.";

            $this->dispatcher->kirimKePeran('perencanaan', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
        }
    }

    /**
     * mengirimkan notifikasi tindak lanjut setelah PPK awal terpilih memberi keputusan setuju atau tolak.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan terkait.
     * @param  string  $keputusan  keputusan PPK ('ditolak' atau 'disetujui').
     * @param  string|null  $catatan  catatan alasan penolakan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyKeputusanPpkAwal($permohonan, 'disetujui', $catatan);`
     */
    public function notifyKeputusanPpkAwal(PermohonanPengadaan $permohonan, string $keputusan, ?string $catatan = null): void
    {
        if ($keputusan === 'ditolak') {
            if ($permohonan->id_user) {
                $judul = "Usulan Pengadaan Ditolak PPK: {$permohonan->nomor_surat}";
                $pesan = "Usulan permohonan '{$permohonan->perihal}' ditolak oleh Pejabat Pembuat Komitmen (PPK). Alasan: ".($catatan ?: 'Perlu perbaikan spesifikasi/Kerangka Acuan').'.';

                $this->dispatcher->kirimKeUser($permohonan->id_user, $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
            }

            return;
        }

        if ($permohonan->status_permohonan === PermohonanPengadaan::STATUS_DISETUJUI) {
            $this->notifyPersetujuanPenuh($permohonan, $permohonan->kode_mak);
        } else {
            $judul = "Persetujuan Awal PPK Dicatat: {$permohonan->nomor_surat}";
            $pesan = "PPK terpilih telah menyetujui usulan '{$permohonan->perihal}'. Menunggu persetujuan kegiatan oleh Wakil Direktur II.";

            $this->dispatcher->kirimKePeran('wadir_2', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
        }
    }

    /**
     * memberi tahu Wadir 2 dan PPK terpilih (yang belum menyetujui) setelah Bagian Perencanaan memastikan ketersediaan MAK.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan terkait.
     * @param  AnggaranMAK  $mak  pos anggaran terpilih.
     * @param  string  $keputusan  nilai keputusan ('tahan' atau 'alokasi').
     * @param  string|null  $catatan  catatan penahanan anggaran.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyAlokasiMak($permohonan, $mak, 'alokasi', $catatan);`
     */
    public function notifyAlokasiMak(PermohonanPengadaan $permohonan, AnggaranMAK $mak, string $keputusan, ?string $catatan = null): void
    {
        if ($keputusan === 'tahan') {
            if ($permohonan->id_user) {
                $judul = "Anggaran Usulan Ditahan: {$permohonan->nomor_surat}";
                $pesan = "Bagian Perencanaan menandai usulan '{$permohonan->perihal}' sebagai menunggu anggaran. Catatan: ".($catatan ?: 'Anggaran belum tersedia').'.';

                $this->dispatcher->kirimKeUser($permohonan->id_user, $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
            }

            return;
        }

        if ($permohonan->status_permohonan === PermohonanPengadaan::STATUS_DISETUJUI) {
            $this->notifyPersetujuanPenuh($permohonan, $mak->kode_mak);

            return;
        }

        $memoRef = $permohonan->nomor_memo_ketersediaan_mak ?: '-';
        $judul = "Memo Ketersediaan Anggaran ({$mak->kode_mak}): {$permohonan->nomor_surat}";
        $pesan = "Tim Perencanaan memastikan ketersediaan Pos Anggaran {$mak->kode_mak} (Memo: {$memoRef}) untuk usulan '{$permohonan->perihal}'. Mohon persetujuan agar berkas diteruskan ke Unit Pengadaan.";

        $wadirAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_WADIR_2)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        $ppkAcc = VerifikasiParalel::where('nomor_surat', $permohonan->nomor_surat)
            ->where('role_verifikator', VerifikasiParalel::ROLE_PPK)
            ->where('status_keputusan', 'disetujui')
            ->exists();

        // hanya mengirim notifikasi ke verifikator yang statusnya masih menunggu agar pihak yang sudah ACC lebih awal tidak mendapat alert berulang.
        if (! $wadirAcc) {
            $this->dispatcher->kirimKePeran('wadir_2', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
        }

        if (! $ppkAcc && $permohonan->id_user_ppk_awal) {
            $this->dispatcher->kirimKeUser($permohonan->id_user_ppk_awal, $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);
        }
    }

    /**
     * mengabarkan persetujuan penuh (MAK + Wadir 2 + PPK) ke unit pemohon serta seluruh petugas PPBJ agar paket segera didaftarkan.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan terkait.
     * @param  string|null  $kodeMak  kode MAK teralokasi opsional.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPersetujuanPenuh($permohonan, $mak->kode_mak);`
     */
    public function notifyPersetujuanPenuh(PermohonanPengadaan $permohonan, ?string $kodeMak = null): void
    {
        $makInfo = $kodeMak ? " pada Pos Anggaran {$kodeMak}" : '';

        if ($permohonan->id_user) {
            $judulUser = "Permohonan Pengadaan Disetujui: {$permohonan->nomor_surat}";
            $pesanUser = "Usulan pengadaan '{$permohonan->perihal}' telah disetujui lengkap oleh Bidang 2 (Wadir 2) dan PPK{$makInfo}. Dokumen otomatis diteruskan ke Unit Pengadaan.";

            $this->dispatcher->kirimKeUser($permohonan->id_user, $judulUser, $pesanUser, 'verifikasi', $permohonan->nomor_surat);
        }

        $judulPpbj = "Paket Siap Didaftarkan Unit Pengadaan: {$permohonan->nomor_surat}";
        $pesanPpbj = "Usulan '{$permohonan->perihal}' nomor {$permohonan->nomor_surat} telah disetujui penuh oleh Wadir 2 dan PPK. Silakan daftarkan paket dan tentukan metode pengadaan (Belanja Langsung / Non-Tender / Tender Terbuka).";

        $this->dispatcher->kirimKePeran('ppbj', $judulPpbj, $pesanPpbj, 'verifikasi', $permohonan->nomor_surat);
    }

    /**
     * mengirimkan notifikasi penolakan permanen Wadir 2 kepada pengaju, pemegang izin alokasi anggaran, dan PPK awal terpilih.
     *
     * @param  PermohonanPengadaan  $permohonan  entitas permohonan yang ditolak.
     * @param  string  $alasanText  alasan penolakan tertulis.
     * @return void Tidak mengembalikan nilai.
     */
    private function notifyPenolakanWadir2(PermohonanPengadaan $permohonan, string $alasanText): void
    {
        if ($permohonan->id_user) {
            $judulPengusul = "Usulan Pengadaan Ditolak Wadir 2: {$permohonan->nomor_surat}";
            $pesanPengusul = "Usulan permohonan '{$permohonan->perihal}' ditolak oleh Wakil Direktur II. Alasan: {$alasanText}.";

            $this->dispatcher->kirimKeUser($permohonan->id_user, $judulPengusul, $pesanPengusul, 'verifikasi', $permohonan->nomor_surat);
        }

        // memberi tahu pemegang izin alokasi anggaran bahwa usulan dihentikan permanen dan saldo pos anggaran telah dikembalikan.
        $makInfo = $permohonan->kode_mak ? " pada Pos Anggaran {$permohonan->kode_mak}" : '';
        $this->dispatcher->kirimKeIzin(
            'anggaran.mak_alokasi',
            "Usulan Ditolak Wadir 2 (Anggaran Dipulihkan): {$permohonan->nomor_surat}",
            "Usulan '{$permohonan->perihal}' nomor {$permohonan->nomor_surat}{$makInfo} ditolak oleh Wakil Direktur II (Alasan: {$alasanText}). Alokasi pagu surat ini telah dikembalikan ke sisa pos anggaran.",
            'verifikasi',
            $permohonan->nomor_surat
        );

        // memberi tahu hanya akun PPK awal yang ditugaskan selama akun aktif dan memegang izin verifikasi.ppk_approve.
        if ($permohonan->id_user_ppk_awal) {
            $ppkTerpilih = User::find($permohonan->id_user_ppk_awal);
            if ($ppkTerpilih && $ppkTerpilih->status_aktif && $ppkTerpilih->hasPermission('verifikasi.ppk_approve')) {
                $this->dispatcher->kirimKeUser(
                    $ppkTerpilih,
                    "Usulan Pengadaan Ditolak Wadir 2: {$permohonan->nomor_surat}",
                    "Usulan '{$permohonan->perihal}' nomor {$permohonan->nomor_surat} yang ditugaskan kepada Anda telah ditolak oleh Wakil Direktur II. Alasan: {$alasanText}.",
                    'verifikasi',
                    $permohonan->nomor_surat
                );
            }
        }
    }
}
