/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola form pemecahan (Split) berkas permohonan multi-baris berdasarkan jenis pengadaan oleh PPBJ beserta kalkulasi sisa pagu induk.
 */

import { formatRupiahId, parseJsonDataset } from '../shared/app.js';

/**
 * Mengelola daftar sub-berkas pemecahan jenis pengadaan beserta kalkulasi pagu induk secara real-time.
 *
 * Tujuan: menyediakan minimal 2 baris sub-berkas (Barang, Jasa Lainnya, Pekerjaan Konstruksi, atau Jasa Konsultansi),
 * mengisi saran nomor surat otomatis `.PBJ.1`, `.PBJ.2`, dan menghitung selisih terhadap pagu permohonan induk.
 * Parameter: Tidak menerima argumen (konfigurasi awal dibaca dari atribut `data-config`).
 * Nilai kembali: Objek state, properti terkomputasi, dan metode manipulasi baris untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="paketSplitJenis" data-config="...">`
 */
export function paketSplitJenis() {
    return {
        permohonanList: [],
        selectedIndukNomor: '',
        parentTotalPagu: 0,
        alasanPemecahan: '',
        subBerkas: [
            {
                nomor_surat_pecahan: '',
                judul_pengadaan: '',
                jenis_pengadaan_split: 'barang',
                estimasi_pagu_pecahan: '',
            },
            {
                nomor_surat_pecahan: '',
                judul_pengadaan: '',
                jenis_pengadaan_split: 'jasa_lainnya',
                estimasi_pagu_pecahan: '',
            },
        ],

        /**
         * Memuat daftar permohonan induk dan memulihkan input lama (`old()`) apabila terjadi kegagalan validasi.
         *
         * Tujuan: menjaga isian sub-berkas pengguna tidak hilang ketika server menolak pemecahan (misal melebihi pagu induk).
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat elemen `paketSplitJenis` diinisialisasi.
         */
        init() {
            const cfg = parseJsonDataset(this.$el, 'config', {});
            this.permohonanList = Array.isArray(cfg.permohonanList) ? cfg.permohonanList : [];
            this.selectedIndukNomor = cfg.selectedIndukNomor || '';
            this.alasanPemecahan = cfg.alasanPemecahan || '';

            if (Array.isArray(cfg.oldItems) && cfg.oldItems.length >= 1) {
                const mapped = cfg.oldItems.map((item, idx) => ({
                    nomor_surat_pecahan: item.nomor_surat_pecahan ?? '',
                    judul_pengadaan: item.judul_pengadaan ?? '',
                    jenis_pengadaan_split: item.jenis_pengadaan_split || (idx === 0 ? 'barang' : 'jasa_lainnya'),
                    estimasi_pagu_pecahan: item.estimasi_pagu_pecahan ?? '',
                }));
                while (mapped.length < 2) {
                    mapped.push({
                        nomor_surat_pecahan: this.selectedIndukNomor ? `${this.selectedIndukNomor}.PBJ.${mapped.length + 1}` : '',
                        judul_pengadaan: '',
                        jenis_pengadaan_split: 'jasa_lainnya',
                        estimasi_pagu_pecahan: '',
                    });
                }
                this.subBerkas = mapped;
                this.syncParentPaguOnly();
            } else if (this.selectedIndukNomor) {
                this.onSelectInduk();
            }
        },

        /**
         * Menyinkronkan nilai pagu permohonan induk tanpa menimpa isian baris `old()` hasil validasi ulang.
         *
         * Tujuan: mempertahankan ketikan nomor surat dan judul yang baru saja dikirim pengguna saat form gagal validasi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.syncParentPaguOnly();`
         */
        syncParentPaguOnly() {
            const induk = this.permohonanList.find((p) => p.nomor_surat === this.selectedIndukNomor);
            this.parentTotalPagu = induk ? (parseFloat(induk.pagu) || 0) : 0;
        },

        /**
         * Memperbarui pagu induk dan menyarankan nomor surat `.PBJ.n` serta judul awal saat surat induk dipilih.
         *
         * Tujuan: mempercepat pengisian sub-berkas tanpa menghapus judul kustom yang sudah diketik manual.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onSelectInduk()"`
         */
        onSelectInduk() {
            const induk = this.permohonanList.find((p) => p.nomor_surat === this.selectedIndukNomor);
            if (!induk) {
                this.parentTotalPagu = 0;
                return;
            }

            this.parentTotalPagu = parseFloat(induk.pagu) || 0;
            this.subBerkas.forEach((row, idx) => {
                if (!row.nomor_surat_pecahan || row.nomor_surat_pecahan.includes('.PBJ.')) {
                    row.nomor_surat_pecahan = `${this.selectedIndukNomor}.PBJ.${idx + 1}`;
                }
                if (!row.judul_pengadaan || row.judul_pengadaan.includes('(Sub-')) {
                    row.judul_pengadaan = `${induk.judul} (Sub-${idx + 1})`;
                }
            });
        },

        /**
         * Menambahkan baris sub-berkas pecahan baru ke daftar `subBerkas`.
         *
         * Tujuan: memungkinkan pemecahan menjadi 3 atau lebih sub-berkas sesuai variasi kategori pengadaan.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@click="addRow()"`
         */
        addRow() {
            const nextIdx = this.subBerkas.length + 1;
            this.subBerkas.push({
                nomor_surat_pecahan: this.selectedIndukNomor ? `${this.selectedIndukNomor}.PBJ.${nextIdx}` : '',
                judul_pengadaan: '',
                jenis_pengadaan_split: 'barang',
                estimasi_pagu_pecahan: '',
            });
        },

        /**
         * Menghapus satu baris pecahan selama jumlah baris yang tersisa minimal 2 sub-berkas.
         *
         * Tujuan: menjaga aturan pemecahan berkas selalu memiliki paling sedikit dua pecahan.
         * Parameter: `{number} index` - Indeks baris yang akan dihapus.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@click="removeRow(idx)"`
         */
        removeRow(index) {
            if (this.subBerkas.length > 2) {
                this.subBerkas.splice(index, 1);
            }
        },

        /**
         * Menjumlahkan seluruh nominal pagu pada daftar sub-berkas saat ini.
         *
         * Tujuan: membandingkan total alokasi pecahan secara langsung terhadap pagu permohonan induk.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{number}` Total nominal alokasi seluruh baris.
         * Contoh pemanggilan: `x-text="formatRupiah(totalAllocated)"`
         */
        get totalAllocated() {
            return this.subBerkas.reduce((acc, row) => acc + (parseFloat(row.estimasi_pagu_pecahan) || 0), 0);
        },

        /**
         * Menghitung sisa pagu induk setelah dikurangi akumulasi alokasi sub-berkas.
         *
         * Tujuan: membantu PPBJ memantau sisa pagu yang belum dialokasikan atau kelebihan alokasi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{number}` Selisih `parentTotalPagu - totalAllocated`.
         * Contoh pemanggilan: `x-text="formatRupiah(Math.abs(remainingPagu))"`
         */
        get remainingPagu() {
            return this.parentTotalPagu - this.totalAllocated;
        },

        /**
         * Menentukan apakah akumulasi alokasi sub-berkas melebihi estimasi pagu permohonan induk.
         *
         * Tujuan: menampilkan peringatan merah secara instan sebelum maupun sesudah validasi server dijalankan.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{boolean}` Bernilai true bila `totalAllocated > parentTotalPagu`.
         * Contoh pemanggilan: `x-show="isExceeding"`
         */
        get isExceeding() {
            return this.selectedIndukNomor !== '' && this.totalAllocated > this.parentTotalPagu;
        },

        /**
         * Menentukan apakah alokasi pecahan masih menyisakan sebagian pagu pada berkas induk.
         *
         * Tujuan: memberi tahu operator bahwa seluruh pagu berkas induk wajib dibagi habis ke sub-berkas.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{boolean}` Bernilai true bila masih ada sisa pagu > 0.
         * Contoh pemanggilan: `x-show="hasRemainingPagu"`
         */
        get hasRemainingPagu() {
            return this.selectedIndukNomor !== '' && !this.isExceeding && this.remainingPagu > 0.009;
        },

        /**
         * Mengevaluasi kelayakan form pemecahan jenis sebelum dikirim ke server.
         *
         * Tujuan: memastikan minimal 2 baris terisi lengkap dan sisa pagu induk tepat Rp 0.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{boolean}` True bila form siap diproses.
         * Contoh pemanggilan: `:disabled="!isValid"`
         */
        get isValid() {
            return this.selectedIndukNomor !== '' &&
                this.subBerkas.length >= 2 &&
                this.totalAllocated > 0 &&
                Math.abs(this.remainingPagu) < 0.01 &&
                this.alasanPemecahan.trim() !== '' &&
                this.subBerkas.every(row => row.nomor_surat_pecahan && row.judul_pengadaan && row.jenis_pengadaan_split && parseFloat(row.estimasi_pagu_pecahan) > 0);
        },

        /**
         * Memformat angka ke representasi mata uang Rupiah Indonesia.
         *
         * Tujuan: menyeragamkan tampilan nominal pagu pada kartu ringkasan form split jenis.
         * Parameter: `{number|string} val` - Angka nominal yang hendak diformat.
         * Nilai kembali: `{string}` String berformat Rupiah.
         * Contoh pemanggilan: `x-text="formatRupiah(parentTotalPagu)"`
         */
        formatRupiah(val) {
            return formatRupiahId(val);
        },
    };
}
