<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan ini menangani pengiriman notifikasi siklus pelaksanaan pengadaan tahap 3–8 (Pemaketan, Reviu, SPK, Penerimaan Barang, Pembayaran, dan SP2D).
 */

namespace App\Services\Notifikasi;

use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\TransaksiPencairan;
use App\Models\User;

/**
 * Layanan Notifikasi Tahap Eksekusi Pengadaan (PengadaanExecutionNotifier)
 *
 * menampung seluruh trigger notifikasi sejak registrasi paket hingga pelunasan SP2D
 * supaya daftar penerima lintas unit (PPBJ, PP, PPK, Perlengkapan, Keuangan) terkelola jelas.
 *
 * Parameter konstruktor: `$dispatcher` (NotificationChannelDispatcher).
 * Nilai kembali         : Instance layanan notifikasi tahap eksekusi pengadaan.
 *
 * Contoh pemanggilan:
 * `$execNotifier->notifyPenerbitanKontrak($kontrak);`
 */
class PengadaanExecutionNotifier
{
    public function __construct(
        private readonly NotificationChannelDispatcher $dispatcher
    ) {}

    /**
     * mengirim penugasan paket pengadaan baru ke akun PPK dan/atau Pejabat Pengadaan (PP) yang ditunjuk saat registrasi paket.
     *
     * @param  PaketPengadaan  $paket  entitas paket baru.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPendaftaranPaket($paket);`
     */
    public function notifyPendaftaranPaket(PaketPengadaan $paket): void
    {
        $judul = "Penugasan Paket Pengadaan Baru: {$paket->kode_paket}";
        $hps = number_format($paket->nilai_hps ?? 0, 0, ',', '.');
        $routing = strtoupper(str_replace('_', ' ', $paket->jalur_routing ?? ''));

        $pesan = "Anda ditugaskan mengawal paket '{$paket->nama_paket}' (Perkiraan Harga Rp {$hps}, Jalur: {$routing}). Harap lakukan penelaahan Kerangka Acuan dan persiapan pengadaan.";

        if ($paket->id_user_ppk) {
            $this->dispatcher->kirimKeUser($paket->id_user_ppk, $judul, $pesan, 'verifikasi', $paket->nomor_paket);
        }

        if ($paket->id_user_pp) {
            $this->dispatcher->kirimKeUser($paket->id_user_pp, $judul, $pesan, 'verifikasi', $paket->nomor_paket);
        }
    }

    /**
     * memberi tahu akun PPK baru yang menerima pelimpahan tugas pengawalan paket pengadaan.
     *
     * @param  PaketPengadaan  $paket  paket yang dialihkan.
     * @param  User  $ppkBaru  akun PPK pengganti.
     * @param  string|null  $alasan  alasan pengalihan tugas.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyReassignPpk($paket, $ppkBaru, $alasan);`
     */
    public function notifyReassignPpk(PaketPengadaan $paket, User $ppkBaru, ?string $alasan = null): void
    {
        $judul = "Pelimpahan Paket Pengadaan: {$paket->kode_paket}";
        $pesan = "Tugas pengawalan paket '{$paket->nama_paket}' dialihkan kepada Anda. Alasan: ".($alasan ?: 'Penyesuaian beban kerja PPK').'. Harap segera tindak lanjuti.';

        $this->dispatcher->kirimKeUser($ppkBaru->id_user, $judul, $pesan, 'verifikasi', $paket->nomor_paket);
    }

