/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani komunikasi jaringan modul Laporan meliputi penyusunan query string,
 *             pembaruan payload AJAX berbasis AbortController, dan pemicuan unduh PDF+CSV simultan.
 */

/**
 * Menyusun query parameters laporan untuk permintaan AJAX JSON maupun ekspor PDF/CSV.
 *
 * Tujuan: menahan pengiriman parameter `unit` bila modul unit dikunci ke unit pengusul
 * sendiri (`locked_own`) agar parameter URL tidak memberi kesan lintas unit bisa dipilih.
 * Parameter: `{Object} state` - State komponen laporan; `{boolean} [includeSearch=true]`; `{boolean} [includeLaporanOnly=false]`.
 * Nilai kembali: `{URLSearchParams}` Objek parameter URL terstandar.
 * Contoh pemanggilan: `const qs = buildLaporanQueryParams(this, true, false).toString();`
 */
export function buildLaporanQueryParams(state, includeSearch = true, includeLaporanOnly = false) {
    const params = new URLSearchParams();

    if (includeLaporanOnly) {
        params.set('laporan_only', '1');
    }
    if (state.selectedModule) {
        params.set('module', state.selectedModule);
    }
    params.set('tahun', state.laporanFilterTahun || 'all');

    if (state.laporanFilterBulan) {
        params.set('bulan', state.laporanFilterBulan);
    }
    if (state.laporanFilterUnit && state.currentFiltersConfig.unit !== 'locked_own') {
        params.set('unit', state.laporanFilterUnit);
    }
    if (state.laporanFilterStatus) {
        params.set('status', state.laporanFilterStatus);
    }
    if (state.laporanFilterRole) {
        params.set('role_filter', state.laporanFilterRole);
    }
    if (includeSearch && state.laporanSearch) {
        params.set('q', state.laporanSearch);
    }

    return params;
}

/**
 * Memuat ulang kartu KPI dan baris rincian modul laporan dari server sesuai filter aktif.
 *
 * Tujuan: membatalkan permintaan fetch sebelumnya via `AbortController` setiap filter baru
 * dipilih sehingga respons jaringan lambat tidak menimpa data filter yang lebih mutakhir.
 * Parameter: `{Object} state` - Referensi komponen Alpine `laporanApp`.
 * Nilai kembali: `{Promise<void>}` Promise pembaruan payload modular dari server.
 * Contoh pemanggilan: `await refreshLaporanFromServer(this);`
 */
export async function refreshLaporanFromServer(state) {
    // batalkan permintaan sebelumnya untuk mencegah race condition antar respons filter cepat.
    if (state.fetchController) {
        state.fetchController.abort();
    }
    state.fetchController = new AbortController();
    state.isLoadingLaporan = true;

    try {
        const qs = buildLaporanQueryParams(state, false, true).toString();
        const res = await fetch(`${state.endpointUrl}?${qs}`, {
            method: 'GET',
            headers: {
                'Accept': 'application/json',
                'X-Requested-With': 'XMLHttpRequest',
            },
            signal: state.fetchController.signal,
        });

        if (!res.ok) {
            return;
        }

        const data = await res.json();
        if (data && data.modular) {
            state.modularPayload = data.modular;
            state.serverFilteredQ = '';
            if (Array.isArray(data.modular.roles_list)) {
                state.rolesList = data.modular.roles_list;
            }
            if (data.modular.selected_module && !state.moduleTabs.some(t => t.key === state.selectedModule)) {
                state.selectedModule = data.modular.selected_module;
            }
            state.laporanPage = 1;
        }
    } catch (err) {
        if (err?.name !== 'AbortError') {
            console.error('Gagal memperbarui data laporan:', err);
        }
    } finally {
        state.isLoadingLaporan = false;
    }
}

/**
 * Mengunduh laporan PDF terformat dan CSV (RAW) secara simultan sesuai modul dan filter aktif.
 *
 * Tujuan: memberi jeda 450ms antara pemicuan tautan unduh PDF dan CSV supaya browser tidak
 * memblokir unduhan beruntun sebagai pop-up ganda, tanpa memunculkan error jika hak unduh absen.
 * Parameter: `{Object} state` - Referensi komponen Alpine `laporanApp`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `triggerDownloadLaporan(this);`
 */
export function triggerDownloadLaporan(state) {
    if (!state.canDownload || state.isDownloading || state.activeModuleKeys.length === 0) {
        return;
    }

    const qs = buildLaporanQueryParams(state, true, false).toString();
    const pdfHref = `${state.pdfUrl}?${qs}`;
    const csvHref = `${state.csvUrl}?${qs}`;

    state.isDownloading = true;
    state.downloadFeedback = 'Mengunduh PDF & CSV...';

    const triggerFile = (href) => {
        const link = document.createElement('a');
        link.href = href;
        link.setAttribute('download', '');
        link.style.display = 'none';
        document.body.appendChild(link);
        link.click();
        setTimeout(() => link.remove(), 1000);
    };

    triggerFile(pdfHref);
    setTimeout(() => {
        triggerFile(csvHref);
    }, 450);

    setTimeout(() => {
        state.isDownloading = false;
        state.downloadFeedback = '';
    }, 1600);
}
