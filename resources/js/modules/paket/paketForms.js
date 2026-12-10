/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun logika penentuan jalur pengadaan berdasar ambang HPS, penyelarasan metode default, selisih MAK, dan state halaman paket.
 */

import { formatRupiahId, parseJsonDataset } from '../shared/app.js';

/**
 * Menentukan key jalur routing pengadaan berdasarkan nominal Harga Perkiraan Sendiri (HPS).
 *
 * Tujuan: menduplikasi aturan ambang Rp50 juta dan Rp200 juta di frontend supaya pratinjau
 * jalur muncul langsung saat PPBJ mengetik nilai HPS sebelum dikirim ke backend.
 * Parameter: `{number|string} hps` - Nominal HPS paket pengadaan.
 * Nilai kembali: `{string|null}` Salah satu dari `'langsung'`, `'pp'`, `'ppk'`, atau `null` bila <= 0.
 * Contoh pemanggilan: `const jalur = resolvePaketRouting(75000000);`
 */
function resolvePaketRouting(hps) {
    const n = parseFloat(hps) || 0;
    if (n <= 0) {
        return null;
    }
    if (n <= 50000000) {
        return 'langsung';
    }
    if (n <= 200000000) {
        return 'pp';
    }
    return 'ppk';
}

/**
 * Menyelaraskan nilai pilihan metode pengadaan ketika jalur routing berubah.
 *
 * Tujuan: menjaga agar pilihan metode yang sudah valid pada jalur barunya tidak tertimpa,
 * sedangkan metode jalur sebelumnya otomatis diganti ke standar jalur tujuan (`SPK`/`Tender`).
 * Parameter: `{string|null} routing` - Jalur aktif; `{string} currentMetode` - Metode yang sedang dipilih.
 * Nilai kembali: `{string}` Nama metode pengadaan yang sesuai dengan jalur aktif.
 * Contoh pemanggilan: `this.metode = resolveDefaultMetode(this.routing(), this.metode);`
 */
function resolveDefaultMetode(routing, currentMetode) {
    if (routing === 'langsung') {
        return 'Pengadaan Langsung';
    }
    if (routing === 'pp') {
        if (
            currentMetode === 'Pengadaan Langsung'
            || !['Non-Tender Inaproc', 'Tender SPSE', 'SPK', 'Surat Pesanan', 'Surat Kontrak', 'E-Purchasing'].includes(currentMetode)
        ) {
            return 'Non-Tender Inaproc';
        }
    } else if (routing === 'ppk') {
        if (
            currentMetode === 'Pengadaan Langsung'
            || !['Tender SPSE', 'Non-Tender Inaproc', 'Tender', 'E-Purchasing', 'Seleksi', 'Penunjukan Langsung'].includes(currentMetode)
        ) {
            return 'Tender SPSE';
        }
    }
    return currentMetode;
}

/**
 * Mengelola state reaktif formulir registrasi paket pengadaan baru oleh Koordinator PPBJ.
 *
 * Tujuan: menghubungkan pilihan surat permohonan ke nilai HPS bawaan, judul paket, kalkulasi
 * selisih pagu MAK (`getDeltaMak`), serta penentuan jalur pengadaan otomatis.
 * Parameter: Tidak menerima argumen (konfigurasi awal dibaca dari atribut `data-config`).
 * Nilai kembali: Objek state dan handler interaktif pembuatan paket untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="paketCreate()" data-config="...">`
 */
