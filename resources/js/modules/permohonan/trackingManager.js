/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Komponen inti Alpine `trackingManager` untuk antarmuka split-view pelacakan
 *             permohonan pengadaan yang menggabungkan filter, izin aksi, timeline, dan modal berkas.
 */

import { parseJsonDataset } from '../shared/app.js';
import {
    canCancelOwnItem,
    canPerencanaanAct,
    canPpkAwalAct,
    canRegisterPaketAct,
    canReviseItem,
    canWadir2Act,
    filterPermohonanItems,
} from './trackingPermissionsAndFilters.js';
import {
    TAHAPAN_LIST,
    badgeClass,
    buildDetailUrl,
    buildPdfUrl,
    computeStepPercent,
    formatFileSize,
    generateTimeline,
    getStepNumber,
    normalizePermohonanItem,
    revisiNoteLabel,
    statusMeta,
    timelineDot,
    timelineIcon,
} from './trackingStepAndTimeline.js';
import {
    appendRevisiFiles,
    dispatchItemPdfPreview,
    dispatchLampiranPreview,
    openCreatePermohonanModal,
    openRevisiPermohonanModal,
    previewLocalCreateFile,
    previewRevisiExistingFile,
    processIncomingCreateFiles,
    syncCreateFileInput,
    syncRevisiFileInput,
} from './trackingUploadModals.js';

/**
 * Mengelola seluruh state split-view, penyaringan, timeline, dan modal pada halaman pelacakan permohonan.
 *
 * Tujuan: menyatukan pengelolaan berkas pengajuan dan pratinjau alur 8 siklus dalam satu
 * komponen Alpine agar perpindahan antar surat berjalan instan di sisi klien tanpa reload halaman.
 * Parameter: `{Array<Object>|null} [initialItems=null]` - Daftar awal item permohonan (opsional jika lewat `data-items`).
 * Nilai kembali: Objek state, getter reaktif, dan handler modal pelacakan untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="trackingManager()" data-items="{{ Js::from($items) }}">`
 */
