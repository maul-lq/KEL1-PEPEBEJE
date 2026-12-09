/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyediakan pemetaan status permohonan ke stepper 8 siklus PBJ, generator
 *             timeline riwayat kronologis/revisi, gaya lencana status, dan URL berkas/detail.
 */

/**
 * Daftar kanonik delapan nama tahapan siklus pengadaan SIM-PBJ.
 *
 * @type {Array<string>}
 */
export const TAHAPAN_LIST = [
    'Pengajuan',
    'Pemeriksaan & Persetujuan Awal',
    'Pembuatan Paket Pengadaan',
    'Reviu & Persetujuan Paket',
    'Kontrak & Pembelian',
    'Penerimaan Barang/Jasa',
    'Pembayaran & Pencairan',
    'Selesai',
];

/**
 * Memformat ukuran file byte menjadi representasi mudah baca (Bytes, KB, MB, GB).
 *
 * Tujuan: memberi informasi ukuran file secara ringkas pada kartu lampiran modal pengajuan/revisi.
 * Parameter: `{number} bytes` - Jumlah byte ukuran berkas.
 * Nilai kembali: `{string}` Teks ukuran berkas terformat.
 * Contoh pemanggilan: `formatFileSize(file.size);`
 */
export function formatFileSize(bytes) {
    if (!bytes || bytes === 0) return '0 KB';
    const k = 1024;
    const sizes = ['Bytes', 'KB', 'MB', 'GB'];
    const i = Math.floor(Math.log(bytes) / Math.log(k));
    return parseFloat((bytes / Math.pow(k, i)).toFixed(1)) + ' ' + sizes[i];
}

/**
 * Merakit URL halaman detail permohonan secara aman tanpa merusak pemisah `/` pada nomor surat.
 *
 * Parameter: `{Object|null} item` - Data permohonan pengadaan target.
 * Nilai kembali: `{string}` URL rute detail permohonan yang aman di-encode per segmen.
 * Contoh pemanggilan: `buildDetailUrl(selectedItem);`
 */
export function buildDetailUrl(item) {
    if (!item) return '#';
    const nomor = String(item.nomor_surat || item.nomor || item.id || '');
    if (!nomor) return '#';
    return '/permohonan/' + nomor.split('/').map(seg => encodeURIComponent(seg)).join('/');
}

/**
 * Membentuk URL pratinjau dokumen PDF surat permohonan melalui rute `/dokumen-pdf/permohonan/{id}`.
 *
 * Tujuan: mengembalikan tanda slash asli (`%2F` -> `/`) setelah `encodeURIComponent` agar
 * nomor surat dinas PNJ yang mengandung slash tetap cocok dengan parameter wildcard rute Laravel.
 * Parameter: `{Object|null} item` - Objek berkas permohonan sumber nomor surat.
 * Nilai kembali: `{string}` URL relatif menuju dokumen PDF atau `#` jika item kosong.
 * Contoh pemanggilan: `buildPdfUrl(selectedItem);`
 */
export function buildPdfUrl(item) {
    if (!item) return '#';
    // Nomor surat memakai '/', sehingga %2F kembalikan ke '/' untuk wildcard route Laravel.
    const id = encodeURIComponent(item.nomor_surat || item.nomor || item.id).replace(/%2F/gi, '/');
    return '/dokumen-pdf/permohonan/' + id;
}

/**
 * Memetakan status mentah permohonan/paket dari database menjadi nomor langkah 1..8 pada siklus PBJ.
 *
 * Tujuan: menyatukan variasi status historis dan paralel ke 8 tonggak siklus baku agar
 * progress stepper serta timeline konsisten terbaca oleh pengusul maupun pimpinan.
 * Parameter: `{string} statusRaw` - Kode status aktif permohonan atau paket.
 * Nilai kembali: `{number}` Nomor tahap integer antara 1 sampai 8.
 * Contoh pemanggilan: `const step = getStepNumber(item.status_permohonan);`
 */
