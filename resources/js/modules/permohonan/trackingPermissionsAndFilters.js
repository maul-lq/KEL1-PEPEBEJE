/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Berisi penyaringan daftar permohonan di klien beserta aturan kelayakan tombol aksi
 *             RBAC (revisi, batalkan usulan, alokasi MAK, putusan Wadir II, persetujuan PPK awal,
 *             dan pembuatan paket pengadaan).
 */

/**
 * Menyaring daftar permohonan di panel kiri berdasarkan pencarian, status, jenis, dan tanggal.
 *
 * Tujuan: menjaga konsistensi pengelompokan status pra/pasca-MAK dengan logika query server-side.
 * Parameter: `{Array<Object>} items`, `{Object} criteria` (`searchQuery`, `filterStatus`, `filterJenis`, `filterTanggal`).
 * Nilai kembali: `{Array<Object>}` Koleksi item permohonan yang lolos saringan.
 * Contoh pemanggilan: `filterPermohonanItems(this.items, { searchQuery, filterStatus, filterJenis, filterTanggal });`
 */
export function filterPermohonanItems(items, { searchQuery, filterStatus, filterJenis, filterTanggal }) {
    return (items || []).filter(item => {
        if (searchQuery && searchQuery.trim() !== '') {
            const q = searchQuery.toLowerCase().trim();
            const no = String(item.nomor_surat || item.nomor || '').toLowerCase();
            const judul = String(item.judul || item.perihal || item.judul_pengadaan || '').toLowerCase();
            const pemohon = String(item.pemohon || '').toLowerCase();
            if (!no.includes(q) && !judul.includes(q) && !pemohon.includes(q)) {
                return false;
            }
        }

        if (filterStatus && filterStatus !== 'Semua') {
            const s = String(item.statusRaw || item.status_permohonan || item.status || '').toLowerCase();
            const f = String(filterStatus).toLowerCase();
            const hasMak = Boolean(item.has_mak || item.kode_mak);
            if (f === 'diajukan') {
                const isPreMak = ['diajukan', 'draft'].includes(s)
                    || (['menunggu_bidang_2', 'cek_mak_perencanaan'].includes(s) && !hasMak);
                if (!isPreMak) return false;
            } else if (f === 'reviu_paralel') {
                const isInProcess = ['reviu_paralel', 'menunggu_acc_wadir_ppk', 'pending_anggaran', 'hold'].includes(s)
                    || (['menunggu_bidang_2', 'cek_mak_perencanaan'].includes(s) && hasMak);
                if (!isInProcess) return false;
            } else if (f === 'disetujui') {
                if (!['disetujui', 'diproses_ppbj', 'paket_terdaftar', 'disetujui_wadir2_dan_ppk', 'disetujui_ppk_siap_belanja_pp'].includes(s)) return false;
            } else if (f === 'perlu_revisi' || f === 'revisi') {
                if (!['perlu_revisi', 'revisi'].includes(s)) return false;
            } else if (f === 'selesai') {
                if (!['selesai', 'sp2d_lunas', 'cair'].includes(s)) return false;
            } else if (s !== f) {
                return false;
            }
        }

        if (filterJenis && filterJenis !== 'Semua') {
            const j = String(item.jenis || item.jenis_pengadaan || '').toLowerCase();
            if (!j.includes(String(filterJenis).toLowerCase())) {
                return false;
            }
        }

        if (filterTanggal) {
            const t = String(item.tanggal_pengajuan || item.tanggal || '');
            if (!t.startsWith(filterTanggal)) {
                return false;
            }
        }

        return true;
    });
}

/**
 * Menentukan apakah tombol revisi boleh tampil untuk item terpilih berdasarkan kepemilikan & status perlu revisi.
 *
 * Parameter: `{Object|null} item`, `{number} currentUserId`, `{boolean} canViewAll`.
 * Nilai kembali: `{boolean}` True jika item berstatus perlu revisi dan dimiliki pengguna atau punya `view_all`.
 * Contoh pemanggilan: `canReviseItem(selectedItem, this.currentUserId, this.canViewAll);`
 */
export function canReviseItem(item, currentUserId, canViewAll) {
    if (!item) return false;
    const st = String(item.statusRaw || item.status_permohonan || item.status || '').toLowerCase().trim();
    if (!['revisi', 'perlu_revisi'].includes(st)) return false;
    return canViewAll || (currentUserId > 0 && Number(item.id_user || 0) === currentUserId);
}

/**
 * Menentukan apakah pemilik berhak menghapus permohonannya sendiri pada status Diajukan (pra-MAK) atau Selesai.
 *
 * Parameter: `{Object|null} item`, `{number} currentUserId`.
 * Nilai kembali: `{boolean}` True jika item milik pengguna aktif dan belum ditetapkan pos anggarannya atau sudah selesai.
 * Contoh pemanggilan: `canCancelOwnItem(selectedItem, this.currentUserId);`
 */