    /**
     * memberi tahu PPBJ dan pengusul awal apabila PP atau PPK meminta perbaikan berkas persiapan pengadaan.
     *
     * @param  PaketPengadaan  $paket  paket terkait.
     * @param  string  $statusReviu  status hasil reviu.
     * @param  string|null  $catatan  catatan perbaikan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyReviuDokumen($paket, 'perlu_perbaikan', $catatan);`
     */
    public function notifyReviuDokumen(PaketPengadaan $paket, string $statusReviu, ?string $catatan = null): void
    {
        if ($statusReviu === 'perlu_perbaikan') {
            $judul = "Revisi Dokumen Diperlukan: {$paket->kode_paket}";
            $pesan = "Pejabat penelaah meminta perbaikan berkas untuk paket '{$paket->nama_paket}'. Catatan: ".($catatan ?: 'Perbaiki spesifikasi teknis / perkiraan harga').'.';

            $this->dispatcher->kirimKePeran('ppbj', $judul, $pesan, 'pengingat', $paket->nomor_paket);

            if ($paket->permohonan && $paket->permohonan->id_user) {
                $this->dispatcher->kirimKeUser($paket->permohonan->id_user, $judul, $pesan, 'pengingat', $paket->nomor_paket);
            }
        }
    }

    /**
     * meneruskan hasil verifikasi kelengkapan & harga negosiasi dari PP (jalur 50-200jt) kepada PPK penanggung jawab.
     *
     * @param  PaketPengadaan  $paket  paket terkait.
     * @param  string|null  $catatan  catatan verifikasi dari PP.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyReviewPpKePpk($paket, $catatan);`
     */
    public function notifyReviewPpKePpk(PaketPengadaan $paket, ?string $catatan = null): void
    {
        if (! $paket->id_user_ppk) {
            return;
        }

        $hargaAkhir = number_format((float) ($paket->nominal_harga_akhir ?? $paket->nilai_hasil_negosiasi ?? 0), 0, ',', '.');
        $judul = "Permintaan Persetujuan PPK atas Reviu Pejabat Pengadaan: {$paket->nomor_paket}";
        $pesan = "Pejabat Pengadaan telah memverifikasi kelengkapan paket '{$paket->nama_paket}' (Harga Akhir Rp {$hargaAkhir}). Catatan: ".($catatan ?: 'Berkas lengkap, mohon persetujuan PPK').'.';

        $this->dispatcher->kirimKeUser($paket->id_user_ppk, $judul, $pesan, 'verifikasi', $paket->nomor_paket);
    }

    /**
     * memberi tahu Pejabat Pengadaan (PP) bahwa PPK telah menyetujui paket 50-200jt sehingga eksekusi belanja siap dilakukan.
     *
     * @param  PaketPengadaan  $paket  paket terkait.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyApprovalPpkKePp($paket);`
     */
    public function notifyApprovalPpkKePp(PaketPengadaan $paket): void
    {
        $judul = "Persetujuan PPK Diterbitkan (Siap Belanja): {$paket->nomor_paket}";
        $pesan = "PPK telah memberikan persetujuan pada paket '{$paket->nama_paket}'. Silakan Pejabat Pengadaan melanjutkan proses belanja.";

        if ($paket->id_user_pp) {
            $this->dispatcher->kirimKeUser($paket->id_user_pp, $judul, $pesan, 'verifikasi', $paket->nomor_paket);
        } else {
            $this->dispatcher->kirimKePeran('pp', $judul, $pesan, 'verifikasi', $paket->nomor_paket);
        }
    }

    /**
     * memberi tahu PPBJ setelah PP atau PPK selesai mengeksekusi belanja agar PPBJ segera mengunggah dokumen kontrak terkait.
     *
     * @param  PaketPengadaan  $paket  paket terkait.
     * @param  string  $rolePelaksana  aktor pelaksana belanja ('pp' atau 'ppk').
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifySiapUploadDokumenPpbj($paket, 'pp');`
     */
    public function notifySiapUploadDokumenPpbj(PaketPengadaan $paket, string $rolePelaksana): void
    {
        $judul = "Eksekusi Belanja Selesai (Unggah Dokumen): {$paket->nomor_paket}";
        $pesan = strtoupper($rolePelaksana)." telah melaksanakan belanja paket '{$paket->nama_paket}'. Silakan Unit Pengadaan mengunggah dokumen kontrak (Surat Pesanan / Kontrak Kerja / Surat Kontrak) dan mengatur Pengingat.";

        $this->dispatcher->kirimKePeran('ppbj', $judul, $pesan, 'spk', $paket->nomor_paket);
    }

