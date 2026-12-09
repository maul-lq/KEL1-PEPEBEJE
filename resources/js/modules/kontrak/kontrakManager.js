/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola tab dokumen perikatan, pratinjau paket, dan pengisian otomatis batas kontrak definitif pada formulir SPK/Kontrak.
 */

import { formatRupiahId, getStrictPdfValidationError, parseJsonDataset } from '../shared/app.js';

/**
 * Memeriksa apakah berkas kontrak perikatan yang dipilih/di-drop murni berformat dokumen PDF (maksimal 10 MB).
 *
 * Tujuan: memberikan peringatan langsung saat operator memilih atau menjatuhkan berkas Word, gambar,
 * maupun format lain pada kolom `file_spk` sebelum dikirim ke server.
 * Parameter: `{File|null} file` - Objek berkas dari input `file_spk` atau hasil drag-and-drop.
 * Nilai kembali: `{string}` Pesan kesalahan validasi, atau string kosong bila berkas valid/kosong.
 * Contoh pemanggilan: `const galat = getSpkFileValidationError(file);`
 */
function getSpkFileValidationError(file) {
    return getStrictPdfValidationError(
        file,
        'Berkas SPK/Kontrak harus berupa dokumen resmi berformat PDF.',
        'Ukuran berkas SPK/Kontrak melebihi batas maksimal 10 MB.',
    );
}

/**
 * Mengelola state antarmuka Kontrak/SPK dan sinkronisasi nilai default berdasarkan paket terpilih.
 *
 * Tujuan: mengisi otomatis batas maksimum HPS (`spkHpsMax`), nominal default kontrak, nama vendor bawaan,
 * serta validasi langsung format PDF pada unggahan `file_spk`.
 * Parameter: Tidak menerima argumen (konfigurasi awal dibaca dari atribut `data-config`).
 * Nilai kembali: Objek state dan method interaktif Kontrak/SPK untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="kontrakManager()" data-config="...">`
 */