export function paketCreate() {
    return {
        hps: '',
        namaPaket: '',
        jenisPengadaan: 'Barang',
        idUserPpk: '',
        metode: '',
        selectedSurat: '',
        permohonanMap: {},

        /**
         * Memuat konfigurasi awal dan mengisi otomatis data paket bila surat sudah terpilih lewat query string.
         *
         * Tujuan: mendukung akses langsung tombol "Buat Paket" dari detail permohonan agar
         * formulir otomatis terisi tanpa PPBJ memilih ulang nomor surat.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dijalankan otomatis oleh Alpine saat halaman `paket.create` dimuat.
         */
        init() {
            const cfg = parseJsonDataset(this.$el, 'config', {});
            this.hps = cfg.hps ?? '';
            this.namaPaket = cfg.namaPaket ?? '';
            this.jenisPengadaan = cfg.jenisPengadaan || 'Barang';
            this.idUserPpk = cfg.idUserPpk ?? '';
            this.metode = cfg.metode ?? '';
            this.selectedSurat = cfg.selectedSurat ?? '';
            this.permohonanMap = cfg.permohonanMap || {};

            if (this.selectedSurat) {
                this.onSelectSurat(this.selectedSurat);
            }
        },

        /**
         * Memperbarui HPS, judul paket default, jenis pengadaan pecahan, PPK awal, dan metode saat nomor surat dipilih.
         *
         * Tujuan: hanya mengisi `namaPaket` jika masih kosong supaya ketikan manual PPBJ tidak hilang, serta mewarisi jenis split & PPK awal.
         * Parameter: `{string} nomor` - Nomor surat permohonan terpilih.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onSelectSurat($event.target.value)"`
         */
        onSelectSurat(nomor) {
            this.selectedSurat = nomor;
            if (nomor && this.permohonanMap[nomor]) {
                const item = this.permohonanMap[nomor];
                this.hps = item.pagu;
                if (!this.namaPaket || this.namaPaket.trim() === '') {
                    this.namaPaket = item.perihal ? `Pengadaan ${item.perihal}` : '';
                }
                if (item.jenisPengadaanSplit) {
                    this.jenisPengadaan = item.jenisPengadaanSplit;
                }
                if (item.idUserPpkAwal) {
                    this.idUserPpk = String(item.idUserPpkAwal);
                }
                this.syncMetodeWithRouting();
            }
        },

        /**
         * Menghitung jalur pengadaan aktif berdasar nilai `hps` saat ini.
         *
         * Tujuan: membungkus pemanggilan helper agar ringkas dipakai pada binding Blade.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{string|null}` Kode jalur (`langsung`, `pp`, `ppk`, atau `null`).
         * Contoh pemanggilan: `x-show="routing() === 'ppk'"`
         */
        routing() {
            return resolvePaketRouting(this.hps);
        },

        /**
         * Menyesuaikan pilihan metode pengadaan terhadap jalur routing terhitung saat ini.
         *
         * Tujuan: mencegah kombinasi tidak valid seperti Belanja Langsung tetap terpilih untuk HPS > Rp200 juta.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@input="syncMetodeWithRouting()"`
         */
        syncMetodeWithRouting() {
            this.metode = resolveDefaultMetode(this.routing(), this.metode);
        },

        /**
         * Menghitung selisih antara HPS baru dengan estimasi pagu awal surat permohonan.
         *
         * Tujuan: memberi indikasi real-time potensi kelebihan kebutuhan pagu atau efisiensi MAK.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{number}` Nilai delta HPS terhadap pagu surat (positif = lebih besar dari estimasi awal).
         * Contoh pemanggilan: `x-text="formatRupiah(getDeltaMak())"`
         */
        getDeltaMak() {
            if (!this.selectedSurat || !this.permohonanMap[this.selectedSurat]) {
                return 0;
            }
            const n = parseFloat(this.hps) || 0;
            return n - this.permohonanMap[this.selectedSurat].pagu;
        },

        /**
         * Memformat angka ke representasi Rupiah Indonesia tanpa angka desimal.
         *
         * Tujuan: memakai utilitas global agar seluruh tampilan angka di formulir paket seragam.
         * Parameter: `{number|string} val` - Angka nominal yang akan diformat.
         * Nilai kembali: `{string}` String berformat mata uang IDR.
         * Contoh pemanggilan: `x-text="formatRupiah(hps)"`
         */
        formatRupiah(val) {
            return formatRupiahId(val);
        },
    };
}

/**
 * Mengelola state reaktif formulir perubahan dan perbaikan paket pengadaan pasca reviu PP/PPK.
 *
 * Tujuan: menghitung perubahan delta pagu relatif terhadap `hpsAwal` serta memvalidasi secara
 * visual kecukupan sisa saldo rekening MAK ketika HPS paket dinaikkan.
 * Parameter: Tidak menerima argumen (state awal dibaca dari atribut `data-config`).
 * Nilai kembali: Objek state dan method interaktif sunting paket untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="paketEdit()" data-config="...">`
 */
