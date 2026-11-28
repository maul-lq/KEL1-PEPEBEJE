/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Mengelola interaksi empat modal di halaman tracking permohonan (pratinjau dokumen PDF,
 *             validasi & DataTransfer upload buat permohonan baru, kelola berkas modal revisi,
 *             serta dialog konfirmasi hapus/batal pengajuan).
 */

import { buildPdfUrl, formatFileSize } from './trackingStepAndTimeline.js';

/**
 * Memicu modal pratinjau dokumen PDF utama untuk item permohonan tertentu.
 *
 * Parameter: `{Object|null} target` - Berkas permohonan sumber dokumen PDF.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `dispatchItemPdfPreview(this.selectedItem);`
 */
export function dispatchItemPdfPreview(target) {
    if (!target) return;
    const url = buildPdfUrl(target);
    const title = target.fileName || (target.file_surat_permohonan ? String(target.file_surat_permohonan).split('/').pop() : 'Surat_Permohonan.pdf');
    window.dispatchEvent(new CustomEvent('open-preview-doc', {
        detail: {
            title: title,
            url: url,
            size: target.fileSize || 'PDF',
        },
    }));
}

/**
 * Memicu modal pratinjau untuk satu lampiran dokumen yang sudah tersimpan di server.
 *
 * Parameter: `{Object|null} doc` - Objek lampiran dokumen (`name`, `url`, `path`, `size`).
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `dispatchLampiranPreview(doc);`
 */
export function dispatchLampiranPreview(doc) {
    if (!doc) return;
    const docUrl = doc.url || (doc.path ? '/storage/' + doc.path : '#');
    window.dispatchEvent(new CustomEvent('open-preview-doc', {
        detail: {
            title: doc.name || 'Dokumen.pdf',
            url: docUrl,
            size: doc.size || 'PDF',
        },
    }));
}

/**
 * Membuka modal buat permohonan baru setelah membersihkan sisa file unggahan sebelumnya.
 *
 * Parameter: `{Object} state` - State komponen Alpine `trackingManager`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `openCreatePermohonanModal(this);`
 */
export function openCreatePermohonanModal(state) {
    state.createFiles = [];
    state.createNominal = '';
    state.createFileError = '';
    state.isDraggingCreate = false;
    const input = document.getElementById('input-file-create');
    if (input) input.value = '';
    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'modal-create-permohonan' }));
}

/**
 * Memvalidasi batch file unggahan baru (maksimal 5 file, total 15 MB) dan menyinkronkannya ke input.
 *
 * Parameter: `{Object} state` - State komponen tracking; `{FileList|Array<File>} incomingList`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `processIncomingCreateFiles(this, files);`
 */
export function processIncomingCreateFiles(state, incomingList) {
    state.createFileError = '';
    const incomingFiles = Array.from(incomingList);

    if (state.createFiles.length + incomingFiles.length > state.maxCreateFiles) {
        state.createFileError = `Maksimal hanya dapat mengunggah ${state.maxCreateFiles} berkas.`;
        return;
    }

    const currentTotalBytes = state.createFiles.reduce((acc, f) => acc + (f.size || 0), 0);
    const incomingTotalBytes = incomingFiles.reduce((acc, f) => acc + (f.size || 0), 0);
    const totalMB = (currentTotalBytes + incomingTotalBytes) / (1024 * 1024);

    if (totalMB > state.maxCreateTotalSizeMB) {
        state.createFileError = `Total ukuran seluruh berkas melebihi batas ${state.maxCreateTotalSizeMB} MB.`;
        return;
    }

    incomingFiles.forEach((file, idx) => {
        state.createFiles.push({
            id: Date.now() + '_' + idx + '_' + Math.random().toString(36).substring(2, 7),
            name: file.name,
            size: file.size,
            formattedSize: formatFileSize(file.size),
            file: file,
            pageCount: 2,
        });
    });

    syncCreateFileInput(state);
}

/**
 * Menyinkronkan daftar `createFiles` di memori Alpine ke input file DOM via `DataTransfer`.
 *
 * Parameter: `{Object} state` - State komponen tracking.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `syncCreateFileInput(this);`
 */
export function syncCreateFileInput(state) {
    const input = document.getElementById('input-file-create');
    if (input) {
        const dt = new DataTransfer();
        state.createFiles.forEach(f => {
            if (f.file) dt.items.add(f.file);
        });
        input.files = dt.files;
    }
}

/**
 * Membuka pratinjau lokal dokumen PDF yang dipilih di modal pengajuan baru melalui Blob URL.
 *
 * Parameter: `{Object|null} fileItem` - Item berkas terpilih di modal pengajuan baru.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `previewLocalCreateFile(fileItem);`
 */
