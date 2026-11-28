/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul komponen dialog modal Alpine (`modalDialog`) lengkap dengan penguncian gulir body dan jebakan fokus keyboard aksesibel.
 */

/**
 * Menyediakan komponen dialog modal dengan penguncian scroll body dan jebakan fokus keyboard (a11y).
 *
 * Tujuan: mengelola perpindahan fokus Tab/Shift+Tab tetap di dalam dialog saat `focusable`
 * aktif serta memicu modal berdasarkan ID via CustomEvent window `open-modal`/`close-modal`.
 * Parameter: Tidak menerima argumen (status awal & fokus dibaca dari `data-show` dan `data-focusable`).
 * Nilai kembali: Objek state dan helper navigasi fokus keyboard modal untuk Alpine.js.
 * Contoh pemanggilan: `<div id="modal-detail" x-data="modalDialog()" data-show="0" data-focusable="1">`
 */
export function modalDialog() {
    return {
        show: false,
        focusable: false,

        /**
         * Menginisialisasi status buka modal dan mengawasi perubahan `show` untuk kunci scroll dan fokus.
         */
        init() {
            this.show = this.$el.dataset.show === '1';
            this.focusable = this.$el.dataset.focusable === '1';

            this.$watch('show', (value) => {
                if (value) {
                    document.body.classList.add('overflow-y-hidden');
                    if (this.focusable) {
                        // memberi jeda 100ms supaya transisi CSS visibilitas elemen rampung sebelum focus().
                        setTimeout(() => this.firstFocusable()?.focus(), 100);
                    }
                } else {
                    document.body.classList.remove('overflow-y-hidden');
                }
            });
        },

        /**
         * Membuka modal ini apabila event global menyebutkan ID elemen yang cocok.
         */
        onWindowOpen(targetId) {
            if (targetId === this.$el.id) {
                this.show = true;
            }
        },

        /**
         * Menutup modal ini bila event penutupan menargetkan ID elemen modal saat ini.
         */
        onWindowClose(targetId) {
            if (targetId === this.$el.id) {
                this.show = false;
            }
        },

        /**
         * Menutup dialog modal secara langsung.
         */
        close() {
            this.show = false;
        },

        /**
         * Mengumpulkan seluruh elemen interaktif di dalam modal yang tidak berstatus `disabled`.
         */
        focusables() {
            const selector = "a, button, input:not([type='hidden']), textarea, select, details, [tabindex]:not([tabindex='-1'])";
            return [...this.$el.querySelectorAll(selector)].filter((el) => !el.hasAttribute('disabled'));
        },

        firstFocusable() {
            return this.focusables()[0];
        },

        lastFocusable() {
            return this.focusables().slice(-1)[0];
        },

        nextFocusable() {
            return this.focusables()[this.nextFocusableIndex()] || this.firstFocusable();
        },

        prevFocusable() {
            return this.focusables()[this.prevFocusableIndex()] || this.lastFocusable();
        },

        nextFocusableIndex() {
            const list = this.focusables();
            return (list.indexOf(document.activeElement) + 1) % (list.length + 1);
        },

        prevFocusableIndex() {
            const list = this.focusables();
            return (list.indexOf(document.activeElement) - 1 + list.length + 1) % (list.length + 1);
        },
    };
}