export function trackingManager(initialItems = null) {
    const isArray = Array.isArray(initialItems);
    const itemsList = isArray ? initialItems : [];

    return {
        viewMode: 'split', // 'split' | 'fullscreen'
        selectedItem: null,
        revisiTarget: null,
        hapusTarget: null,
        currentUserId: 0,
        canViewAll: false,
        searchQuery: '',
        filterStatus: isArray ? 'Semua' : '',
        filterJenis: 'Semua',
        filterTanggal: '',
        items: itemsList,

        get filteredList() {
            return filterPermohonanItems(this.items, {
                searchQuery: this.searchQuery,
                filterStatus: this.filterStatus,
                filterJenis: this.filterJenis,
                filterTanggal: this.filterTanggal,
            });
        },

        resetFilters() {
            this.searchQuery = '';
            this.filterStatus = 'Semua';
            this.filterJenis = 'Semua';
            this.filterTanggal = '';
        },

        getStatusBadgeClass(statusRaw) {
            return this.statusMeta(statusRaw);
        },

        showPreviewModal: false,
        showModalDoc: false,
        activePreviewPage: 1,
        previewDocData: {
            isRevision: false,
            nomor: '',
            title: 'Surat Permohonan Pengadaan.pdf',
            note: '',
            pages: 2,
            size: '245 KB',
            unit: 'Jurusan Teknik Informatika dan Komputer',
            judul: 'Pengadaan Laptop untuk Laboratorium TI',
            tujuan: 'Mendukung praktikum dan proses belajar mengajar mahasiswa',
            nominal: 150000000,
            nominalFormatted: 'Rp 150.000.000',
            pemohon: 'Unit Pengusul',
            tanggal: '16 Januari 2026',
            url: '#',
            downloadUrl: '#',
            target: null,
        },

        createFiles: [],
        createNominal: '',
        isDraggingCreate: false,
        createFileError: '',
        maxCreateFiles: 5,
        maxCreateTotalSizeMB: 15,

        revisiExistingFiles: [],
        revisiNewFiles: [],
        revisiNominal: '',
        isDraggingRevisi: false,

        hapusPassword: '',
        showHapusPassword: false,

        tahapanList: TAHAPAN_LIST,

        init() {
            const dataset = this.$el?.dataset || {};
            if (!initialItems && dataset.items) {
                const parsed = parseJsonDataset(this.$el, 'items', []);
                if (Array.isArray(parsed)) {
                    this.items = parsed;
                }
            }

            if (dataset.currentUserId !== undefined) {
                this.currentUserId = Number(dataset.currentUserId || 0) || 0;
            }
            if (dataset.canViewAll !== undefined) {
                this.canViewAll = dataset.canViewAll === 'true' || dataset.canViewAll === '1';
            }

            // memulihkan nilai input filter server-side ke state Alpine agar ketikan pencarian & tanggal tidak terhapus saat hydrate.
            const urlParams = new URLSearchParams(window.location.search);
            const initialQ = dataset.initialQ ?? urlParams.get('q') ?? urlParams.get('keyword') ?? '';
            if (initialQ !== '') {
                this.searchQuery = initialQ;
            }

            const initialStatus = dataset.initialStatus ?? urlParams.get('status') ?? dataset.defaultStatus ?? '';
            if (initialStatus !== '') {
                this.filterStatus = initialStatus;
            }

            const initialJenis = dataset.initialJenis ?? urlParams.get('jenis') ?? urlParams.get('type') ?? 'Semua';
            if (initialJenis !== '') {
                this.filterJenis = initialJenis;
            }

            const initialTanggal = dataset.initialTanggal ?? urlParams.get('tanggal') ?? '';
            if (initialTanggal !== '') {
                this.filterTanggal = initialTanggal;
            }

            const selectedParam = urlParams.get('selected');
            if (selectedParam) {
                const found = this.items.find(i => (i.nomor_surat || i.nomor || String(i.id)) === selectedParam);
                if (found) {
                    this.selectItem(found);
                }
            }
        },

        canReviseItem(item) {
            return canReviseItem(item, this.currentUserId, this.canViewAll);
        },

        canCancelOwnItem(item) {
            return canCancelOwnItem(item, this.currentUserId);
        },

        canPerencanaanAct(item) {
            return canPerencanaanAct(item);
        },

        canWadir2Act(item) {
            return canWadir2Act(item);
        },

        canPpkAwalAct(item) {
            return canPpkAwalAct(item, this.currentUserId);
        },

        canRegisterPaketAct(item) {
            return canRegisterPaketAct(item);
        },

        detailUrl(item) {
            return buildDetailUrl(item);
        },

        formatFileSize(bytes) {
            return formatFileSize(bytes);
        },

        getStepNumber(statusRaw) {
            return getStepNumber(statusRaw);
        },

        selectItem(item) {
            if (!item) {
                this.selectedItem = null;
                return;
            }
            this.selectedItem = normalizePermohonanItem(item);
        },

        stepPercent() {
            return computeStepPercent(this.selectedItem);
        },

        detailStepPercent() {
            return this.stepPercent();
        },

        statusMeta(raw) {
            return statusMeta(raw);
        },

        timelineDot(type) {
            return timelineDot(type);
        },

        timelineIcon(type) {
            return timelineIcon(type);
        },

        badgeClass(type) {
            return badgeClass(type);
        },

        generateTimeline(item) {
            return generateTimeline(item);
        },

        pdfUrl(item) {
            return buildPdfUrl(item);
        },

        openPreview(item) {
            dispatchItemPdfPreview(item || this.selectedItem);
        },

        openDocPreview(doc) {
            dispatchLampiranPreview(doc);
        },

        closePreview() {
            window.dispatchEvent(new CustomEvent('close-preview-doc'));
        },

        triggerRevisiFromPreview() {
            const target = this.selectedItem;
            this.closePreview();
            this.openRevisiModal(target);
        },

        openModalCreate() {
            this.openCreateModal();
        },

        openCreateModal() {
            openCreatePermohonanModal(this);
        },

        handleCreateFilesDrop(event) {
            const files = event.dataTransfer?.files;
            if (files && files.length > 0) {
                this.processIncomingCreateFiles(files);
            }
        },

        onCreateFilesChange(event) {
            if (event.target.files && event.target.files.length > 0) {
                this.processIncomingCreateFiles(event.target.files);
            }
        },

        processIncomingCreateFiles(incomingList) {
            processIncomingCreateFiles(this, incomingList);
        },

        syncCreateFileInput() {
            syncCreateFileInput(this);
        },

        removeCreateFile(index) {
            this.createFiles.splice(index, 1);
            this.createFileError = '';
            this.syncCreateFileInput();
        },

        previewLocalCreateFile(fileItem) {
            previewLocalCreateFile(fileItem);
        },

        revisiNoteLabel(item) {
            return revisiNoteLabel(item);
        },

        openRevisiModal(item) {
            openRevisiPermohonanModal(this, item || this.selectedItem);
        },

        removeExistingRevisiFile(index) {
            this.revisiExistingFiles.splice(index, 1);
        },

        handleRevisiFilesDrop(event) {
            const files = event.dataTransfer?.files;
            if (files && files.length > 0) {
                this.appendRevisiFiles(files);
            }
        },

        onRevisiFilesChange(event) {
            if (event.target.files && event.target.files.length > 0) {
                this.appendRevisiFiles(event.target.files);
            }
        },

        appendRevisiFiles(fileList) {
            appendRevisiFiles(this, fileList);
        },

        syncRevisiFileInput() {
            syncRevisiFileInput(this);
        },

        removeRevisiNewFile(index) {
            this.revisiNewFiles.splice(index, 1);
            this.syncRevisiFileInput();
        },

        previewRevisiExistingFile(fileItem) {
            previewRevisiExistingFile(this, fileItem);
        },

        openHapusModal(item) {
            this.hapusTarget = item || this.selectedItem;
            this.hapusPassword = '';
            this.showHapusPassword = false;
            window.dispatchEvent(new CustomEvent('open-modal', { detail: 'modal-delete-permohonan' }));
        },

        toggleHapusPassword() {
            this.showHapusPassword = !this.showHapusPassword;
        },
    };
}
