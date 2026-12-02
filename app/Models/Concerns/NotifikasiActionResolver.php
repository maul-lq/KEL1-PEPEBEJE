<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait ini menyelesaikan target tombol deep-link RBAC dan serialisasi payload API JSON untuk model NotifikasiUser.
 */

namespace App\Models\Concerns;

use App\Models\Reminder;

/**
 * Trait Resolusi Aksi & Payload API Notifikasi (NotifikasiActionResolver)
 *
 * memisahkan resolusi rute tujuan aman RBAC dan konversi JSON `toApiPayload()` dari
 * definisi skema Eloquent serta relasi dasar model `NotifikasiUser`.
 *
 * Parameter: Menggunakan properti dan relasi model `NotifikasiUser` (`$this->user`, `$this->reminder`).
 * Nilai kembali: Method helper `resolveActionTarget`, accessor label/link, dan `toApiPayload`.
 *
 * Contoh pemanggilan:
 * `use NotifikasiActionResolver;`
 */
trait NotifikasiActionResolver
{
    /**
     * menentukan label tombol dan URL tujuan deep-link notifikasi sesuai izin RBAC aktif penerima agar pengguna tidak diarahkan ke halaman 403.
     *
     * @return array{label: string, url: string} mengembalikan pasangan label tombol dan rute URL yang aman diakses oleh penerima.
     *
     * Contoh pemanggilan:
     * `$target = $notifikasi->resolveActionTarget();`
     */
    public function resolveActionTarget(): array
    {
        $user = $this->user ?? auth()->user();
        $tipe = $this->reminder?->tipe_reminder ?? '';
        $badge = $this->jenis_badge;
        $judul = strtolower($this->judul);
        $pesan = strtolower($this->pesan);

        if ($tipe === Reminder::TIPE_AKUN) {
            return ['label' => 'Lihat Notifikasi ↗', 'url' => route('notifikasi.index')];
        }

        if (str_contains($judul, 'pendaftar') || str_contains($judul, 'registrasi')) {
            if ($user?->hasPermission('admin.approval_registrasi')) {
                return ['label' => 'Persetujuan Registrasi ↗', 'url' => route('admin.persetujuan-registrasi.index')];
            }
        }

        if (str_contains($judul, 'revisi') && $user?->hasAnyPermission(['permohonan.revisi', 'permohonan.create', 'permohonan.view_own'])) {
            return ['label' => 'Buka revisi ↗', 'url' => route('permohonan.index')];
        }

        if (
            in_array($tipe, [Reminder::TIPE_PEMBAYARAN, Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2, Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN], true)
            || $badge === 'Pembayaran'
            || str_contains($judul, 'bayar')
            || str_contains($judul, 'memo')
            || str_contains($judul, 'jatuh tempo')
            || str_contains($judul, 'cair')
        ) {
            if ($user?->hasPermission('pembayaran.pencairan_sp2d')) {
                return ['label' => 'Pencairan Dana ↗', 'url' => route('pembayaran.index')];
            }
            if ($user?->hasPermission('pembayaran.memo_wadir2') && (str_contains($judul, 'memo') || str_contains($judul, 'pengajuan'))) {
                return ['label' => 'Setujui Memo Bayar ↗', 'url' => route('pembayaran.index')];
            }
            if ($user?->hasPermission('pembayaran.memo_ppk') && (str_contains($judul, 'memo') || str_contains($judul, 'pengajuan'))) {
                return ['label' => 'Tinjau Memo Bayar ↗', 'url' => route('pembayaran.index')];
            }
            if ($user?->hasAnyPermission(['pembayaran.pengajuan', 'pembayaran.spp_terbitkan', 'pembayaran.memo_ppk', 'pembayaran.memo_wadir2'])) {
                return ['label' => 'Kelola Pembayaran ↗', 'url' => route('pembayaran.index')];
            }
            if ($user?->hasPermission('monitoring.view')) {
                return ['label' => 'Lihat Progres Paket ↗', 'url' => route('monitoring.index')];
            }
        }

        if (str_contains($judul, 'klaim garansi') || str_contains($judul, 'tidak sesuai')) {
            if ($user?->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.view_assigned'])) {
                $nomorPaketTarget = $this->reminder?->nomor_paket;

                return [
                    'label' => 'Tindak Lanjuti Paket ↗',
                    'url' => $nomorPaketTarget ? route('paket.show', $nomorPaketTarget) : route('paket.index'),
                ];
            }
            if ($user?->hasAnyPermission(['penerimaan.bast_create', 'penerimaan.view'])) {
                return ['label' => 'Periksa Serah Terima ↗', 'url' => route('penerimaan.index')];
            }
            if ($user?->hasPermission('monitoring.view')) {
                return ['label' => 'Pantau Pengadaan ↗', 'url' => route('monitoring.index')];
            }
        }

        if (
            in_array($tipe, [Reminder::TIPE_PENGIRIMAN, Reminder::TIPE_H_MINUS_2_TERMIN], true)
            || str_contains($judul, 'pengiriman')
            || str_contains($judul, 'serah terima')
        ) {
            if ($user?->hasAnyPermission(['penerimaan.bast_create', 'penerimaan.bast_sign', 'penerimaan.view'])) {
                return ['label' => 'Periksa Serah Terima ↗', 'url' => route('penerimaan.index')];
            }
            if ($user?->hasAnyPermission(['spk.create', 'reviu.pp', 'reviu.ppk'])) {
                return ['label' => 'Pantau Jadwal Kontrak ↗', 'url' => route('kontrak.index')];
            }
            if ($user?->hasPermission('monitoring.view')) {
                return ['label' => 'Pantau Pengadaan ↗', 'url' => route('monitoring.index')];
            }
        }

        if (in_array($tipe, ['spk', 'tembusan_spk', 'belanja_langsung_kwitansi'], true) || $badge === 'Dokumen Kontrak') {
            // membedakan pemegang izin Perlengkapan/Keuangan murni dari pemegang izin SPK agar tembusan SPK langsung mengarah ke antrean modul masing-masing.
            if ($user?->hasAnyPermission(['penerimaan.bast_create', 'penerimaan.view']) && ! $user?->hasAnyPermission(['spk.create', 'reviu.pp', 'reviu.ppk'])) {
                return ['label' => 'Persiapkan Pemeriksaan ↗', 'url' => route('penerimaan.index')];
            }
            if ($user?->hasPermission('pembayaran.pencairan_sp2d') && ! $user?->hasAnyPermission(['spk.create', 'reviu.pp', 'reviu.ppk'])) {
                return ['label' => 'Pantau Tagihan ↗', 'url' => route('pembayaran.index')];
            }
            if ($user?->hasAnyPermission(['spk.create', 'reviu.pp', 'reviu.ppk'])) {
                return ['label' => 'Tinjau Kontrak ↗', 'url' => route('kontrak.index')];
            }
            if ($user?->hasPermission('permohonan.view_own')) {
                return ['label' => 'Pantau Permohonan ↗', 'url' => route('monitoring.index')];
            }
        }

        if ($tipe === Reminder::TIPE_VERIFIKASI || $badge === 'Verifikasi') {
            if ($user?->hasPermission('verifikasi.ppk_approve') && str_contains($judul, 'ppk')) {
                return ['label' => 'Persetujuan Awal PPK ↗', 'url' => route('verifikasi.ppk')];
            }
            if ($user?->hasAnyPermission(['verifikasi.wadir_2_decide', 'verifikasi.wadir_2_view']) && (str_contains($judul, 'wadir') || str_contains($pesan, 'wadir') || ! $user->hasPermission('verifikasi.bidang_2_view'))) {
                return ['label' => 'Persetujuan Wadir 2 ↗', 'url' => route('verifikasi.wadir-2')];
            }
            if ($user?->hasPermission('verifikasi.ppk_approve')) {
                return ['label' => 'Persetujuan Awal PPK ↗', 'url' => route('verifikasi.ppk')];
            }
            if ($user?->hasAnyPermission(['anggaran.mak_alokasi', 'anggaran.mak_view'])) {
                return ['label' => 'Cek Pos Anggaran ↗', 'url' => route('verifikasi.perencanaan')];
            }
            if ($user?->hasPermission('verifikasi.bidang_2_view')) {
                return ['label' => 'Lihat Usulan Masuk ↗', 'url' => route('verifikasi.bidang-2')];
            }
            if ($user?->hasPermission('reviu.ppk')) {
                return ['label' => 'Persetujuan Dokumen PPK ↗', 'url' => route('ppk.persetujuan-dokumen.index')];
            }
            if ($user?->hasPermission('reviu.pp') && (str_contains($judul, 'reviu') || str_contains($judul, 'negosiasi') || str_contains($judul, 'kontrak'))) {
                return ['label' => 'Tinjau Berkas Pengadaan ↗', 'url' => route('kontrak.index')];
            }
            if ($user?->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.view_assigned'])) {
                return ['label' => 'Lihat Paket ↗', 'url' => route('paket.index')];
            }
            if ($user?->hasPermission('permohonan.view_own')) {
                return ['label' => 'Buka Permohonan ↗', 'url' => route('permohonan.index')];
            }
        }

        if ($user?->hasAnyPermission(['permohonan.view_own', 'permohonan.create'])) {
            return ['label' => 'Buka Permohonan ↗', 'url' => route('permohonan.index')];
        }
        if ($user?->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.view_assigned'])) {
            return ['label' => 'Lihat Paket ↗', 'url' => route('paket.index')];
        }
        if ($user?->hasPermission('monitoring.view')) {
            return ['label' => 'Lihat Progres ↗', 'url' => route('monitoring.index')];
        }

        return ['label' => 'Lihat Rincian ↗', 'url' => route('notifikasi.index')];
    }

