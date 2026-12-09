/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul pembantu pemformatan nominal Rupiah dan penguraian dataset JSON yang aman untuk atribut `data-*` Alpine.js.
 */

/**
 * Mengurai string JSON dari atribut `data-*` elemen DOM secara aman dengan nilai cadangan.
 *
 * Tujuan: menghindari kegagalan runtime seluruh halaman jika suatu elemen Blade belum mengisi
 * atribut JSON atau memiliki sintaks JSON tidak valid.
 * Parameter: `{HTMLElement} el`, `{string} key` (nama dataset camelCase), `{*} [fallback={}]`.
 * Nilai kembali: `{*}` Objek/array hasil parsing JSON atau `fallback` jika gagal/kosong.
 * Contoh pemanggilan: `const cfg = parseJsonDataset(this.$el, 'config', {});`
 */
export function parseJsonDataset(el, key, fallback = {}) {
    const raw = el?.dataset?.[key];
    if (!raw) {
        return fallback;
    }
    try {
        return JSON.parse(raw);
    } catch (err) {
        console.warn(`Gagal mengurai data-${key}:`, err);
        return fallback;
    }
}

/**
 * Memformat angka numerik menjadi string mata uang Rupiah Indonesia tanpa angka di belakang koma.
 *
 * Tujuan: memakai standar `Intl.NumberFormat('id-ID')` agar pemisah ribuan bertitik dan
 * simbol `Rp` tampil konsisten di seluruh kartu KPI, tabel, dan formulir paket.
 * Parameter: `{number|string} val` - Angka nominal yang akan diformat.
 * Nilai kembali: `{string}` String mata uang berformat IDR (misalnya `Rp 1.500.000`).
 * Contoh pemanggilan: `formatRupiahId(25000000)`
 */
export function formatRupiahId(val) {
    const n = parseFloat(val) || 0;
    return new Intl.NumberFormat('id-ID', {
        style: 'currency',
        currency: 'IDR',
        maximumFractionDigits: 0,
    }).format(n);
}

/**
 * Memeriksa apakah berkas unggahan di browser murni berformat dokumen PDF dan tidak melampaui batas 10 MB.
 *
 * Tujuan: menyatukan validasi klien untuk seluruh formulir berkas PDF resmi (SPK, BAST) tanpa duplikasi logika.
 * Parameter: `{File|null} file`, `{string} invalidFormatMessage`, `{string} maxSizeMessage`.
 * Nilai kembali: `{string}` Pesan kesalahan validasi, atau string kosong bila berkas valid/kosong.
 * Contoh pemanggilan: `const err = getStrictPdfValidationError(file, 'Harus PDF.', 'Maksimal 10 MB.');`
 */
export function getStrictPdfValidationError(file, invalidFormatMessage, maxSizeMessage) {
    if (!file) {
        return '';
    }

    const parts = String(file.name || '').split('.');
    const ext = parts.length > 1 ? parts.pop().toLowerCase() : '';
    const mime = String(file.type || '').toLowerCase();
    const allowedMimes = ['application/pdf', 'application/x-pdf'];

    if (ext !== 'pdf' || (mime !== '' && !allowedMimes.includes(mime))) {
        return invalidFormatMessage;
    }

    if (file.size > 10 * 1024 * 1024) {
        return maxSizeMessage;
    }

    return '';
}