export function kontrakManager() {
    return {
        activeTab: 'daftar',
        selectedStatusReviu: 'terverifikasi_pp',
        selectedPaket: {
            unit: '',
            hps: 0,
            status: '',
            surat: '',
            fileDokumen: '',
            dokumenLampiran: [],
        },
        spkSelectedPaket: '',
        spkPaketMap: {},
        spkHpsMax: 0,
        spkNilaiKontrak: '',
        spkNamaVendor: '',
        spkSifatKontrak: 'lump_sum',
        spkFileError: '',
        spkFileTouched: false,
        isDraggingSpkFile: false,

        /**
         * Memuat konfigurasi awal halaman kontrak dan melakukan prefill bila ada paket terpilih.
         *
         * Tujuan: memanggil `onSelectSpkPaket(false)` saat inisialisasi supaya nilai input lama
         * (misalnya `old('nilai_kontrak')` pasca gagal validasi) tidak tertimpa nilai default.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh siklus hidup Alpine `init()`.
         */
        init() {
            const cfg = parseJsonDataset(this.$el, 'config', {});
            this.activeTab = cfg.activeTab || 'daftar';
            this.selectedStatusReviu = cfg.selectedStatusReviu || 'terverifikasi_pp';
            this.spkSelectedPaket = cfg.spkSelectedPaket || '';
            this.spkPaketMap = cfg.spkPaketMap || {};
            this.spkNilaiKontrak = cfg.spkNilaiKontrak ?? '';
            this.spkNamaVendor = cfg.spkNamaVendor || '';
            this.spkSifatKontrak = cfg.spkSifatKontrak || 'lump_sum';

            if (this.spkSelectedPaket && this.spkPaketMap[this.spkSelectedPaket]) {
                // lewatkan overrideNilai=false pada load awal agar input lama hasil old() tetap dipertahankan.
                this.onSelectSpkPaket(false);
            }
        },

        /**
         * Memperbarui detail paket terpilih pada Tab Reviu Dokumen beserta seluruh lampiran permohonan dari `dokumen_lampiran`.
         *
         * Tujuan: menggantikan pemetaan kolom lawas KAK/Spek agar Pejabat Pengadaan melihat seluruh berkas unggahan
         * nyata dari kolom tunggal `dokumen_lampiran` secara akurat tanpa salah label.
         * Parameter: `{Event} event` - Event `change` dropdown paket; `{boolean} canReviuPp`; `{boolean} canReviuPpk`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onSelectReviuPaket($event, true, false)"`
         */
        onSelectReviuPaket(event, canReviuPp = false, canReviuPpk = false) {
            const sel = event.target?.options?.[event.target.selectedIndex];
            if (!sel || !sel.value) {
                this.selectedPaket = {
                    unit: '',
                    hps: 0,
                    status: '',
                    surat: '',
                    fileDokumen: '',
                    dokumenLampiran: [],
                };
                return;
            }

            let dokumenLampiran = [];
            try {
                const raw = sel.getAttribute('data-dokumen-lampiran');
                if (raw) {
                    const parsed = JSON.parse(raw);
                    dokumenLampiran = Array.isArray(parsed) ? parsed : [];
                }
            } catch {
                dokumenLampiran = [];
            }

            this.selectedPaket = {
                unit: sel.getAttribute('data-unit') || '',
                hps: sel.getAttribute('data-hps') || 0,
                status: sel.getAttribute('data-status') || '',
                surat: sel.getAttribute('data-surat') || '',
                fileDokumen: sel.getAttribute('data-file-dokumen') || '',
                dokumenLampiran,
            };

            if (['terdaftar', 'reviu_dokumen'].includes(this.selectedPaket.status) && canReviuPp) {
                this.selectedStatusReviu = 'terverifikasi_pp';
            } else if (this.selectedPaket.status === 'menunggu_approval_ppk' && canReviuPpk) {
                this.selectedStatusReviu = 'disetujui';
            }
        },

        /**
         * Memperbarui batas maksimal HPS, nominal kontrak default, dan vendor saat paket berubah.
         *
         * Tujuan: membatasi nilai kontrak tidak melampaui HPS paket serta membulatkan 2 desimal
         * demi menghindari artefak floating-point JavaScript pada input angka.
         * Parameter: `{boolean} [overrideNilai=true]` - Apakah nominal kontrak diisi ulang dengan nilai default paket.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onSelectSpkPaket()"`
         */
        onSelectSpkPaket(overrideNilai = true) {
            const data = this.spkPaketMap[this.spkSelectedPaket];
            if (!data) {
                this.spkHpsMax = 0;
                if (overrideNilai) {
                    this.spkNilaiKontrak = '';
                }
                return;
            }
            this.spkHpsMax = parseFloat(data.hps) || 0;
            if (overrideNilai) {
                const defVal = parseFloat(data.nilai_default) || this.spkHpsMax;
                this.spkNilaiKontrak = defVal ? Math.round(defVal * 100) / 100 : '';
            }
            if (data.vendor && !this.spkNamaVendor) {
                this.spkNamaVendor = data.vendor;
            }
        },

        /**
         * Memformat angka numerik menjadi teks mata uang Rupiah untuk pratinjau antarmuka.
         *
         * Tujuan: meneruskan pemformatan ke helper terpusat agar format rupiah seragam di semua modul.
         * Parameter: `{number|string} val` - Angka nominal rupiah.
         * Nilai kembali: `{string}` String rupiah terformat.
         * Contoh pemanggilan: `x-text="formatRupiah(spkHpsMax)"`
         */
        formatRupiah(val) {
            return formatRupiahId(val);
        },

        /**
         * Memvalidasi berkas kontrak saat pengguna memilih berkas pada input `file_spk`.
         *
         * Tujuan: menampilkan pesan kesalahan segera apabila berkas yang dipilih bukan PDF.
         * Parameter: `{Event} event` - Event `change` dari elemen `<input type="file">`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onChangeSpkFile($event)"`
         */
        onChangeSpkFile(event) {
            this.spkFileTouched = true;
            const file = event.target?.files?.[0] || null;
            this.spkFileError = getSpkFileValidationError(file);
        },

        /**
         * Menangkap berkas hasil drag-and-drop pada area `file_spk` agar berkas non-PDF tidak diabaikan diam-diam oleh browser.
         *
         * Tujuan: memunculkan peringatan langsung saat berkas `.docx`/`.jpg` dijatuhkan sekaligus menyalin berkas ke input DOM.
         * Parameter: `{DragEvent} event` - Event `drop` pada pembungkus input `file_spk`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@drop.prevent="onDropSpkFile($event)"`
         */
        onDropSpkFile(event) {
            this.isDraggingSpkFile = false;
            const file = event.dataTransfer?.files?.[0] || null;
            if (!file) {
                return;
            }

            this.spkFileTouched = true;
            this.spkFileError = getSpkFileValidationError(file);

            const input = document.getElementById('file_spk');
            if (input) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                } catch {
                    // mempertahankan spkFileError bila browser menolak mutasi FileList non-accept.
                }
            }
        },

        /**
         * Menahan pengiriman form apabila berkas non-PDF hasil drop tidak diizinkan masuk ke `input.files` oleh browser.
         *
         * Tujuan: menjaga pesan error format PDF tetap tampil alih-alih tertimpa pesan kolom kosong.
         * Parameter: `{SubmitEvent} event` - Event `submit` pada form penerbitan SPK.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@submit="onSubmitSpkForm($event)"`
         */
        onSubmitSpkForm(event) {
            const input = document.getElementById('file_spk');
            if (this.spkFileError && (!input || !input.files || input.files.length === 0)) {
                event.preventDefault();
            }
        },
    };
}