export function paketEdit() {
    return {
        hps: '',
        hpsAwal: 0,
        sisaMak: 0,
        metode: '',

        /**
         * Menginisialisasi nilai HPS awal, sisa saldo MAK terkini, dan metode paket yang disunting.
         *
         * Tujuan: memparsing nilai numerik lebih awal agar perbandingan `getDeltaMak()` bebas
         * penggabungan string JavaScript.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat halaman `paket.edit` dimuat.
         */
        init() {
            const cfg = parseJsonDataset(this.$el, 'config', {});
            this.hps = cfg.hps ?? '';
            this.hpsAwal = parseFloat(cfg.hpsAwal || 0) || 0;
            this.sisaMak = parseFloat(cfg.sisaMak || 0) || 0;
            this.metode = cfg.metode ?? '';
        },

        /**
         * Menghitung jalur routing berdasarkan nominal HPS perubahan terbaru.
         *
         * Tujuan: mendeteksi perubahan jalur misalnya dari PP menjadi PPK apabila HPS direvisi naik.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{string|null}` Jalur routing pengadaan aktif.
         * Contoh pemanggilan: `x-text="routing()"`
         */
        routing() {
            return resolvePaketRouting(this.hps);
        },

        /**
         * Menyelaraskan metode pengadaan jika perubahan HPS menggeser kelas jalur paket.
         *
         * Tujuan: menjaga validitas pilihan metode saat menyimpan perubahan ke backend.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@input="syncMetodeWithRouting()"`
         */
        syncMetodeWithRouting() {
            this.metode = resolveDefaultMetode(this.routing(), this.metode);
        },

        /**
         * Menghitung selisih antara HPS baru dengan HPS sebelum paket disunting.
         *
         * Tujuan: menampilkan apakah perubahan HPS meminta tambahan dana dari sisa MAK atau justru mengembalikan efisiensi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{number}` Selisih nominal terhadap `hpsAwal`.
         * Contoh pemanggilan: `x-show="getDeltaMak() > sisaMak"`
         */
        getDeltaMak() {
            const n = parseFloat(this.hps) || 0;
            return n - this.hpsAwal;
        },

        /**
         * Memformat angka ke representasi mata uang Rupiah.
         *
         * Tujuan: menyediakan helper format rupiah langsung di konteks scope `paketEdit`.
         * Parameter: `{number|string} val` - Angka nominal target.
         * Nilai kembali: `{string}` String Rupiah Indonesia.
         * Contoh pemanggilan: `x-text="formatRupiah(sisaMak)"`
         */
        formatRupiah(val) {
            return formatRupiahId(val);
        },
    };
}

/**
 * Memeriksa apakah berkas kwitansi belanja langsung memenuhi format dokumen PDF atau gambar (JPG/JPEG/PNG).
 *
 * Tujuan: memberikan umpan balik langsung di dalam modal begitu pengguna memilih atau menjatuhkan
 * berkas berformat terlarang (seperti `.zip` atau `.txt`) tanpa menunggu halaman dimuat ulang.
 * Parameter: `{File|null} file` - Objek berkas dari input file atau hasil drag-and-drop.
 * Nilai kembali: `{string}` Pesan kesalahan validasi, atau string kosong bila berkas valid/kosong.
 * Contoh pemanggilan: `const pesan = getKwitansiValidationError(file);`
 */
function getKwitansiValidationError(file) {
    if (!file) {
        return '';
    }

    const parts = String(file.name || '').split('.');
    const ext = parts.length > 1 ? parts.pop().toLowerCase() : '';
    const allowedExts = ['pdf', 'jpg', 'jpeg', 'png'];
    const mime = String(file.type || '').toLowerCase();
    const allowedMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/jpg'];

    // menolak berkas yang ekstensinya di luar PDF/gambar atau memiliki MIME arsip/teks meski ekstensi disamarkan.
    if (!allowedExts.includes(ext) || (mime !== '' && !allowedMimes.includes(mime))) {
        return 'File kwitansi belanja harus berupa dokumen PDF atau gambar.';
    }

    if (file.size > 10 * 1024 * 1024) {
        return 'Ukuran berkas kwitansi belanja melebihi batas maksimal 10 MB.';
    }

    return '';
}

/**
 * Mengelola state pemilihan baris aktif dan validasi berkas modal Belanja Langsung pada halaman daftar paket.
 *
 * Tujuan: menyiapkan state `selectedPaket` serta menangkap pemilihan/drop berkas kwitansi tidak valid
 * agar peringatan muncul seketika di dalam modal meskipun browser menyaring atribut `accept`.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state dan handler Alpine.js halaman indeks paket.
 * Contoh pemanggilan: `<div x-data="paketIndexPage()">`
 */
