/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengendalikan antarmuka verifikasi awal Perencanaan (pilihan MAK dan sisa saldo), PPK awal, Wadir II, dan persetujuan dokumen PPK.
 */

/**
 * Mengelola formulir alokasi pos anggaran MAK dan penahanan anggaran pada halaman Perencanaan.
 *
 * Tujuan: membaca nilai awal dari atribut data HTML agar status pilihan MAK, nominal usulan,
 * dan keputusan tetap sinkron pasca error validasi maupun ketika pengguna mengganti opsi rekening.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state dan handler perubahan rekening MAK untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="verifikasiMakForm()" data-selected-mak="...">`
 */
export function verifikasiMakForm() {
    return {
        selectedMak: '',
        paguSisa: 0,
        nominal: 0,
        existingMak: '',
        existingAlokasi: 0,
        keputusan: 'setuju',

        /**
         * Menginisialisasi kode MAK terpilih, sisa saldo rekening awal, alokasi lama, nominal usulan, dan mode keputusan awal.
         *
         * Tujuan: membaca atribut `data-sisa` dari opsi MAK yang sudah terpilih sejak awal render agar peringatan
         * kecukupan saldo bekerja segera tanpa menunggu pengguna mengubah dropdown.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis saat komponen form verifikasi MAK dirender.
         */
        init() {
            this.selectedMak = this.$el.dataset.selectedMak || '';
            this.nominal = parseFloat(this.$el.dataset.nominal || '0') || 0;
            this.existingMak = this.$el.dataset.existingMak || '';
            this.existingAlokasi = parseFloat(this.$el.dataset.existingAlokasi || '0') || 0;
            this.keputusan = this.$el.dataset.keputusan || 'setuju';

            const selectEl = this.$el.querySelector('select[name="kode_mak"]');
            if (selectEl) {
                const selectedOpt = Array.from(selectEl.options).find((opt) => opt.value === this.selectedMak)
                    || selectEl.selectedOptions[0];
                this.paguSisa = selectedOpt && selectedOpt.value ? parseFloat(selectedOpt.dataset.sisa || '0') || 0 : 0;
            }
        },

        /**
         * Menghitung total saldo tersedia efektif untuk rekening terpilih (memasukkan kembali alokasi lama jika rekeningnya sama).
         *
         * Tujuan: menyamakan pemeriksaan kecukupan pagu di antarmuka dengan rumus net deduction backend saat revisi/alokasi ulang.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{number}` Saldo pagu tersedia dalam rupiah.
         * Contoh pemanggilan: `x-if="selectedMak && Number(nominal) > saldoTersedia"`
         */
        get saldoTersedia() {
            const kreditLama = (this.selectedMak && this.selectedMak === this.existingMak) ? this.existingAlokasi : 0;
            return Math.round((this.paguSisa + kreditLama) * 100) / 100;
        },

        /**
         * Memperbarui informasi sisa saldo pagu MAK berdasarkan atribut `data-sisa` opsi terpilih.
         *
         * Tujuan: menampilkan sisa saldo rekening secara instan saat staf Perencanaan memilih
         * kode MAK dari dropdown tanpa perlu query tambahan ke server.
         * Parameter: `{Event} event` - Event `change` dari elemen `<select>` kode MAK.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="updateMakInfo($event)"`
         */
        updateMakInfo(event) {
            const opt = event.target.selectedOptions[0];
            this.paguSisa = opt && opt.value ? parseFloat(opt.dataset.sisa || '0') || 0 : 0;
        },
    };
}

/**
 * Mengelola state keputusan persetujuan awal usulan oleh akun PPK terpilih.
 *
 * Tujuan: menandai kolom catatan alasan sebagai wajib (`isMandatory`) hanya ketika PPK
 * memilih keputusan `ditolak` selaras dengan aturan validasi backend.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `keputusan` dan getter `isMandatory` untuk Alpine.js.
 * Contoh pemanggilan: `<form x-data="verifikasiKeputusanPpk()">`
 */
export function verifikasiKeputusanPpk() {
    return {
        keputusan: 'disetujui',

        /**
         * Memulihkan opsi radio keputusan PPK dari atribut `data-initial-keputusan` pasca gagal validasi.
         *
         * Tujuan: menjaga pilihan `ditolak` tetap terpilih saat halaman dimuat ulang akibat alasan kosong.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat form keputusan PPK diinisialisasi.
         */
        init() {
            if (this.$el?.dataset?.initialKeputusan) {
                this.keputusan = this.$el.dataset.initialKeputusan;
            }
        },

        /**
         * Menentukan apakah kolom catatan penolakan wajib diisi untuk keputusan PPK saat ini.
         *
         * Tujuan: mencegah submit tanpa alasan saat opsi `ditolak` aktif agar pengguna langsung
         * mendapat umpan balik sebelum halaman di-reload error validasi server.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{boolean}` Bernilai true jika `keputusan === 'ditolak'`.
         * Contoh pemanggilan: `:required="isMandatory"`
         */
        get isMandatory() {
            return this.keputusan === 'ditolak';
        },
    };
}

/**
 * Mengelola state keputusan kegiatan Wakil Direktur II (Setujui, Revisi, atau Tolak).
 *
 * Tujuan: menegakkan kewajiban pengisian catatan alasan saat Wadir II memilih penolakan atau
 * permintaan revisi guna memberi umpan balik jelas bagi unit pengusul.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `keputusan` dan getter `isMandatory` untuk Alpine.js.
 * Contoh pemanggilan: `<form x-data="verifikasiKeputusanWadir2()">`
 */
export function verifikasiKeputusanWadir2() {
    return {
        keputusan: 'disetujui',

        /**
         * Memulihkan opsi radio keputusan Wadir II dari atribut `data-initial-keputusan` pasca gagal validasi.
         *
         * Tujuan: menjaga pilihan `ditolak` atau `revisi` tetap terpilih saat pengembalian pesan error validasi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat form keputusan Wadir II diinisialisasi.
         */
        init() {
            if (this.$el?.dataset?.initialKeputusan) {
                this.keputusan = this.$el.dataset.initialKeputusan;
            }
        },

        /**
         * Menentukan kewajiban pengisian alasan berdasarkan keputusan Wadir II.
         *
         * Tujuan: mewajibkan alasan apabila usulan ditolak ataupun dikembalikan untuk revisi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{boolean}` Bernilai true bila keputusan bernilai `'ditolak'` atau `'revisi'`.
         * Contoh pemanggilan: `:required="isMandatory"`
         */
        get isMandatory() {
            return this.keputusan === 'ditolak' || this.keputusan === 'revisi';
        },
    };
}

/**
 * Mengelola state keputusan persetujuan dokumen pengadaan pada halaman PPK.
 *
 * Tujuan: menyediakan pengikatan state radio/select `disetujui` atau `perlu_perbaikan`
 * secara terpusat pada halaman tinjauan dokumen paket PPK.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state Alpine.js berisi `keputusan`.
 * Contoh pemanggilan: `<div x-data="ppkPersetujuanDokumen()">`
 */
export function ppkPersetujuanDokumen() {
    return {
        keputusan: 'disetujui',
    };
}