export function getStepNumber(statusRaw) {
    const s = String(statusRaw || '').toLowerCase().trim();
    if (['diajukan', 'draft', 'pending'].includes(s)) return 1;
    if (['reviu_paralel', 'verifikasi', 'telaah', 'pending_anggaran', 'hold', 'perlu_revisi', 'revisi', 'ditolak', 'menunggu_bidang_2', 'cek_mak_perencanaan', 'menunggu_acc_wadir_ppk'].includes(s)) return 2;
    if (['penyusunan_dokumen', 'anggaran', 'disetujui', 'diproses_ppbj', 'paket_terdaftar', 'disetujui_wadir2_dan_ppk', 'terdaftar'].includes(s)) return 3;
    if (['persetujuan_2', 'review_direktur', 'reviu_dokumen', 'reviu_dokumen_disetujui', 'menunggu_approval_ppk', 'menunggu_reviu_pp', 'menunggu_reviu_ppk', 'perlu_perbaikan'].includes(s)) return 4;
    if (['pembelian', 'surat_pesanan', 'kontrak', 'spk_terbit', 'belanja_langsung', 'belanja_langsung_selesai', 'surat_pesanan_terbit', 'surat_kontrak_terbit', 'disetujui_ppk_siap_belanja_pp', 'siap_upload_dokumen_ppbj'].includes(s)) return 5;
    if (['penerimaan', 'penerimaan_pending', 'penerimaan_tidak_sesuai', 'bapp', 'bast', 'pengingat_h2', 'pengiriman', 'pemeriksaan_fisik', 'proses_penerimaan'].includes(s)) return 6;
    if (['pembayaran', 'spm', 'sp2d', 'bast_terbit', 'penerimaan_selesai', 'pengajuan_pembayaran', 'reviu_memo', 'perintah_bayar', 'spp_terbit', 'menunggu_pembayaran', 'menunggu_memo'].includes(s)) return 7;
    if (['selesai', 'sp2d_lunas', 'lunas', 'cair', 'pencairan'].includes(s)) return 8;
    return 1;
}

/**
 * Menghitung persentase posisi garis progres aktif pada stepper 8 siklus pengadaan.
 *
 * Tujuan: membagi langkah berjalan `(step - 1) / 7 * 100` dengan rentang aman 0..100%
 * karena 8 titik node membentuk 7 segmen penghubung di antara tahap 1 dan tahap 8.
 * Parameter: `{Object|null} selectedItem` - Item permohonan terpilih.
 * Nilai kembali: `{number}` Persentase lebar progres antara 0 dan 100.
 * Contoh pemanggilan: `computeStepPercent(this.selectedItem);`
 */
export function computeStepPercent(selectedItem) {
    if (!selectedItem) return 0;
    const step = selectedItem.currentTahap || 1;
    // Tujuh segmen berada di antara delapan node tahap sehingga pembaginya 7, bukan 8.
    return Math.max(0, Math.min(100, ((step - 1) / 7) * 100));
}

/**
 * Menormalkan struktur objek permohonan yang dipilih ke atribut tampilan panel detail.
 *
 * Parameter: `{Object} item` - Objek berkas permohonan mentah.
 * Nilai kembali: `{Object}` Salinan objek yang sudah dilengkapi atribut tampilan terstandar.
 * Contoh pemanggilan: `this.selectedItem = normalizePermohonanItem(item);`
 */
export function normalizePermohonanItem(item) {
    const rawDbStatus = String(item.status_permohonan || item.status || item.statusRaw || 'diajukan').toLowerCase().trim();
    const hasMak = Boolean(item.has_mak || item.kode_mak);
    const status = (!hasMak && ['cek_mak_perencanaan', 'menunggu_bidang_2'].includes(rawDbStatus))
        ? 'diajukan'
        : (item.statusRaw || item.status_permohonan || item.status || 'diajukan');
    const determinedTahap = item.currentTahap || item.current_tahap || getStepNumber(status);

    return Object.assign({}, item, {
        id: item.id,
        nomor: item.nomor_surat || item.nomor,
        nomor_surat: item.nomor_surat || item.nomor,
        judul: item.perihal || item.judul_pengadaan || item.judul,
        perihal: item.perihal || item.judul_pengadaan || item.judul,
        tujuan_pengadaan_ringkas: item.tujuan_pengadaan_ringkas || item.perihal || item.judul_pengadaan,
        statusRaw: status,
        pemohon: item.pemohon || (item.unit ? item.unit.nama_unit : (item.kode_unit || 'Unit Pengusul')),
        tanggal: item.tanggal || (item.tanggal_pengajuan ? String(item.tanggal_pengajuan).substring(0, 10) : '-'),
        currentTahap: determinedTahap,
        current_tahap: determinedTahap,
        fileName: item.fileName || (Array.isArray(item.dokumenList) && item.dokumenList[0]?.name ? item.dokumenList[0].name : 'Surat_Permohonan_Pengadaan.pdf'),
        id_user_ppk_awal: item.id_user_ppk_awal ?? null,
        revisi_ke: item.revisi_ke || 0,
        alasan_revisi: item.alasan_revisi || '',
    });
}