export function canCancelOwnItem(item, currentUserId) {
    if (!item || currentUserId <= 0 || Number(item.id_user || 0) !== currentUserId) {
        return false;
    }
    if (typeof item.can_cancel_own === 'boolean') {
        return item.can_cancel_own;
    }
    const st = String(item.statusRaw || item.status_permohonan || item.status || '').toLowerCase().trim();
    if (['selesai', 'sp2d_lunas', 'cair'].includes(st)) {
        return true;
    }
    const hasMak = Boolean(item.has_mak || item.kode_mak);
    return ['diajukan', 'draft'].includes(st) && !hasMak;
}

/**
 * Menentukan apakah pemegang izin `anggaran.mak_alokasi` masih dapat memilih pos anggaran pada surat ini.
 *
 * Parameter: `{Object|null} item` - Data permohonan pengadaan aktif.
 * Nilai kembali: `{boolean}` True hanya saat pos anggaran belum ditetapkan atau dikembalikan melalui revisi/tahan anggaran.
 * Contoh pemanggilan: `canPerencanaanAct(selectedItem);`
 */
export function canPerencanaanAct(item) {
    if (!item) return false;
    if (typeof item.can_alokasi_mak === 'boolean') {
        return item.can_alokasi_mak;
    }
    const st = String(item.status_permohonan || item.status || item.statusRaw || '').toLowerCase().trim();
    if (['diajukan', 'draft', 'menunggu_bidang_2', 'cek_mak_perencanaan', 'pending_anggaran', 'hold'].includes(st)) {
        return true;
    }
    return st === 'reviu_paralel' && !item.kode_mak;
}

/**
 * Menentukan apakah pemegang izin `verifikasi.wadir_2_decide` masih dapat memberi putusan pada surat ini.
 *
 * Parameter: `{Object|null} item` - Data permohonan pengadaan aktif.
 * Nilai kembali: `{boolean}` True hanya saat surat di antrean persetujuan paralel dan Wadir II belum menyetujui.
 * Contoh pemanggilan: `canWadir2Act(selectedItem);`
 */
export function canWadir2Act(item) {
    if (!item) return false;
    if (typeof item.can_decide_wadir2 === 'boolean') {
        return item.can_decide_wadir2;
    }
    const st = String(item.status_permohonan || item.status || item.statusRaw || '').toLowerCase().trim();
    if (!['menunggu_acc_wadir_ppk', 'reviu_paralel'].includes(st)) {
        return false;
    }
    // membaca relasi verifikasi_paralel mentah apabila item berasal dari inisialisasi query ?selected=.
    let statusWadir = item.status_wadir;
    if (statusWadir === undefined && Array.isArray(item.verifikasi_paralel)) {
        const row = item.verifikasi_paralel.find((v) => v.role_verifikator === 'wadir_2');
        statusWadir = row ? row.status_keputusan : '';
    }
    return String(statusWadir || '').toLowerCase() !== 'disetujui';
}

/**
 * Menentukan apakah pemegang izin `verifikasi.ppk_approve` masih dapat memberi persetujuan awal pada surat ini.
 *
 * Parameter: `{Object|null} item`, `{number} currentUserId`.
 * Nilai kembali: `{boolean}` True hanya bila PPK ditugaskan, status masih di persetujuan awal, dan PPK belum menyetujui.
 * Contoh pemanggilan: `canPpkAwalAct(selectedItem, this.currentUserId);`
 */
export function canPpkAwalAct(item, currentUserId) {
    if (!item || !item.id_user_ppk_awal || currentUserId <= 0) return false;
    if (Number(item.id_user_ppk_awal) !== currentUserId) return false;
    if (typeof item.can_decide_ppk_awal === 'boolean') {
        return item.can_decide_ppk_awal;
    }
    const st = String(item.status_permohonan || item.status || item.statusRaw || '').toLowerCase().trim();
    if (!['menunggu_acc_wadir_ppk', 'reviu_paralel'].includes(st)) {
        return false;
    }
    let statusPpk = item.status_ppk;
    if (statusPpk === undefined && Array.isArray(item.verifikasi_paralel)) {
        const row = item.verifikasi_paralel.find((v) => v.role_verifikator === 'ppk');
        statusPpk = row ? row.status_keputusan : '';
    }
    return String(statusPpk || '').toLowerCase() !== 'disetujui';
}

/**
 * Menentukan apakah surat sudah disetujui penuh dan siap dibuatkan paket pengadaan oleh pemegang `paket.create`.
 *
 * Parameter: `{Object|null} item` - Data permohonan pengadaan aktif.
 * Nilai kembali: `{boolean}` True bila surat berstatus disetujui/diproses_ppbj dan belum memiliki paket.
 * Contoh pemanggilan: `canRegisterPaketAct(selectedItem);`
 */
export function canRegisterPaketAct(item) {
    if (!item) return false;
    if (typeof item.can_register_paket === 'boolean') {
        return item.can_register_paket;
    }
    if (Array.isArray(item.paket_pengadaan) && item.paket_pengadaan.length > 0) {
        return false;
    }
    const st = String(item.status_permohonan || item.status || item.statusRaw || '').toLowerCase().trim();
    return ['disetujui', 'diproses_ppbj'].includes(st);
}
