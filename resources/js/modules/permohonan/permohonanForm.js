/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
 * Ringkasan : Modul ini dirancang untuk mengelola interaksi formulir permohonan pengadaan,
 *             termasuk drag-and-drop berkas tunggal KAK/Surat/Spek serta state nominal pada
 *             modal pengajuan cepat.
 */

/**
 * Mengelola state halaman penuh pembuatan surat permohonan pengadaan baru.
 *
 * Tujuan: menghubungkan aksi drop file dari desktop ke input `<input type="file">` tersembunyi
 * melalui `DataTransfer` API supaya validasi file asli browser dan Laravel tetap bekerja identik.
 * Parameter: Tidak menerima argumen (nominal awal dibaca dari `data-initial-nominal`).
 * Nilai kembali: Objek state dan method drop berkas untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="permohonanCreatePage()" data-initial-nominal="{{ old('anggaran_diajukan') }}">`
 */
export function permohonanCreatePage() {
    return {
        nominal: '',
        fileNameSurat: '',
        fileNameKak: '',
        fileNameSpek: '',
        isDraggingSurat: false,
        isDraggingKak: false,
        isDraggingSpek: false,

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
         * Memindahkan berkas pertama hasil drag-and-drop ke input file DOM target dan memicu event change.
         *
         * Parameter: `{DragEvent} event` - Event drop browser; `{string} field` - ID elemen input file.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@drop.prevent="isDraggingKak = false; handleDrop($event, 'file_kak')"`
         */
        handleDrop(event, field) {
            const file = event.dataTransfer?.files?.[0];
            if (!file) {
                return;
            }
            const input = document.getElementById(field);
            if (input) {
                // bungkus file ke DataTransfer karena FileList input tidak dapat dimutasi secara langsung.
                const dt = new DataTransfer();
                dt.items.add(file);
                input.files = dt.files;
                input.dispatchEvent(new Event('change', { bubbles: true }));
            }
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