    /**
     * menyebarkan tembusan penerbitan dokumen Kontrak/SPK ke Unit Perlengkapan, Bagian Keuangan, dan unit pengusul.
     *
     * @param  KontrakSPK  $kontrak  dokumen SPK yang baru diterbitkan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPenerbitanKontrak($kontrak);`
     */
    public function notifyPenerbitanKontrak(KontrakSPK $kontrak): void
    {
        $namaPaket = $kontrak->paket?->nama_paket ?? 'Pengadaan Barang/Jasa';
        $nilai = number_format($kontrak->nilai_kontrak ?? 0, 0, ',', '.');

        // mengirim tembusan ke Perlengkapan agar persiapan inspeksi barang dimulai sejak kontrak terbit.
        $judulPerlengkapan = "Tembusan Dokumen Kontrak Terbit: {$kontrak->nomor_spk}";
        $pesanPerlengkapan = "Dokumen Kontrak nomor {$kontrak->nomor_spk} untuk paket '{$namaPaket}' telah terbit. Harap pantau jadwal pengiriman penyedia dan persiapkan pemeriksaan barang.";
        $this->dispatcher->kirimKePeran('perlengkapan', $judulPerlengkapan, $pesanPerlengkapan, 'spk', $kontrak->nomor_paket);

        // mengirim tembusan ke Keuangan agar pos anggaran komitmen kontrak sudah dipantau sebelum tagihan SPP masuk.
        $judulKeuangan = "Tembusan Dokumen Kontrak Baru: {$kontrak->nomor_spk}";
        $pesanKeuangan = "Dokumen Kontrak nomor {$kontrak->nomor_spk} untuk paket '{$namaPaket}' senilai Rp {$nilai} telah terbit. Harap catat anggaran pada pos anggaran terkait.";
        $this->dispatcher->kirimKePeran('keuangan', $judulKeuangan, $pesanKeuangan, 'spk', $kontrak->nomor_paket);

        $idUserPengaju = $kontrak->paket?->permohonan?->id_user;
        if ($idUserPengaju) {
            $judulPengaju = "Dokumen Kontrak Diterbitkan: {$kontrak->nomor_spk}";
            $pesanPengaju = "Kontrak pengadaan '{$namaPaket}' telah diterbitkan ke pihak penyedia ({$kontrak->nomor_spk}). Penyedia akan segera melakukan pengiriman/pengerjaan.";
            $this->dispatcher->kirimKeUser($idUserPengaju, $judulPengaju, $pesanPengaju, 'spk', $kontrak->nomor_paket);
        }
    }

    /**
     * memberi tahu PPBJ dan pengusul setelah Perlengkapan menyelesaikan inspeksi fisik dan menerbitkan BAST.
     *
     * @param  PenerimaanBarang  $bast  entitas serah terima barang.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPenerimaanBarang($penerimaan);`
     */
    public function notifyPenerimaanBarang(PenerimaanBarang $bast): void
    {
        $nomorBast = $bast->nomor_bast;
        $namaPaket = $bast->paket?->nama_paket ?? 'Barang/Jasa Pengadaan';

        $judulPpbj = "Barang Diterima & Serah Terima Terbit: {$nomorBast}";
        $pesanPpbj = "Unit Perlengkapan telah menyelesaikan pemeriksaan fisik dan menerbitkan bukti serah terima {$nomorBast} untuk paket '{$namaPaket}'. Silakan ajukan berkas pembayaran.";
        $this->dispatcher->kirimKePeran('ppbj', $judulPpbj, $pesanPpbj, 'pembayaran', $bast->nomor_paket);

        $idUserPengaju = $bast->paket?->permohonan?->id_user;
        if ($idUserPengaju) {
            $judulUser = "Barang/Jasa Selesai Diterima: {$nomorBast}";
            $pesanUser = "Pengadaan '{$namaPaket}' telah tiba dan diverifikasi oleh Unit Perlengkapan ({$nomorBast}).";
            $this->dispatcher->kirimKeUser($idUserPengaju, $judulUser, $pesanUser, 'pengiriman', $bast->nomor_paket);
        }
    }

