/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengotomatiskan pengisian nominal tagihan, kwitansi, dan tautan arsip BAST pengajuan bayar PPBJ serta form transfer SP2D Keuangan.
 */

import { parseJsonDataset } from '../shared/app.js';

/**
 * Mengelola formulir pengajuan pembayaran oleh PPBJ dengan prefill metadata BAST & kwitansi.
 *
 * Tujuan: meringankan entri formulir tagihan dan menghindari kesalahan ketik nominal karena
 * sistem otomatis menautkan berkas BAST resmi serta foto inspeksi fisik paket terkait.
 * Parameter: Tidak menerima argumen (peta BAST dibaca dari atribut `data-config`).
 * Nilai kembali: Objek state dan handler perubahan paket untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="pembayaranPengajuan()" data-config="...">`
 */
export function pembayaranPengajuan() {
    return {
        selectedPaket: '',
        bastMap: {},
        nominal: '',
        maxNominal: 0,
        sudahDiajukan: 0,
        tahapTermin: '1',
        nomorKwitansi: '',
        hasExistingKwitansi: false,
        existingKwitansiUrl: '',
        hasExistingBast: false,
        existingBastUrl: '',
        fotoList: [],

        /**
         * Memuat peta paket-BAST awal serta mempertahankan nilai ketikan `old()` pasca validasi gagal.
         *
         * Tujuan: menyimpan sementara nilai lama lalu menimpakannya kembali sesudah `onPaketChange`
         * agar metadata BAST tetap tampil tanpa menimpa nominal editan pengguna saat error validasi.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis saat komponen pengajuan pembayaran dimuat.
         */
        init() {
            const cfg = parseJsonDataset(this.$el, 'config', {});
            this.selectedPaket = cfg.selectedPaket || '';
            this.bastMap = cfg.bastMap || {};
            this.nominal = cfg.nominal ?? '';
            this.tahapTermin = String(cfg.tahapTermin ?? '1');
            this.nomorKwitansi = cfg.nomorKwitansi || '';

            if (this.selectedPaket && this.bastMap[this.selectedPaket]) {
                // simpan dulu nilai old() sebelum memicu onPaketChange supaya koreksi pengguna tidak tertimpa nilai bawaan BAST.
                const prevNominal = this.nominal;
                const prevKwitansi = this.nomorKwitansi;
                const prevTermin = cfg.tahapTermin;
                this.onPaketChange();
                if (prevNominal) {
                    this.nominal = prevNominal;
                }
                if (prevKwitansi) {
                    this.nomorKwitansi = prevKwitansi;
                }
                if (prevTermin) {
                    this.tahapTermin = String(prevTermin);
                }
            }
        },

        /**
         * Mengisi otomatis sisa nominal tagihan, termin berikutnya, nomor kwitansi, URL berkas BAST, dan galeri foto saat paket dipilih.
         *
         * Tujuan: mereset seluruh state menjadi kosong bila pilihan paket dihapus agar tidak
         * menyisakan pratinjau dokumen milik paket lain.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@change="onPaketChange()"`
         */
        onPaketChange() {
            const data = this.bastMap[this.selectedPaket];
            if (data) {
                this.nominal = data.nominal || '';
                // menyimpan sisa batas nominal paket untuk atribut max input tanpa menimpa old() ketika validasi gagal.
                this.maxNominal = Number(data.nominal) || 0;
                this.sudahDiajukan = Number(data.sudah_diajukan) || 0;
                this.tahapTermin = String(data.next_termin || 1);
                this.nomorKwitansi = data.nomor_kwitansi || '';
                this.hasExistingKwitansi = !!data.file_kwitansi;
                this.existingKwitansiUrl = data.file_kwitansi || '';
                this.hasExistingBast = !!data.file_bast_signed;
                this.existingBastUrl = data.file_bast_signed || '';
                this.fotoList = data.foto_dokumentasi || [];
            } else {
                this.nominal = '';
                this.maxNominal = 0;
                this.sudahDiajukan = 0;
                this.tahapTermin = '1';
                this.nomorKwitansi = '';
                this.hasExistingKwitansi = false;
                this.existingKwitansiUrl = '';
                this.hasExistingBast = false;
                this.existingBastUrl = '';
                this.fotoList = [];
            }
        },
    };
}

/**
 * Mengelola state pembukaan modal alasan penolakan/revisi tagihan per baris tabel pembayaran.
 *
 * Tujuan: mengisolasi flag `openEdit` per baris supaya tombol revisi/tolak hanya membuka
 * form milik nomor pembayaran terkait.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state Alpine.js dengan properti `openEdit`.
 * Contoh pemanggilan: `<tr x-data="pembayaranRejectRow()">`
 */