/**
 * Mengembalikan label manusia, warna lencana pill/circle, dan path SVG ikon status permohonan.
 *
 * Parameter: `{string} raw` - Kode status mentah permohonan.
 * Nilai kembali: `{Object}` Konfigurasi `{ label, circle, pill, icon }`.
 * Contoh pemanggilan: `statusMeta(selectedItem.statusRaw);`
 */
export function statusMeta(raw) {
    const key = String(raw || '').toLowerCase().trim().replace(/[\s-]+/g, '_');
    const tone = {
        sky:     { circle: 'bg-sky-100 text-sky-600',     pill: 'bg-sky-100 text-sky-700',     icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>' },
        amber:   { circle: 'bg-amber-100 text-amber-600', pill: 'bg-amber-100 text-amber-700', icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>' },
        emerald: { circle: 'bg-emerald-100 text-emerald-600', pill: 'bg-emerald-100 text-emerald-700', icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/>' },
        orange:  { circle: 'bg-orange-100 text-orange-600',   pill: 'bg-orange-100 text-orange-700',   icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>' },
        rose:    { circle: 'bg-rose-100 text-rose-600',       pill: 'bg-rose-100 text-rose-700',       icon: '<path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>' },
    };
    const map = {
        diajukan:                { label: 'Diajukan',                     t: 'sky' },
        menunggu_bidang_2:       { label: 'Usulan Masuk',                 t: 'amber' },
        cek_mak_perencanaan:     { label: 'Cek Anggaran Perencanaan',     t: 'amber' },
        menunggu_acc_wadir_ppk:  { label: 'Menunggu Persetujuan',         t: 'amber' },
        reviu_paralel:           { label: 'Pemeriksaan Paralel',          t: 'amber' },
        diproses_ppbj:           { label: 'Menunggu Unit Pengadaan',      t: 'amber' },
        paket_terdaftar:         { label: 'Paket Terdaftar',              t: 'amber' },
        diproses:                { label: 'Dalam Proses',                 t: 'amber' },
        disetujui:               { label: 'Disetujui',                    t: 'emerald' },
        selesai:                 { label: 'Selesai',                      t: 'emerald' },
        revisi:                  { label: 'Perlu Revisi',                 t: 'orange' },
        perlu_revisi:            { label: 'Perlu Revisi',                 t: 'orange' },
        ditolak:                 { label: 'Ditolak',                      t: 'rose' },
    };
    const m = map[key] || {
        label: key ? key.replace(/_/g, ' ').replace(/^\w/, c => c.toUpperCase()) : 'Diajukan',
        t: 'sky',
    };
    return Object.assign({ label: m.label }, tone[m.t]);
}

export function timelineDot(type) {
    return ({
        warning: 'bg-amber-500 text-white',
        danger:  'bg-rose-500 text-white',
        info:    'bg-[#0969da] text-white',
        success: 'bg-emerald-500 text-white',
        gray:    'bg-slate-400 text-white',
    })[type] || 'bg-[#0969da] text-white';
}

export function timelineIcon(type) {
    if (type === 'danger')  return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/>';
    if (type === 'warning') return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>';
    if (type === 'success') return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/>';
    return '<path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>';
}

export function badgeClass(type) {
    return ({
        warning: 'bg-amber-100 text-amber-700 border border-amber-200',
        danger:  'bg-rose-100 text-rose-700 border border-rose-200',
        info:    'bg-blue-100 text-[#0969da] border border-blue-200',
        success: 'bg-emerald-100 text-emerald-700 border border-emerald-200',
        gray:    'bg-slate-100 text-slate-700 border border-slate-200',
    })[type] || 'bg-slate-100 text-slate-700 border border-slate-200';
}

/**
 * Menyusun label sumber catatan revisi atau penolakan sesuai peran verifikator yang memberi keputusan.
 *
 * Parameter: `{Object|null} item` - Objek berkas target revisi.
 * Nilai kembali: `{string}` Teks awalan label catatan revisi.
 * Contoh pemanggilan: `revisiNoteLabel(revisiTarget);`
 */
export function revisiNoteLabel(item) {
    if (!item) return 'Catatan Verifikator: ';
    const wadir = String(item.status_wadir || '').toLowerCase();
    const ppk = String(item.status_ppk || '').toLowerCase();
    if (['ditolak', 'revisi', 'perlu_revisi'].includes(wadir)) {
        return 'Catatan Wakil Direktur II: ';
    }
    if (['ditolak', 'revisi', 'perlu_revisi'].includes(ppk)) {
        return 'Catatan PPK: ';
    }
    return 'Catatan Bagian Perencanaan: ';
}

/**
 * Menyusun daftar node timeline riwayat pengajuan berdasarkan mode revisi atau progres normal.
 *
 * Tujuan: menampilkan alur terbaru-ke-terlama yang langsung menyorot catatan revisi atau
 * tahap pencairan berjalan tanpa membuat pengusul menebak di posisi mana berkasnya tertahan.
 * Parameter: `{Object|null} item` - Berkas permohonan yang sedang dipilih di panel detail.
 * Nilai kembali: `{Array<Object>}` Array entri timeline siap render dengan warna dot dan lencana.
 * Contoh pemanggilan: `generateTimeline(selectedItem);`
 */
export function generateTimeline(item) {
    if (!item) return [];
    const list = [];
    const statusKey = String(item.statusRaw || item.status_permohonan || item.status || '').toLowerCase();
    const revNum = item.revisi_ke || 0;
    const tanggalStr = item.tanggal || '16 Jan 2026';
    const pengusulNama = item.user?.nama || item.user?.name || item.pemohon || 'Unit Pengusul';
    const judulStr = item.perihal || item.judul_pengadaan || item.judul || 'Pengadaan Barang/Jasa';

    const isRevisiState = ['ditolak', 'perlu_revisi', 'revisi'].includes(statusKey);

    if (isRevisiState) {
        const isDitolak = statusKey === 'ditolak';
        const statusWadir = String(item.status_wadir || '').toLowerCase();
        const statusPpk = String(item.status_ppk || '').toLowerCase();

        // menentukan aktor penolak/perevisi secara dinamis dari riwayat verifikasi paralel agar tidak salah menyebut peran.
        let decisionActor = 'Verifikator';
        if (['ditolak', 'revisi', 'perlu_revisi'].includes(statusWadir)) {
            decisionActor = 'Wakil Direktur II';
        } else if (['ditolak', 'revisi', 'perlu_revisi'].includes(statusPpk)) {
            decisionActor = 'PPK';
        } else if (item.kode_mak) {
            decisionActor = 'Bagian Perencanaan';
        }

        list.push({
            id: 1,
            time: tanggalStr,
            title: isDitolak ? 'Usulan permohonan ditolak' : 'Usulan memerlukan perbaikan dokumen',
            subtitle: item.alasan_revisi ? 'Catatan: ' + item.alasan_revisi : 'Periksa catatan perbaikan dari peninjau',
            badge: isDitolak ? 'Ditolak' : 'Perlu Revisi',
            badge_type: isDitolak ? 'danger' : 'warning',
            type: isDitolak ? 'danger' : 'warning',
            revisi: 'Revisi ' + revNum,
        });

        list.push({
            id: 2,
            time: tanggalStr + ' • 15:00',
            title: isDitolak
                ? decisionActor + ' menolak usulan pengajuan'
                : decisionActor + ' meminta revisi berkas pengajuan',
            subtitle: isDitolak ? 'Usulan tidak dilanjutkan' : 'Berkas dikembalikan ke pengusul untuk diperbaiki',
            badge: isDitolak ? 'Ditolak' : 'Perlu Revisi',
            badge_type: isDitolak ? 'danger' : 'warning',
            type: isDitolak ? 'danger' : 'warning',
            revisi: 'Revisi ' + revNum,
        });

        list.push({
            id: 3,
            time: tanggalStr + ' • 11:00',
            title: 'Bagian Perencanaan sedang memeriksa pos anggaran usulan',
            subtitle: 'Pemeriksaan kelengkapan berkas, pos anggaran, dan penetapan PPK',
            badge: 'Informasi',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });

        list.push({
            id: 4,
            time: tanggalStr + ' • 11:00',
            title: 'Form berhasil disampaikan',
            subtitle: 'Bagian Perencanaan berhasil menerima notifikasi pengajuan',
            badge: 'Sistem',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });

        list.push({
            id: 5,
            time: tanggalStr + ' • 11:00',
            title: pengusulNama + ' melakukan pengajuan',
            subtitle: 'Pengajuan ' + judulStr,
            badge: 'Informasi',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });

        return list;
    }

    const currentStep = Number(item.currentTahap || item.current_tahap || getStepNumber(statusKey));

    if (currentStep >= 8) {
        list.push({
            id: 8,
            time: tanggalStr + ' • 16:30',
            title: 'Pencairan dana Pembayaran oleh Bagian Keuangan',
            subtitle: 'Pengadaan telah selesai tuntas seluruh siklus',
            badge: 'Selesai',
            badge_type: 'success',
            type: 'success',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 7) {
        list.push({
            id: 7,
            time: tanggalStr + ' • 16:00',
            title: 'Bukti serah terima diterbitkan dan verifikasi tagihan oleh Keuangan',
            subtitle: 'Penerbitan bukti terima oleh Unit Perlengkapan',
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 6) {
        list.push({
            id: 6,
            time: tanggalStr + ' • 15:30',
            title: 'Pemeriksaan fisik barang dan serah terima oleh Perlengkapan',
            subtitle: 'Verifikasi fisik barang di lokasi pengiriman',
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 5) {
        list.push({
            id: 5,
            time: tanggalStr + ' • 15:15',
            title: 'Dokumen kontrak atau kwitansi resmi diterbitkan',
            subtitle: 'Penerbitan dokumen pembelian oleh Unit Pengadaan',
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 4) {
        list.push({
            id: 4,
            time: tanggalStr + ' • 15:10',
            title: 'Pemeriksaan berkas teknis dan perkiraan harga oleh Pejabat Pengadaan / PPK',
            subtitle: 'Evaluasi kesesuaian harga dan spesifikasi teknis',
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 3) {
        list.push({
            id: 3,
            time: tanggalStr + ' • 15:00',
            title: 'Pembuatan paket dan penentuan jalur pengadaan',
            subtitle: 'Pengajuan ' + judulStr,
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (['disetujui', 'selesai', 'diproses_ppbj', 'paket_terdaftar'].includes(statusKey) || currentStep >= 3) {
        list.push({
            id: 2,
            time: tanggalStr + ' • 15:00',
            title: 'Perencanaan, Wadir II, dan PPK menyetujui usulan',
            subtitle: 'Persetujuan lengkap; berkas diteruskan ke Unit Pengadaan',
            badge: 'Disetujui',
            badge_type: 'success',
            type: 'success',
            revisi: 'Revisi ' + revNum,
        });
    } else if (statusKey === 'menunggu_acc_wadir_ppk') {
        list.push({
            id: 202,
            time: tanggalStr + ' • 14:00',
            title: 'Cek anggaran selesai, menunggu persetujuan Wadir II & PPK',
            subtitle: 'Memo ketersediaan anggaran telah diterbitkan oleh Perencanaan',
            badge: 'Dalam Proses',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    if (currentStep >= 2) {
        list.push({
            id: 201,
            time: tanggalStr + ' • 11:00',
            title: 'Bagian Perencanaan sedang memeriksa usulan & pos anggaran',
            subtitle: 'Pemeriksaan kelengkapan berkas, ketersediaan anggaran, dan penetapan PPK',
            badge: 'Informasi',
            badge_type: 'info',
            type: 'info',
            revisi: 'Revisi ' + revNum,
        });
    }

    list.push({
        id: 101,
        time: tanggalStr + ' • 11:00',
        title: 'Form berhasil disampaikan',
        subtitle: 'Bagian Perencanaan berhasil menerima notifikasi pengajuan',
        badge: 'Sistem',
        badge_type: 'info',
        type: 'info',
        revisi: 'Revisi ' + revNum,
    });

    list.push({
        id: 100,
        time: tanggalStr + ' • 11:00',
        title: pengusulNama + ' melakukan pengajuan',
        subtitle: 'Pengajuan ' + judulStr,
        badge: 'Informasi',
        badge_type: 'info',
        type: 'info',
        revisi: 'Revisi ' + revNum,
    });

    return list;
}
