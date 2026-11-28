/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul listener delegasi DOM global berbasis atribut `data-*` untuk auto-submit filter, konfirmasi form, refresh halaman, dan pilih-semua kotak centang.
 */

/**
 * Mengikat listener delegasi DOM global melalui atribut `data-*` agar view Blade bebas JS inline.
 *
 * Tujuan: menampung empat pola umum (`[data-auto-submit]`, `form[data-confirm]`,
 * `[data-reload-page]`, dan `[data-check-scope]`) dalam satu listener tingkat dokumen demi
 * menjaga kebersihan markup Blade dan efisiensi memori browser.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Tidak mengembalikan nilai (mendaftarkan global event listener).
 * Contoh pemanggilan: `initGlobalDomHandlers();`
 */
export function initGlobalDomHandlers() {
    document.addEventListener('change', (event) => {
        const target = event.target;
        if (target instanceof Element && target.matches('[data-auto-submit]')) {
            target.form?.submit();
        }
    });

    document.addEventListener('submit', (event) => {
        const form = event.target;
        // menahan pengiriman form destruktif hingga pengguna menyetujui dialog konfirmasi data-confirm.
        if (form instanceof HTMLFormElement && form.dataset.confirm) {
            if (!window.confirm(form.dataset.confirm)) {
                event.preventDefault();
            }
        }
    });

    document.addEventListener('click', (event) => {
        const target = event.target;
        if (!(target instanceof Element)) {
            return;
        }

        const reloadBtn = target.closest('[data-reload-page]');
        if (reloadBtn) {
            window.location.reload();
            return;
        }

        const checkBtn = target.closest('[data-check-scope]');
        if (checkBtn) {
            const scopeSelector = checkBtn.dataset.checkScope;
            const inputSelector = checkBtn.dataset.checkSelector || 'input[type="checkbox"]';
            const checked = checkBtn.dataset.checkState === 'true';
            const container = checkBtn.closest(scopeSelector);
            if (container) {
                container.querySelectorAll(inputSelector).forEach((checkbox) => {
                    checkbox.checked = checked;
                });
            }
        }
    });
}
