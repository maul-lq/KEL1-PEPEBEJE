/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyediakan komponen Alpine `bastSignaturePopover` untuk menampilkan rincian tanda tangan
 *             digital BAST secara mengambang saat kursor diarahkan maupun menetap saat diklik.
 */

/**
 * Mengelola popover mengambang untuk memeriksa rincian tanda tangan digital BAST pada tabel serah terima.
 *
 * Tujuan: memastikan penguji dan petugas dapat melihat serta menyalin hash HMAC-SHA256 lengkap beserta
 * nomor BAST, nama pemeriksa, dan waktu pemeriksaan tanpa terpotong oleh kontainer tabel `overflow-x-auto`.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state dan handler Alpine.js (`active`, `pinned`, `posStyle`, `onHover()`, `onPin()`, `dismiss()`, dll.).
 * Contoh pemanggilan: `<div x-data="bastSignaturePopover">`
 */
export function bastSignaturePopover() {
    return {
        active: null,
        pinned: false,
        posTop: 0,
        posLeft: 0,
        closeTimer: null,

        /**
         * Menghitung posisi popover di viewport agar tidak keluar dari batas kanan maupun bawah layar.
         *
         * @param {HTMLElement} triggerEl Elemen pemicu di kolom Kode Verifikasi.
         */
        updatePosition(triggerEl) {
            if (!triggerEl) {
                return;
            }
            const rect = triggerEl.getBoundingClientRect();
            const cardWidth = Math.min(340, window.innerWidth - 32);
            const cardEstimatedHeight = 235;

            // menjaga posisi horizontal tetap berada di dalam viewport saat berada di sisi kanan tabel.
            const left = Math.max(
                16,
                Math.min(rect.right - cardWidth, window.innerWidth - cardWidth - 16),
            );

            // membuka ke atas apabila ruang di bagian bawah viewport tidak mencukupi.
            const spaceBelow = window.innerHeight - rect.bottom;
            const top =
                spaceBelow < cardEstimatedHeight && rect.top > cardEstimatedHeight
                    ? Math.max(16, rect.top - cardEstimatedHeight - 8)
                    : Math.min(window.innerHeight - cardEstimatedHeight - 16, rect.bottom + 8);

            this.posLeft = Math.round(left);
            this.posTop = Math.round(top);
        },

        /**
         * Membatalkan jadwal penutupan tertunda saat kursor berpindah dari pemicu ke badan popover.
         */
        cancelClose() {
            if (this.closeTimer) {
                clearTimeout(this.closeTimer);
                this.closeTimer = null;
            }
        },

        /**
         * Menampilkan popover saat kursor diarahkan ke kode verifikasi, kecuali ada popover lain yang sedang dikunci.
         *
         * @param {Object} payload Data nomor BAST, pemeriksa, waktu pemeriksaan, dan hash lengkap.
         * @param {HTMLElement} triggerEl Elemen tombol pemicu.
         */
        onHover(payload, triggerEl) {
            this.cancelClose();
            if (this.pinned && this.active?.id !== payload.id) {
                return;
            }
            this.active = payload;
            this.updatePosition(triggerEl);
        },

        /**
         * Menjadwalkan penutupan popover saat kursor keluar, kecuali popover sedang dikunci lewat klik.
         */
        onLeave() {
            if (this.pinned) {
                return;
            }
            this.cancelClose();
            this.closeTimer = setTimeout(() => {
                if (!this.pinned) {
                    this.active = null;
                }
            }, 140);
        },

        /**
         * Mengunci popover agar tetap menetap saat diklik sehingga pengguna dapat menyalin hash lengkap dengan leluasa.
         *
         * @param {Object} payload Data nomor BAST, pemeriksa, waktu pemeriksaan, dan hash lengkap.
         * @param {HTMLElement} triggerEl Elemen tombol pemicu.
         */
        onPin(payload, triggerEl) {
            this.cancelClose();
            this.active = payload;
            this.pinned = true;
            this.updatePosition(triggerEl);
        },

        /**
         * Menutup dan melepaskan kunci popover tanda tangan digital BAST.
         */
        dismiss() {
            this.cancelClose();
            this.pinned = false;
            this.active = null;
        },
    };
}