export function previewLocalCreateFile(fileItem) {
    if (!fileItem) return;
    const ext = (fileItem.type || fileItem.name.split('.').pop() || '').toUpperCase();
    if (ext !== 'PDF') {
        return;
    }
    const blobUrl = fileItem.file ? URL.createObjectURL(fileItem.file) : (fileItem.url || '#');
    window.dispatchEvent(new CustomEvent('open-preview-doc', {
        detail: {
            title: fileItem.name,
            url: blobUrl,
            size: fileItem.formattedSize || 'PDF',
        },
    }));
}

/**
 * Membuka modal revisi permohonan sekaligus memuat daftar dokumen eksisting milik berkas target.
 *
 * Parameter: `{Object} state`, `{Object|null} target` - Item permohonan target revisi.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `openRevisiPermohonanModal(this, item || this.selectedItem);`
 */
export function openRevisiPermohonanModal(state, target) {
    state.revisiTarget = target;
    state.revisiNewFiles = [];
    state.revisiExistingFiles = [];
    state.isDraggingRevisi = false;
    const input = document.getElementById('input-file-revisi');
    if (input) input.value = '';

    if (state.revisiTarget) {
        if (Array.isArray(state.revisiTarget.dokumenList) && state.revisiTarget.dokumenList.length > 0) {
            state.revisiTarget.dokumenList.forEach((doc, idx) => {
                state.revisiExistingFiles.push({
                    id: 'existing_' + idx,
                    name: doc.name || 'Dokumen.pdf',
                    formattedSize: doc.size || 'PDF',
                    url: doc.url || '#',
                    pageCount: 2,
                    isExisting: true,
                });
            });
        } else {
            const fn = state.revisiTarget.fileName || 'Surat Permohonan Pengadaan.pdf';
            state.revisiExistingFiles.push({
                id: 'existing_1',
                name: fn,
                formattedSize: '245 KB',
                pageCount: 2,
                isExisting: true,
            });
            if (state.revisiTarget.file_kak) {
                state.revisiExistingFiles.push({
                    id: 'existing_kak',
                    name: String(state.revisiTarget.file_kak).split('/').pop(),
                    formattedSize: '410 KB',
                    pageCount: 3,
                    isExisting: true,
                });
            }
        }
        state.revisiNominal = state.revisiTarget.anggaran_diajukan || state.revisiTarget.estimasi_total_pagu || '';
    }
    window.dispatchEvent(new CustomEvent('open-modal', { detail: 'modal-revisi-permohonan' }));
}

/**
 * Menambahkan maksimal 5 file baru ke daftar lampiran revisi dan menyinkronkannya ke DOM input.
 *
 * Parameter: `{Object} state`, `{FileList|Array<File>} fileList`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `appendRevisiFiles(this, files);`
 */
export function appendRevisiFiles(state, fileList) {
    Array.from(fileList).forEach((file, idx) => {
        if (state.revisiNewFiles.length < 5) {
            state.revisiNewFiles.push({
                id: Date.now() + '_' + idx + '_' + Math.random().toString(36).substring(2, 7),
                name: file.name,
                size: file.size,
                formattedSize: formatFileSize(file.size),
                file: file,
                pageCount: 2,
            });
        }
    });
    syncRevisiFileInput(state);
}

/**
 * Menyinkronkan daftar `revisiNewFiles` ke elemen input file `#input-file-revisi`.
 *
 * Parameter: `{Object} state` - State komponen tracking.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `syncRevisiFileInput(this);`
 */
export function syncRevisiFileInput(state) {
    const input = document.getElementById('input-file-revisi');
    if (input) {
        const dt = new DataTransfer();
        state.revisiNewFiles.forEach(f => {
            if (f.file) dt.items.add(f.file);
        });
        input.files = dt.files;
    }
}

/**
 * Membuka modal pratinjau dokumen PDF lama pada dialog revisi permohonan.
 *
 * Parameter: `{Object} state`, `{Object|null} fileItem`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `previewRevisiExistingFile(this, ef);`
 */
export function previewRevisiExistingFile(state, fileItem) {
    if (!fileItem) return;
    const url = fileItem.url || (state.revisiTarget ? buildPdfUrl(state.revisiTarget) : '#');
    window.dispatchEvent(new CustomEvent('open-preview-doc', {
        detail: {
            title: fileItem.name || 'Dokumen.pdf',
            url: url,
            size: fileItem.formattedSize || 'PDF',
        },
    }));
}
