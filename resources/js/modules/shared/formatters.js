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
 * Memformat nilai input pengguna saat mengetik menjadi string Rupiah bertitik lengkap opsional koma desimal.
 *
 * Tujuan: menyaring karakter non-numerik sambil menjaga pemisah koma desimal agar input nominal
 * panjang di form pengajuan mudah dibaca pengusul tanpa memecah proses ketikan.
 * Parameter: `{string|number} val` - Nilai string atau angka dari event input.
 * Nilai kembali: `{string}` String berawalan `Rp ` dengan titik ribuan atau string kosong.
 * Contoh pemanggilan: `raw = formatRupiahInput($event.target.value);`
 */
export function formatRupiahInput(val) {
    if (!val) {
        return '';
    }
    const numberString = val.toString().replace(/[^,\d]/g, '');
    const split = numberString.split(',');
    const sisa = split[0].length % 3;
    let rupiah = split[0].substr(0, sisa);
    const ribuan = split[0].substr(sisa).match(/\d{3}/gi);

    if (ribuan) {
        const separator = sisa ? '.' : '';
        rupiah += separator + ribuan.join('.');
    }

    rupiah = split[1] !== undefined ? `${rupiah},${split[1]}` : rupiah;
    return rupiah ? `Rp ${rupiah}` : '';
}