    /**
     * mengirim notifikasi tindak lanjut barang tidak sesuai kepada pemegang izin Unit Pengadaan (PPBJ) dan PPK penanggung jawab paket.
     *
     * @param  PenerimaanBarang  $bast  entitas pemeriksaan barang yang berstatus tidak sesuai.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyBarangTidakSesuai($penerimaan);`
     */
    public function notifyBarangTidakSesuai(PenerimaanBarang $bast): void
    {
        $bast->loadMissing(['paket.vendor', 'paket.kontrakSpk', 'paket.permohonan']);
        $nomorBast = $bast->nomor_bast;
        $namaPaket = $bast->paket?->nama_paket ?? 'Barang/Jasa Pengadaan';
        $namaVendor = $bast->paket?->vendor?->nama_vendor ?? 'Rekanan Penyedia';
        $catatan = trim((string) ($bast->catatan_pemeriksaan ?: 'Terdapat kerusakan fisik, kekurangan jumlah, atau kebutuhan pemeriksaan lanjutan.'));

        // menyiarkan notifikasi berbasis izin RBAC ke pemegang kewenangan pengadaan (PPBJ) untuk menindaklanjuti ke rekanan penyedia.
        $judulPpbj = "Klaim Garansi / Barang Tidak Sesuai: {$nomorBast}";
        $pesanPpbj = "Pemeriksaan fisik paket '{$namaPaket}' menemukan kondisi barang tidak sesuai (Penyedia: {$namaVendor}). Catatan: {$catatan} Segera tindak lanjuti klaim garansi atau penggantian barang ke rekanan penyedia.";
        $this->dispatcher->kirimKeIzin(['paket.create', 'spk.create'], $judulPpbj, $pesanPpbj, 'pengiriman', $bast->nomor_paket);

        // mengirim pemberitahuan terisolasi hanya kepada PPK penanggung jawab paket agar 3 akun PPK lain tidak terganggu.
        $ppkUserId = $bast->paket?->id_user_ppk ?? $bast->paket?->permohonan?->id_user_ppk_awal;
        if ($ppkUserId) {
            $judulPpk = "Tindak Lanjut Barang Tidak Sesuai: {$nomorBast}";
            $pesanPpk = "Pemeriksaan fisik paket '{$namaPaket}' oleh Unit Perlengkapan berstatus tidak sesuai (Penyedia: {$namaVendor}). Catatan: {$catatan} Paket tetap berada pada tahap pemeriksaan hingga barang pengganti dinyatakan sesuai.";
            $this->dispatcher->kirimKeUser($ppkUserId, $judulPpk, $pesanPpk, 'pengiriman', $bast->nomor_paket);
        }
    }

    /**
     * mengirim permintaan persetujuan memo pembayaran secara paralel kepada Wadir 2 dan PPK terkait.
     *
     * @param  Pembayaran  $pembayaran  pengajuan pembayaran baru.
     * @param  MemoBayar|null  $memoLevel1  objek memo level 1 opsional.
     * @param  MemoBayar|null  $memoLevel2  objek memo level 2 opsional.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPengajuanBayar($pembayaran, $memoWadir, $memoPpk);`
     */
    public function notifyPengajuanBayar(Pembayaran $pembayaran, ?MemoBayar $memoLevel1 = null, ?MemoBayar $memoLevel2 = null): void
    {
        $namaPaket = $pembayaran->paket?->nama_paket ?? 'Pengadaan';
        $nominal = number_format($pembayaran->nominal_pengajuan ?? 0, 0, ',', '.');

        $judul = "Pengajuan Dokumen Pembayaran: {$pembayaran->nomor_pembayaran}";
        $pesan = "Unit Pengadaan mengajukan pembayaran termin ke-{$pembayaran->tahap_termin} untuk paket '{$namaPaket}' sebesar Rp {$nominal}. Menunggu persetujuan memo.";

        $memos = collect([$memoLevel1, $memoLevel2])->filter();
        $memoWadir = $memos->firstWhere('role_approver', 'wadir_2');
        $memoPpk = $memos->firstWhere('role_approver', 'ppk');

        $wadirUserId = $memoWadir?->id_user;
        if ($wadirUserId) {
            $this->dispatcher->kirimKeUser($wadirUserId, $judul, $pesan, 'pembayaran', $pembayaran->nomor_paket);
        } else {
            $this->dispatcher->kirimKePeran('wadir_2', $judul, $pesan, 'pembayaran', $pembayaran->nomor_paket);
        }

        // mengarahkan notifikasi PPK langsung ke PPK pengawal paket agar 3 PPK lainnya tidak menerima gangguan tugas paket yang bukan miliknya.
        $ppkUserId = $memoPpk?->id_user ?? $pembayaran->paket?->id_user_ppk ?? $pembayaran->paket?->permohonan?->id_user_ppk_awal;
        if ($ppkUserId) {
            $this->dispatcher->kirimKeUser($ppkUserId, $judul, $pesan, 'pembayaran', $pembayaran->nomor_paket);
        } else {
            $this->dispatcher->kirimKePeran('ppk', $judul, $pesan, 'pembayaran', $pembayaran->nomor_paket);
        }
    }

