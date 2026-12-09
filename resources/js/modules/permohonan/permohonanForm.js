/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola interaksi formulir permohonan pengadaan mandiri, termasuk unggah multi-berkas
 *             seret-dan-lepas pada `dokumen_lampiran[]` (maksimal 5 berkas, 15 MB) dan state nominal modal cepat.
 */

import { formatFileSize } from './trackingStepAndTimeline.js';

/**
 * Mengelola state halaman penuh pembuatan surat permohonan pengadaan baru.
 *
 * Tujuan: menyatukan mekanisme unggah multi-berkas pada halaman mandiri dengan modal pengajuan
 * (`dokumen_lampiran[]`, maksimal 5 berkas, maksimal 15 MB per berkas) menggunakan `DataTransfer` API.
 * Parameter: Tidak menerima argumen (nominal awal dibaca dari `data-initial-nominal`).
 * Nilai kembali: Objek state dan method manajemen daftar berkas untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="permohonanCreatePage" data-initial-nominal="{{ old('anggaran_diajukan') }}">`
 */
export function permohonanCreatePage() {
    return {
        nominal: '',
        files: [],
        fileError: '',
        isDragging: false,
        maxFiles: 5,
        maxFileSizeMB: 15,

        /**
         * Menginisialisasi nilai nominal awal apabila formulir dimuat ulang setelah gagal validasi.
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dijalankan otomatis saat komponen halaman buat permohonan diinisialisasi.
         */
        init() {
            this.nominal = this.$el.dataset.initialNominal || '';
        },

        /**
         * Memproses berkas yang dipilih melalui dialog file input `dokumen_lampiran[]`.
         *
         * Parameter: `{Event} event` - Event `change` dari elemen `<input type="file">`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onFilesChange($event)"`
         */
        onFilesChange(event) {
            if (event.target?.files?.length) {
                this.addFiles(event.target.files);
            }
        },

        /**
         * Memproses berkas yang dijatuhkan pada dropzone multi-unggah.
         *
         * Parameter: `{DragEvent} event` - Event `drop` dari pembungkus dropzone.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@drop.prevent="isDragging = false; handleDrop($event)"`
         */
        handleDrop(event) {
            this.isDragging = false;
            if (event.dataTransfer?.files?.length) {
                this.addFiles(event.dataTransfer.files);
            }
        },

        /**
         * Menambahkan berkas baru sambil menjaga batas maksimal 5 file dan ukuran maksimal 15 MB per berkas.
         *
         * Parameter: `{FileList|Array<File>} incomingList` - Daftar berkas baru yang dipilih pengguna.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.addFiles(event.target.files);`
         */
        addFiles(incomingList) {
            this.fileError = '';
            const incomingFiles = Array.from(incomingList);

            if (this.files.length + incomingFiles.length > this.maxFiles) {
                this.fileError = `Maksimal hanya dapat mengunggah ${this.maxFiles} berkas lampiran.`;
                this.syncFileInput();
                return;
            }

            const maxBytes = this.maxFileSizeMB * 1024 * 1024;
            const oversized = incomingFiles.find(file => (file.size || 0) > maxBytes);
            if (oversized) {
                this.fileError = `Berkas "${oversized.name}" melebihi batas maksimal ${this.maxFileSizeMB} MB per file.`;
                this.syncFileInput();
                return;
            }

            incomingFiles.forEach((file, idx) => {
                const ext = (file.name.split('.').pop() || 'FILE').toUpperCase();
                this.files.push({
                    id: Date.now() + '_' + idx + '_' + Math.random().toString(36).substring(2, 7),
                    name: file.name,
                    type: ext,
                    size: file.size,
                    formattedSize: formatFileSize(file.size),
                    file,
                });
            });

            this.syncFileInput();
        },

        /**
         * Menghapus satu berkas dari daftar unggahan sementara berdasarkan indeksnya.
         *
         * Parameter: `{number} index` - Posisi indeks berkas pada array `files`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@click="removeFile(idx)"`
         */
        removeFile(index) {
            this.files.splice(index, 1);
            this.fileError = '';
            this.syncFileInput();
        },

        /**
         * Menyinkronkan daftar `files` di state Alpine ke elemen `<input id="dokumen_lampiran">` melalui `DataTransfer`.
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.syncFileInput();`
         */
        syncFileInput() {
            const input = document.getElementById('dokumen_lampiran');
            if (!input) {
                return;
            }
            // membungkus daftar berkas ke DataTransfer karena FileList DOM bersifat read-only.
            const dt = new DataTransfer();
            this.files.forEach(item => {
                if (item.file) {
                    dt.items.add(item.file);
                }
            });
            input.files = dt.files;
        },
    };
}

/**
 * Mengelola nominal input sementara pada modal pengajuan usulan cepat di halaman daftar.
 *
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state Alpine.js berisi `nominalModal`.
 * Contoh pemanggilan: `<div x-data="permohonanQuickModal()">`
 */
export function permohonanQuickModal() {
    return {
        nominalModal: '',
    };
}