    /**
     * menyingkat pengambilan label tombol aksi notifikasi melalui properti dinamis `action_label`.
     */
    public function getActionLabelAttribute(): string
    {
        return $this->resolveActionTarget()['label'];
    }

    /**
     * menyingkat pengambilan URL tujuan notifikasi melalui properti dinamis `action_url`.
     */
    public function getActionUrlAttribute(): string
    {
        return $this->resolveActionTarget()['url'];
    }

    /**
     * mempertahankan accessor `link` sebagai alias kompatibilitas dari `action_url` bagi pemanggil lama.
     */
    public function getLinkAttribute(): string
    {
        return $this->action_url;
    }

    /**
     * memformat data notifikasi beserta target aksinya ke bentuk array JSON yang dikonsumsi endpoint polling dan toast desktop.
     *
     * @return array<string, mixed> mengembalikan struktur payload JSON standar untuk frontend Alpine.js dan Web Notification.
     *
     * Contoh pemanggilan:
     * `$items = $notifs->map(fn (NotifikasiUser $n) => $n->toApiPayload());`
     */
    public function toApiPayload(): array
    {
        $target = $this->resolveActionTarget();

        return [
            'id' => $this->id,
            'judul' => $this->judul,
            'pesan' => $this->pesan,
            'badge' => $this->jenis_badge,
            'referensi' => $this->referensi_teks,
            'action_label' => $target['label'],
            'action_url' => $target['url'],
            'link' => $target['url'],
            'is_read' => (bool) $this->is_read,
            'is_revisi' => str_contains(strtolower($this->judul), 'revisi'),
            'is_selesai' => str_contains(strtolower($this->judul), 'disetujui') || str_contains(strtolower($this->judul), 'selesai') || str_contains(strtolower($this->judul), 'cair'),
            'is_recurring' => (bool) ($this->reminder?->is_recurring || $this->reminder?->parent_reminder_id),
            'created_at' => $this->created_at?->diffForHumans() ?? 'Baru saja',
            'created_at_formatted' => $this->created_at?->format('d M Y, H:i') ?? '-',
        ];
    }
}