    /**
     * memberi tahu PPBJ (dan pengusul saat ditolak) mengenai hasil persetujuan/penolakan memo bayar dari Wadir 2 atau PPK.
     *
     * @param  MemoBayar  $memo  entitas memo yang diputuskan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyApproveMemoBayar($memo);`
     */
    public function notifyApproveMemoBayar(MemoBayar $memo): void
    {
        $pembayaran = $memo->pembayaran;
        $namaPaket = $pembayaran?->paket?->nama_paket ?? 'Pengadaan';

        if ($memo->status_memo === 'ditolak') {
            $approverLabel = $memo->role_approver === 'wadir_2' ? 'Wakil Direktur II' : 'PPK';
            $judul = "Dokumen Pembayaran Ditolak: {$approverLabel}";
            $pesan = "Dokumen pembayaran untuk paket '{$namaPaket}' ditolak oleh {$approverLabel}. Alasan: ".($memo->catatan_memo ?: 'Perlu perbaikan berkas tagihan').'. Silakan perbaiki dokumen pembayaran.';
            $this->dispatcher->kirimKePeran('ppbj', $judul, $pesan, 'pembayaran', $pembayaran?->nomor_paket);

            $idPengaju = $pembayaran?->id_user_pengaju ?? $pembayaran?->paket?->permohonan?->id_user;
            if ($idPengaju) {
                $this->dispatcher->kirimKeUser($idPengaju, $judul, $pesan, 'pembayaran', $pembayaran?->nomor_paket);
            }

            return;
        }

        // mewajibkan minimal 2 memo dan nol memo non-disetujui sebelum menyatakan berkas siap diterbitkan SPP oleh PPBJ.
        $allApproved = $pembayaran && $pembayaran->memoBayar()->count() >= 2
            && $pembayaran->memoBayar()->where('status_memo', '!=', 'disetujui')->count() === 0;

        if ($allApproved) {
            $judulPpbj = "Memo Pembayaran Disetujui Lengkap: {$pembayaran->nomor_pembayaran}";
            $pesanPpbj = "Seluruh memo persetujuan (Wadir II dan PPK) telah disetujui untuk paket '{$namaPaket}'. Silakan periksa legalitas penyedia dan terbitkan Perintah Bayar ke Bagian Keuangan.";
            $this->dispatcher->kirimKePeran('ppbj', $judulPpbj, $pesanPpbj, 'pembayaran', $pembayaran->nomor_paket);
        } else {
            $approverLabel = $memo->role_approver === 'wadir_2' ? 'Wakil Direktur II' : 'PPK';
            $judulPpbj = "Memo {$approverLabel} Disetujui: {$pembayaran?->nomor_pembayaran}";
            $pesanPpbj = "{$approverLabel} telah menyetujui memo pembayaran untuk paket '{$namaPaket}' (No Memo: {$memo->nomor_memo}). Menunggu persetujuan pihak lainnya.";
            $this->dispatcher->kirimKePeran('ppbj', $judulPpbj, $pesanPpbj, 'pembayaran', $pembayaran?->nomor_paket);
        }
    }

