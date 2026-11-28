/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Merangkai komponen reaktif Alpine.js `laporanApp` untuk halaman Riwayat dan Laporan
 *             dengan mendelegasikan konfigurasi URL, sinkronisasi AJAX, dan penyaringan ke sub-modul.
 */

import { applyLaporanConfig, hydrateLaporanFromDomAndUrl, syncLaporanUrl } from './laporanConfig.js';
import { filterLaporanRows, filterRiwayatItems, paginateSlice, statusBadgeClass } from './laporanFilters.js';
import { buildLaporanQueryParams, refreshLaporanFromServer, triggerDownloadLaporan } from './laporanServerSync.js';

/**
 * Membuat factory state komponen Alpine `laporanApp`.
 *
 * Tujuan: menyediakan satu pabrik komponen yang memadukan getter payload modular RBAC,
 * kontrol switcher modul/tab, dan aksi reset/unduh tanpa menumpuk logika helper di dalam satu file.
 * Parameter: `{Object|null} [config=null]` - Objek konfigurasi opsional untuk inisialisasi langsung.
 * Nilai kembali: `{Object}` Objek state dan method siap pakai untuk `Alpine.data('laporanApp', laporanApp)`.
 * Contoh pemanggilan: `<div x-data="laporanApp" data-config="...">`
 */