export function paketIndexPage() {
    return {
        selectedPaket: '',
        selectedPaketHps: 0,
        kwitansiFileError: '',
        kwitansiTouched: false,
        isDraggingKwitansi: false,

        /**
         * Menghitung batas maksimum harga akhir Belanja Langsung (nilai terkecil antara Rp50 juta dan HPS paket).
         */
        get belanjaMaxNominal() {
            if (this.selectedPaketHps > 0) {
                return Math.min(50000000, this.selectedPaketHps);
            }
            return 50000000;
        },

        /**
         * Membaca parameter kueri `?selected=` saat halaman indeks paket dimuat.
         *
         * Tujuan: menyorot baris paket target secara otomatis ketika pengguna masuk melalui
         * tautan riwayat aktivitas atau notifikasi sistem.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat halaman `paket.index` dimuat.
         */
        init() {
            const initialDataset = this.$el?.dataset?.selectedPaket || '';
            const params = new URLSearchParams(window.location.search);
            const selected = initialDataset || params.get('selected');
            if (selected) {
                this.selectedPaket = selected;
            }
        },

        /**
         * Membuka modal Belanja Langsung untuk paket tertentu sambil membersihkan sisa error klien sebelumnya.
         *
         * Tujuan: mencegah pesan peringatan dari percobaan paket sebelumnya terbawa saat berpindah baris paket.
         * Parameter: `{string} nomorPaket` - Nomor paket pengadaan yang akan dieksekusi.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@click="openBelanjaModal('PKT/2026/005')"`
         */
        openBelanjaModal(nomorPaket, nilaiHps = 0) {
            this.selectedPaket = nomorPaket;
            this.selectedPaketHps = parseFloat(nilaiHps || 0) || 0;
            this.kwitansiFileError = '';
            this.kwitansiTouched = true;
            this.isDraggingKwitansi = false;
            const input = document.getElementById('modal_file_kwitansi');
            if (input) {
                input.value = '';
            }
            window.dispatchEvent(new CustomEvent('open-modal', { detail: 'modal-belanja-langsung' }));
        },

        /**
         * Memvalidasi berkas kwitansi saat pengguna memilih berkas lewat dialog input file.
         *
         * Tujuan: menampilkan pesan kesalahan tepat setelah berkas dipilih tanpa menghapus berkas
         * dari input agar pengiriman ke server tetap tervalidasi konsisten bila tombol simpan ditekan.
         * Parameter: `{Event} event` - Event `change` dari elemen `<input type="file">`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onChangeKwitansiFile($event)"`
         */
        onChangeKwitansiFile(event) {
            this.kwitansiTouched = true;
            const file = event.target?.files?.[0] || null;
            this.kwitansiFileError = getKwitansiValidationError(file);
        },

        /**
         * Menangkap berkas hasil drag-and-drop pada area unggah kwitansi sebelum ditolak diam-diam oleh atribut `accept`.
         *
         * Tujuan: memastikan browser tidak mengabaikan drop berkas `.zip`/`.txt` tanpa pesan peringatan,
         * sekaligus menyalin berkas ke input DOM agar validasi klien dan server berjalan seragam.
         * Parameter: `{DragEvent} event` - Event `drop` pada pembungkus input kwitansi.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@drop.prevent="onDropKwitansiFile($event)"`
         */
        onDropKwitansiFile(event) {
            this.isDraggingKwitansi = false;
            const file = event.dataTransfer?.files?.[0] || null;
            if (!file) {
                return;
            }

            this.kwitansiTouched = true;
            this.kwitansiFileError = getKwitansiValidationError(file);

            const input = document.getElementById('modal_file_kwitansi');
            if (input) {
                try {
                    const dt = new DataTransfer();
                    dt.items.add(file);
                    input.files = dt.files;
                } catch {
                    // mempertahankan state kwitansiFileError apabila browser menolak mutasi FileList non-accept.
                }
            }
        },

        /**
         * Menahan pengiriman form Belanja Langsung jika berkas terlarang sempat ditolak mutasinya oleh browser.
         *
         * Tujuan: karena `file_kwitansi_belanja` bersifat opsional (`nullable`), guard ini mencegah form
         * terkirim sebagai input kosong apabila browser mengosongkan `input.files` saat drop berkas tidak valid.
         * Parameter: `{SubmitEvent} event` - Event `submit` pada form `modal-belanja-langsung`.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@submit="onSubmitBelanjaLangsung($event)"`
         */
        onSubmitBelanjaLangsung(event) {
            const input = document.getElementById('modal_file_kwitansi');
            if (this.kwitansiFileError && (!input || !input.files || input.files.length === 0)) {
                event.preventDefault();
                event.currentTarget?.closest('.overflow-y-auto')?.scrollTo({ top: 0, behavior: 'smooth' });
            }
        },
    };
}