    /**
     * memberi tahu Bagian Keuangan bahwa Perintah Bayar / SPP telah diterbitkan oleh PPBJ dan siap dicairkan.
     *
     * @param  Pembayaran  $pembayaran  perintah bayar yang terbit.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyTerbitkanSpp($pembayaran);`
     */
    public function notifyTerbitkanSpp(Pembayaran $pembayaran): void
    {
        $namaPaket = $pembayaran->paket?->nama_paket ?? 'Pengadaan';
        $nominal = number_format($pembayaran->nominal_pengajuan ?? 0, 0, ',', '.');

        $judul = "Perintah Bayar Terbit: {$pembayaran->nomor_pembayaran}";
        $pesan = "Unit Pengadaan menerbitkan Perintah Bayar nomor {$pembayaran->nomor_pembayaran} untuk paket '{$namaPaket}' senilai Rp {$nominal}. Siap pencairan dana.";

        $this->dispatcher->kirimKePeran('keuangan', $judul, $pesan, 'pembayaran', $pembayaran->nomor_paket);
    }

    /**
     * menutup siklus notifikasi dengan mengabarkan pencairan SP2D ke seluruh aktor yang terlibat pada paket pengadaan terkait.
     *
     * @param  TransaksiPencairan  $transaksi  catatan transaksi SP2D lunas.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$notifier->notifyPencairanSp2d($transaksi);`
     */
    public function notifyPencairanSp2d(TransaksiPencairan $transaksi): void
    {
        $nomorTransaksi = $transaksi->nomor_transaksi_bank;
        $nominal = number_format($transaksi->nominal_transfer ?? 0, 0, ',', '.');
        $namaPaket = $transaksi->pembayaran?->paket?->nama_paket ?? 'Pengadaan Barang/Jasa';
        $paket = $transaksi->pembayaran?->paket;
        $permohonan = $paket?->permohonan;

        $targetUserIds = collect();

        if ($permohonan?->id_user) {
            $targetUserIds->push($permohonan->id_user);
        }

        if ($paket?->id_user_ppbj) {
            $targetUserIds->push($paket->id_user_ppbj);
        } else {
            $targetUserIds = $targetUserIds->merge(ResolveNotificationRecipientsService::byLogicalRoles('ppbj')->pluck('id_user'));
        }

        if ($paket?->id_user_ppk) {
            $targetUserIds->push($paket->id_user_ppk);
        } elseif ($permohonan?->id_user_ppk_awal) {
            $targetUserIds->push($permohonan->id_user_ppk_awal);
        }

        if ($paket?->id_user_pp) {
            $targetUserIds->push($paket->id_user_pp);
        }

        $bastUser = $paket?->penerimaanBarang?->first()?->id_user;
        if ($bastUser) {
            $targetUserIds->push($bastUser);
        } else {
            $targetUserIds = $targetUserIds->merge(ResolveNotificationRecipientsService::byLogicalRoles('perlengkapan')->pluck('id_user'));
        }

        $otherRolesUsers = ResolveNotificationRecipientsService::byLogicalRoles(['wadir_2', 'perencanaan', 'keuangan'])->pluck('id_user');

        // melakukan unique()->filter() agar pengguna yang merangkap beberapa peran (role gabungan) hanya menerima satu notifikasi penutupan.
        $targetUserIds = $targetUserIds->merge($otherRolesUsers)->unique()->filter();

        $judul = "Pencairan Dana Selesai: {$nomorTransaksi}";
        $pesan = "Pembayaran untuk paket '{$namaPaket}' telah dicairkan oleh Bagian Keuangan sebesar Rp {$nominal} (Nomor Transaksi: {$nomorTransaksi}). Seluruh proses pengadaan selesai.";

        foreach ($targetUserIds as $uId) {
            $this->dispatcher->kirimKeUser($uId, $judul, $pesan, 'pembayaran', $paket?->nomor_paket);
        }
    }
}