export function laporanApp(config = null) {
    const state = {
        activeTab: 'riwayat',
        rawRiwayat: [],
        modularPayload: {},
        selectedModule: 'semua',
        rolesList: [],
        canDownload: false,
        userUnitCode: '',
        userUnitName: '',
        endpointUrl: '/laporan',
        pdfUrl: '/laporan/unduh-pdf',
        csvUrl: '/laporan/unduh-csv',
        defaultYear: new Date().getFullYear().toString(),

        riwayatSearch: '',
        riwayatFilterAktivitas: '',
        riwayatFilterWaktu: '',
        riwayatFilterStatus: '',
        riwayatPage: 1,
        riwayatPerPage: 10,

        laporanSearch: '',
        serverFilteredQ: '',
        laporanFilterTahun: new Date().getFullYear().toString(),
        laporanFilterBulan: '',
        laporanFilterUnit: '',
        laporanFilterStatus: '',
        laporanFilterRole: '',
        laporanPage: 1,
        laporanPerPage: 10,
        isLoadingLaporan: false,
        isDownloading: false,
        downloadFeedback: '',
        fetchController: null,

        /**
         * Menginisialisasi komponen laporan dengan membaca dataset JSON dan menyinkronkan parameter URL.
         *
         * Tujuan: memulihkan state dari DOM `data-config` serta query string URL saat mount awal.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat wadah laporan dimuat.
         */
        init() {
            hydrateLaporanFromDomAndUrl(this, config);
        },

        get activeModuleKeys() {
            return Array.isArray(this.modularPayload.active_module_keys)
                ? this.modularPayload.active_module_keys
                : [];
        },

        get moduleTabs() {
            return Array.isArray(this.modularPayload.tabs)
                ? this.modularPayload.tabs
                : [];
        },

        get currentView() {
            if (this.selectedModule === 'semua' && this.modularPayload.semua_view) {
                return this.modularPayload.semua_view;
            }
            if (this.modularPayload.modules && this.modularPayload.modules[this.selectedModule]) {
                return this.modularPayload.modules[this.selectedModule];
            }
            return this.modularPayload.current_view || {
                key: 'kosong',
                tab_label: 'Belum Ada Modul Laporan',
                description: 'Akun Anda belum memiliki akses modul laporan aktif.',
                ringkasan_title: 'Ringkasan Realisasi & Pengadaan',
                table_title: 'Rincian Data Laporan',
                filters: {
                    tahun: false,
                    bulan: false,
                    unit: 'none',
                    status_label: null,
                    status_options: [],
                    has_role_filter: false,
                },
                cards: [],
                columns: ['No.', 'Referensi', 'Uraian', 'Tanggal', 'Nilai', 'Status'],
                rows: [],
            };
        },

        get currentFiltersConfig() {
            return this.currentView.filters || {
                tahun: false,
                bulan: false,
                unit: 'none',
                status_label: null,
                status_options: [],
                has_role_filter: false,
            };
        },

        get laporanCards() {
            return Array.isArray(this.currentView.cards) ? this.currentView.cards : [];
        },

        get ringkasanTitle() {
            return this.currentView.ringkasan_title || 'Ringkasan Realisasi & Pengadaan';
        },

        get tableTitle() {
            return this.currentView.table_title || 'Rincian Data Laporan';
        },

        get tableColumns() {
            return Array.isArray(this.currentView.columns) ? this.currentView.columns : [];
        },

        get rawLaporanRows() {
            return Array.isArray(this.currentView.rows) ? this.currentView.rows : [];
        },

        switchTab(tab) {
            this.activeTab = tab;
            this.syncUrl();
        },

        /**
         * Mengganti sub-modul laporan aktif sesuai tab izin RBAC sambil memvalidasi kompatibilitas filter status.
         *
         * Tujuan: mereset `laporanFilterStatus` dan memuat ulang dari server hanya bila status
         * filter modul sebelumnya tidak terdapat dalam opsi status modul yang baru dipilih.
         * Parameter: `{string} moduleKey` - Key modul laporan target.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@click="switchModule('anggaran_mak')"`
         */
        switchModule(moduleKey) {
            const exists = this.moduleTabs.some(t => t.key === moduleKey);
            if (!exists || this.selectedModule === moduleKey) {
                return;
            }

            this.selectedModule = moduleKey;
            this.laporanPage = 1;

            const opts = this.currentFiltersConfig.status_options || [];
            const validStatus = this.laporanFilterStatus !== ''
                && opts.some(o => String(o.value) === String(this.laporanFilterStatus));

            // reset filter status bila tidak kompatibel di modul tujuan supaya hasil tabel tidak kosong keliru.
            let shouldRefetch = false;
            if (this.laporanFilterStatus !== '' && !validStatus) {
                this.laporanFilterStatus = '';
                shouldRefetch = true;
            }

            this.syncUrl();
            if (shouldRefetch) {
                this.refreshLaporanFromServer();
            }
        },

        onQueryFilterChange() {
            this.laporanPage = 1;
            this.syncUrl();
            this.refreshLaporanFromServer();
        },

        onSearchInput() {
            this.laporanPage = 1;
            this.syncUrl();
            if (this.serverFilteredQ && !this.laporanSearch.toLowerCase().includes(this.serverFilteredQ.toLowerCase())) {
                this.refreshLaporanFromServer();
            }
        },

        buildLaporanQueryParams(includeSearch = true, includeLaporanOnly = false) {
            return buildLaporanQueryParams(this, includeSearch, includeLaporanOnly);
        },

        refreshLaporanFromServer() {
            return refreshLaporanFromServer(this);
        },

        downloadLaporan() {
            triggerDownloadLaporan(this);
        },

        syncUrl() {
            syncLaporanUrl(this);
        },

        resetRiwayatFilter() {
            this.riwayatSearch = '';
            this.riwayatFilterAktivitas = '';
            this.riwayatFilterWaktu = '';
            this.riwayatFilterStatus = '';
            this.riwayatPage = 1;
            this.syncUrl();
        },

        resetLaporanFilter() {
            this.laporanSearch = '';
            this.laporanFilterTahun = this.defaultYear;
            this.laporanFilterBulan = '';
            if (this.currentFiltersConfig.unit !== 'locked_own') {
                this.laporanFilterUnit = '';
            }
            this.laporanFilterStatus = '';
            this.laporanFilterRole = '';
            this.laporanPage = 1;
            this.syncUrl();
            this.refreshLaporanFromServer();
        },

        resetAllFilters() {
            this.resetRiwayatFilter();
            this.resetLaporanFilter();
        },

        statusBadgeClass(val) {
            return statusBadgeClass(val);
        },

        get filteredRiwayat() {
            return filterRiwayatItems(this.rawRiwayat, {
                search: this.riwayatSearch,
                aktivitas: this.riwayatFilterAktivitas,
                status: this.riwayatFilterStatus,
                waktu: this.riwayatFilterWaktu,
                tahun: this.laporanFilterTahun,
            });
        },

        get totalRiwayatPages() {
            return Math.max(1, Math.ceil(this.filteredRiwayat.length / this.riwayatPerPage));
        },

        get paginatedRiwayat() {
            return paginateSlice(this.filteredRiwayat, this.riwayatPage, this.riwayatPerPage);
        },

        get riwayatStartIndex() {
            if (this.filteredRiwayat.length === 0) return 0;
            return (this.riwayatPage - 1) * this.riwayatPerPage + 1;
        },

        get riwayatEndIndex() {
            return Math.min(this.riwayatPage * this.riwayatPerPage, this.filteredRiwayat.length);
        },

        get filteredLaporan() {
            return filterLaporanRows(this.rawLaporanRows, this.laporanSearch);
        },

        get totalLaporanPages() {
            return Math.max(1, Math.ceil(this.filteredLaporan.length / this.laporanPerPage));
        },

        get paginatedLaporan() {
            return paginateSlice(this.filteredLaporan, this.laporanPage, this.laporanPerPage);
        },

        get laporanStartIndex() {
            if (this.filteredLaporan.length === 0) return 0;
            return (this.laporanPage - 1) * this.laporanPerPage + 1;
        },

        get laporanEndIndex() {
            return Math.min(this.laporanPage * this.laporanPerPage, this.filteredLaporan.length);
        },
    };

    if (config && typeof config === 'object') {
        applyLaporanConfig(state, config);
    }

    return state;
}
