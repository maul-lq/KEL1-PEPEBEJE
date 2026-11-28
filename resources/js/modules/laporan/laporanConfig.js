/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola inisialisasi konfigurasi SSR/AJAX, pemulihan state dari query URL
 *             (deep linking), dan sinkronisasi state filter laporan kembali ke URL browser.
 */

import { parseJsonDataset } from '../shared/app.js';

/**
 * Menyalin properti konfigurasi dari server atau dataset HTML ke objek state reaktif laporan.
 *
 * Tujuan: memetakan nilai konfigurasi awal atau respons AJAX secara selektif supaya properti
 * komponen Alpine tidak tertimpa apabila suatu field opsional tidak disertakan payload.
 * Parameter: `{Object} target` - Objek state Alpine; `{Object} config` - Objek konfigurasi JSON laporan.
 * Nilai kembali: Tidak mengembalikan nilai (memutasi properti pada `target`).
 * Contoh pemanggilan: `applyLaporanConfig(this, parseJsonDataset(this.$el, 'config', {}));`
 */
export function applyLaporanConfig(target, config) {
    const cfg = config && typeof config === 'object' ? config : {};
    const modular = cfg.modularPayload && typeof cfg.modularPayload === 'object'
        ? cfg.modularPayload
        : {};

    target.activeTab = cfg.initialTab || 'riwayat';
    target.rawRiwayat = Array.isArray(cfg.riwayatData) ? cfg.riwayatData : [];
    target.modularPayload = modular;
    target.selectedModule = modular.selected_module || 'semua';
    target.rolesList = Array.isArray(modular.roles_list) ? modular.roles_list : [];
    target.canDownload = Boolean(cfg.canDownload);
    target.userUnitCode = cfg.userUnitCode || '';
    target.userUnitName = cfg.userUnitName || '';
    target.endpointUrl = cfg.endpointUrl || '/laporan';
    target.pdfUrl = cfg.pdfUrl || '/laporan/unduh-pdf';
    target.csvUrl = cfg.csvUrl || '/laporan/unduh-csv';
    target.defaultYear = cfg.defaultYear || new Date().getFullYear().toString();
    target.laporanSearch = cfg.currentSearch || '';
    target.serverFilteredQ = cfg.currentSearch || '';
    target.laporanFilterTahun = cfg.currentYear || new Date().getFullYear().toString();
    target.laporanFilterBulan = cfg.currentMonth || '';
    target.laporanFilterUnit = cfg.currentUnit || '';
    target.laporanFilterStatus = cfg.currentStatus || '';
    target.laporanFilterRole = cfg.currentRoleFilter || '';
}

/**
 * Membaca dataset JSON dari elemen Alpine (bila ada) lalu menimpa state dengan query URL aktif.
 *
 * Tujuan: mendahulukan parameter URL query string (deep linking) di atas nilai default
 * sehingga tautan hasil filter yang dibagikan langsung memulihkan tab, modul, dan saringan tepat.
 * Parameter: `{Object} state` - Referensi komponen Alpine `laporanApp`; `{Object|null} config` - Konfigurasi opsional.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `hydrateLaporanFromDomAndUrl(this, config);`
 */
export function hydrateLaporanFromDomAndUrl(state, config) {
    if (!config && state.$el?.dataset?.config) {
        applyLaporanConfig(state, parseJsonDataset(state.$el, 'config', {}));
    }
    const params = new URLSearchParams(window.location.search);
    if (params.has('tab')) {
        const tabParam = params.get('tab');
        if (tabParam === 'riwayat' || tabParam === 'laporan') {
            state.activeTab = tabParam;
        }
    }

    if (params.has('module')) {
        const modParam = params.get('module');
        if (state.moduleTabs.some(t => t.key === modParam)) {
            state.selectedModule = modParam;
        }
    }

    if (params.has('q')) {
        const qVal = params.get('q') || '';
        if (state.activeTab === 'riwayat') {
            state.riwayatSearch = qVal;
        } else {
            state.laporanSearch = qVal;
        }
    }

    if (params.has('aktivitas')) {
        state.riwayatFilterAktivitas = params.get('aktivitas') || '';
    }
    if (params.has('waktu')) {
        state.riwayatFilterWaktu = params.get('waktu') || '';
    }
    if (params.has('status')) {
        const st = params.get('status') || '';
        if (state.activeTab === 'riwayat') {
            state.riwayatFilterStatus = st;
        } else {
            state.laporanFilterStatus = st;
        }
    }
    if (params.has('tahun')) {
        const thn = params.get('tahun') || '';
        state.laporanFilterTahun = thn === '' ? 'all' : thn;
    }
    if (params.has('bulan')) {
        state.laporanFilterBulan = params.get('bulan') || '';
    }
    if (params.has('unit')) {
        state.laporanFilterUnit = params.get('unit') || '';
    }
    if (params.has('role_filter')) {
        state.laporanFilterRole = params.get('role_filter') || '';
    }
}

/**
 * Menyinkronkan parameter tab dan filter aktif dari state ke URL query string (Deep Linking).
 *
 * Tujuan: memakai `window.history.replaceState` agar URL tetap dapat disalin atau dimuat
 * ulang tanpa mencemari riwayat tombol Back browser setiap kali pengguna mengetik filter.
 * Parameter: `{Object} state` - Referensi komponen Alpine `laporanApp`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `syncLaporanUrl(this);`
 */
export function syncLaporanUrl(state) {
    const url = new URL(window.location);
    url.searchParams.set('tab', state.activeTab);

    if (state.activeTab === 'riwayat') {
        url.searchParams.delete('module');
        url.searchParams.delete('role_filter');

        if (state.riwayatSearch) url.searchParams.set('q', state.riwayatSearch);
        else url.searchParams.delete('q');

        if (state.riwayatFilterAktivitas) url.searchParams.set('aktivitas', state.riwayatFilterAktivitas);
        else url.searchParams.delete('aktivitas');

        if (state.riwayatFilterWaktu) url.searchParams.set('waktu', state.riwayatFilterWaktu);
        else url.searchParams.delete('waktu');

        if (state.riwayatFilterStatus) url.searchParams.set('status', state.riwayatFilterStatus);
        else url.searchParams.delete('status');
    } else {
        url.searchParams.delete('aktivitas');
        url.searchParams.delete('waktu');

        if (state.selectedModule) url.searchParams.set('module', state.selectedModule);
        else url.searchParams.delete('module');

        if (state.laporanSearch) url.searchParams.set('q', state.laporanSearch);
        else url.searchParams.delete('q');

        if (state.currentFiltersConfig.tahun && state.laporanFilterTahun) {
            url.searchParams.set('tahun', state.laporanFilterTahun);
        } else {
            url.searchParams.delete('tahun');
        }

        if (state.currentFiltersConfig.bulan && state.laporanFilterBulan) {
            url.searchParams.set('bulan', state.laporanFilterBulan);
        } else {
            url.searchParams.delete('bulan');
        }

        if (state.currentFiltersConfig.unit === 'all' && state.laporanFilterUnit) {
            url.searchParams.set('unit', state.laporanFilterUnit);
        } else {
            url.searchParams.delete('unit');
        }

        if ((state.currentFiltersConfig.status_options || []).length > 0 && state.laporanFilterStatus) {
            url.searchParams.set('status', state.laporanFilterStatus);
        } else {
            url.searchParams.delete('status');
        }

        if (state.currentFiltersConfig.has_role_filter && state.laporanFilterRole) {
            url.searchParams.set('role_filter', state.laporanFilterRole);
        } else {
            url.searchParams.delete('role_filter');
        }
    }

    window.history.replaceState({}, '', url);
}
