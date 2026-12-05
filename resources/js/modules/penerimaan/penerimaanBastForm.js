/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola tampilan bersyarat kolom unggah PDF BAST berdasarkan kondisi pemeriksaan fisik serta
 *             validasi instan berkas PDF pada formulir penerimaan, pengesahan, dan tindak lanjut barang.
 */

import { getStrictPdfValidationError } from '../shared/app.js';

/**
 * Mengembalikan komponen Alpine untuk form pemeriksaan & pengesahan BAST berformat PDF.
 *
 * Tujuan: menyembunyikan kewajiban unggah bukti BAST ketika kondisi `tidak_sesuai` dipilih serta
 * langsung menolak file non-PDF saat dipilih atau di-drop oleh petugas.
 * Parameter: Tidak menerima argumen (`data-initial-status` dibaca saat `init()`).
 * Nilai kembali: Objek state dan method validasi berkas PDF BAST untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="penerimaanBastForm" data-initial-status="terima">`
 */
export function penerimaanBastForm() {
    return {
        statusFisik: 'terima',
        resolveChoices: {},
        errors: {},
        dragging: {},

        /**
         * Menyelaraskan kondisi pemeriksaan awal dari atribut `data-initial-status` (misalnya hasil `old()`).
         */
        init() {
            const initialStatus = this.$el?.dataset?.initialStatus;
            if (initialStatus) {
                this.statusFisik = initialStatus;
            }
        },

        /**
         * Mengembalikan pilihan hasil tindak lanjut (`terima` atau `tidak_sesuai`) untuk baris antrean tertentu.
         *
         * @param {string} key Kunci unik baris antrean (`resolve-<id>`).
         * @return {string} Nilai hasil tindak lanjut aktif (bawaan `'terima'`).
         */
        getResolveChoice(key) {
            return this.resolveChoices[key] || 'terima';
        },

        /**
         * Memperbarui pilihan hasil tindak lanjut untuk baris pending serta membersihkan galat PDF bila berpindah ke `tidak_sesuai`.
         *
         * @param {string} key Kunci unik baris antrean (`resolve-<id>`).
         * @param {string} value Pilihan baru (`terima` atau `tidak_sesuai`).
         */
        setResolveChoice(key, value) {
            this.resolveChoices[key] = value;
            if (value !== 'terima') {
                this.errors[key] = '';
            }
        },

        /**
         * Menghitung pesan validasi format PDF khusus dokumen bukti serah terima bertanda tangan.
         *
         * @param {File|null} file Berkas unggahan yang dipilih atau di-drop.
         * @return {string} Pesan kesalahan atau string kosong bila berkas valid.
         */
        validateBastPdf(file) {
            return getStrictPdfValidationError(
                file,
                'Bukti serah terima bertanda tangan harus berupa dokumen resmi berformat PDF.',
                'Ukuran bukti serah terima bertanda tangan melebihi batas maksimal 10 MB.',
            );
        },

        /**
         * Memvalidasi berkas PDF ketika pengguna memilih file dari dialog browser.
         *
         * @param {Event} event Event `change` pada input berkas BAST.
         * @param {string} key Kunci unik form (`main`, `sign-<id>`, atau `resolve-<id>`).
         */
        onChangePdf(event, key) {
            const file = event.target?.files?.[0] || null;
            this.errors[key] = this.validateBastPdf(file);
        },

        /**
         * Menangkap berkas hasil drag-and-drop agar file non-PDF langsung memicu pesan error dan masuk ke input bila diizinkan browser.
         *
         * @param {DragEvent} event Event `drop` pada area input berkas BAST.
         * @param {string} key Kunci unik form.
         * @param {HTMLInputElement|null} inputEl Elemen input file target.
         */
        onDropPdf(event, key, inputEl) {
            this.dragging[key] = false;
            const file = event.dataTransfer?.files?.[0] || null;
            if (!file) {
                return;
            }

            this.errors[key] = this.validateBastPdf(file);

            if (inputEl) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    inputEl.files = dt.files;
                } catch {
                    // mempertahankan pesan error saat browser memblokir penetapan file non-PDF ke FileList.
                }
            }
        },

        /**
         * Menahan pengiriman form ketika pesan error format PDF muncul dari aksi drop yang ditolak browser.
         *
         * @param {SubmitEvent} event Event `submit` form.
         * @param {string} key Kunci unik form.
         * @param {HTMLInputElement|null} inputEl Elemen input file target.
         * @param {boolean} isRequiredNow Apakah kolom BAST wajib diisi pada aksi saat ini.
         */
        onSubmitPdfCheck(event, key, inputEl, isRequiredNow = true) {
            if (!isRequiredNow) {
                return;
            }
            if (this.errors[key] && (!inputEl || !inputEl.files || inputEl.files.length === 0)) {
                event.preventDefault();
            }
        },
    };
}
