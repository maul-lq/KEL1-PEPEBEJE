/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul komponen overlay antarmuka reusable (`dropdownMenu`, `docPreviewModal`, dan `lightboxViewer`) untuk seluruh halaman SIM-PBJ.
 */

/**
 * Menyediakan komponen menu dropdown sederhana yang mendukung toggle dan penutupan eksternal.
 *
 * Tujuan: memakai ulang komponen kecil ini pada filter dropdown dan menu aksi ringkas di UI.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `open`, `toggle()`, dan `close()` untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="dropdownMenu()">`
 */
export function dropdownMenu() {
    return {
        open: false,
        toggle() {
            this.open = !this.open;
        },
        close() {
            this.open = false;
        },
    };
}

/**
 * Menyediakan modal pratinjau dokumen PDF global yang merespons event pratinjau.
 *
 * Tujuan: memusatkan pembukaan dokumen KAK, SPK, atau lampiran dalam iframe modal tunggal
 * supaya setiap tabel daftar cukup mengirim detail dokumen (`title`, `url`, `size`).
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `open`, `doc`, `openPreview()`, dan `close()` untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="docPreviewModal()">`
 */
export function docPreviewModal() {
    return {
        open: false,
        doc: { title: '', url: '', size: '' },

        /**
         * Membuka modal pratinjau dengan mengisi metadata judul, tautan URL, dan ukuran dokumen.
         */
        openPreview(detail) {
            this.doc = detail || { title: '', url: '', size: '' };
            this.open = true;
        },

        /**
         * Menutup modal pratinjau dokumen.
         */
        close() {
            this.open = false;
        },
    };
}

/**
 * Menyediakan komponen lightbox layar penuh untuk memperbesar foto dokumentasi inspeksi barang.
 *
 * Tujuan: membiarkan petugas Perlengkapan & BMN maupun Keuangan memeriksa detail foto barang
 * tanpa harus mengunduh gambar ke penyimpanan lokal.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `lightboxImg` dan `closeLightbox()` untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="lightboxViewer()">`
 */
export function lightboxViewer() {
    return {
        lightboxImg: null,

        /**
         * Menutup lightbox pratinjau foto dengan mengosongkan URL gambar aktif.
         */
        closeLightbox() {
            this.lightboxImg = null;
        },
    };
}