export function pembayaranRejectRow() {
    return {
        openEdit: false,
    };
}

/**
 * Memperbarui batas maksimum dan teks bantuan pada input `#nominal_cair` agar sesuai nominal SPP terpilih.
 *
 * Tujuan: menegakkan batas `nominal_cair <= nominal_pengajuan` secara langsung di browser lewat atribut `data-max`
 * yang dipantau oleh komponen `rupiahInput`.
 * Parameter: `{string|number|null} maxNominal` - Batas maksimum nominal tagihan Perintah Bayar.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `syncNominalCairLimit('45000000');`
 */
function syncNominalCairLimit(maxNominal) {
    const nomInput = document.getElementById('nominal_cair');
    const hintEl = document.getElementById('nominal_cair_hint');
    const parsedMax = parseFloat(maxNominal || '0') || 0;

    if (nomInput) {
        const wrapper = nomInput.closest('[x-data]');
        if (parsedMax > 0) {
            nomInput.setAttribute('max', String(parsedMax));
            if (wrapper) {
                wrapper.setAttribute('data-max', String(parsedMax));
            }
        } else {
            nomInput.removeAttribute('max');
            if (wrapper) {
                wrapper.removeAttribute('data-max');
            }
        }
    }

    if (hintEl) {
        if (parsedMax > 0) {
            hintEl.textContent = `Maksimal Rp ${parsedMax.toLocaleString('id-ID')}; bila dicairkan lebih kecil, selisihnya otomatis dikembalikan ke pos anggaran MAK.`;
        } else {
            hintEl.textContent = 'Maksimal sebesar nominal Perintah Bayar terpilih; bila dicairkan lebih kecil, selisihnya otomatis dikembalikan ke pos anggaran MAK.';
        }
    }
}

/**
 * Mengisi otomatis select tagihan cair dan input nominal transfer lalu menggulir layar ke form SP2D.
 *
 * Tujuan: memudahkan bendahara Keuangan memproses pencairan langsung dari baris tabel antrean
 * tanpa harus mencari ulang nomor pembayaran secara manual di dropdown.
 * Parameter: `{string} nomorPembayaran` - Nomor tagihan target; `{string|number} nominal` - Nominal tagihan.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `selectPembayaranCair('BYR-2026-001', '45000000');`
 */
function selectPembayaranCair(nomorPembayaran, nominal) {
    const sel = document.getElementById('nomor_pembayaran_cair');
    if (sel) {
        sel.value = nomorPembayaran || '';
    }

    syncNominalCairLimit(nominal);

    const nomInput = document.getElementById('nominal_cair');
    if (nomInput && nominal) {
        nomInput.value = nominal;
        // beri tahu komponen rupiahInput agar nilai prefill langsung diformat bertitik dan hidden input ikut tersinkron.
        nomInput.dispatchEvent(new CustomEvent('rupiah-set', { detail: { value: nominal }, bubbles: true }));
    }

    const formEl = document.getElementById('form-pencairan-sp2d');
    if (formEl) {
        formEl.scrollIntoView({ behavior: 'smooth', block: 'center' });
    }
}

/**
 * Mengikat listener dropdown tagihan dan delegasi klik tombol `[data-select-spp]` untuk SP2D.
 *
 * Tujuan: memakai event delegation agar tombol aksi pada daftar antrean selalu sinkron dengan
 * input `#nominal_cair` dan formulir `#form-pencairan-sp2d` tanpa script inline di view.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `initPembayaranPencairan();`
 */
export function initPembayaranPencairan() {
    const selectSpp = document.getElementById('nomor_pembayaran_cair');
    if (selectSpp) {
        selectSpp.addEventListener('change', function () {
            const opt = this.options[this.selectedIndex];
            const nom = opt?.getAttribute('data-nominal');
            syncNominalCairLimit(nom);

            const nomInput = document.getElementById('nominal_cair');
            if (nom && nomInput) {
                nomInput.value = nom;
                // beri tahu komponen rupiahInput agar tampilan bertitik dan hidden input numerik tersinkron dari pilihan dropdown SPP.
                nomInput.dispatchEvent(new CustomEvent('rupiah-set', { detail: { value: nom }, bubbles: true }));
            }
        });
    }

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }
        const btn = target.closest('[data-select-spp]');
        if (btn) {
            selectPembayaranCair(
                btn.dataset.selectSpp,
                btn.dataset.selectNominal
            );
        }
    });
}
