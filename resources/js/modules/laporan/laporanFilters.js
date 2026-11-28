/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Berisi fungsi penyaringan sisi klien untuk tab Riwayat Aktivitas dan tab Laporan,
 *             pemetaan kelas badge status Tailwind, serta utilitas pemotongan halaman paginasi.
 */

/**
 * Menentukan kelas warna badge status pada kolom terakhir tabel rincian laporan.
 *
 * Tujuan: memetakan kata kunci semantik status ke skema Tailwind konsisten (rose untuk
 * penolakan/kunci, amber untuk menunggu/revisi, emerald untuk tuntas/disetujui, blue untuk proses).
 * Parameter: `{string} val` - Teks status baris tabel.
 * Nilai kembali: `{string}` Daftar kelas utilitas Tailwind CSS untuk lencana status.
 * Contoh pemanggilan: `statusBadgeClass(row.col5);`
 */
export function statusBadgeClass(val) {
    const lower = (val || '').toLowerCase();
    if (['ditolak', 'batal', 'nonaktif', 'tidak sesuai', 'terkunci', 'gagal'].some(s => lower.includes(s))) {
        return 'bg-rose-50 text-rose-700 border border-rose-200';
    }
    if (['revisi', 'perlu perbaikan', 'kurang lengkap', 'menunggu'].some(s => lower.includes(s))) {
        return 'bg-amber-50 text-amber-700 border border-amber-200';
    }
    if (['aktif', 'disetujui', 'selesai', 'lunas', 'diterima', 'terima', 'lengkap', 'sesuai', 'spk terbit', 'spk_terbit', 'kontrak terbit', 'cair'].some(s => lower.includes(s))) {
        return 'bg-emerald-50 text-emerald-700 border border-emerald-200';
    }
    return 'bg-blue-50 text-[#0969da] border border-blue-200';
}

/**
 * Menyaring item daftar Riwayat Aktivitas berdasarkan kata kunci, aktivitas, status, dan waktu.
 *
 * Tujuan: memungkinkan pencarian instan pada tabel riwayat di sisi klien tanpa menunggu permintaan ulang.
 * Parameter: `{Array<Object>} rawRiwayat`, `{Object} filterCriteria`.
 * Nilai kembali: `{Array<Object>}` Koleksi item riwayat yang memenuhi seluruh filter aktif.
 * Contoh pemanggilan: `filterRiwayatItems(this.rawRiwayat, { search, aktivitas, status, waktu, tahun });`
 */
export function filterRiwayatItems(rawRiwayat, { search, aktivitas, status, waktu, tahun }) {
    return rawRiwayat.filter(item => {
        if (search) {
            const q = search.toLowerCase();
            const matchNomor = (item.nomor_surat || '').toLowerCase().includes(q);
            const matchJudul = (item.nama_pengadaan || '').toLowerCase().includes(q);
            const matchAktivitas = (item.aktivitas || '').toLowerCase().includes(q);
            const matchUnit = (item.kode_unit || '').toLowerCase().includes(q);
            if (!matchNomor && !matchJudul && !matchAktivitas && !matchUnit) {
                return false;
            }
        }

        if (aktivitas && (item.jenis_aktivitas || '').toLowerCase() !== aktivitas.toLowerCase()) {
            return false;
        }

        if (status && (item.status || '').toLowerCase() !== status.toLowerCase()) {
            return false;
        }

        if (waktu && item.waktu_raw) {
            const itemDate = new Date(item.waktu_raw);
            const now = new Date();

            if (waktu === 'hari_ini') {
                if (itemDate.toDateString() !== now.toDateString()) return false;
            } else if (waktu === 'minggu_ini') {
                const diffTime = Math.abs(now - itemDate);
                const diffDays = Math.ceil(diffTime / (1000 * 60 * 60 * 24));
                if (diffDays > 7) return false;
            } else if (waktu === 'bulan_ini') {
                if (itemDate.getMonth() !== now.getMonth() || itemDate.getFullYear() !== now.getFullYear()) return false;
            } else if (waktu === 'tahun_ini') {
                const targetYear = tahun && tahun !== 'all'
                    ? tahun.toString()
                    : now.getFullYear().toString();
                if (itemDate.getFullYear().toString() !== targetYear) return false;
            }
        }

        return true;
    });
}

/**
 * Menyaring baris tabel rincian laporan aktif berdasarkan kata kunci pencarian lokal.
 *
 * Tujuan: mencocokkan kata kunci pada seluruh kolom tampilan, nomor surat, judul, unit, dan nama modul.
 * Parameter: `{Array<Object>} rawRows` - Data baris tabel modul aktif; `{string} search` - Kata kunci pencarian.
 * Nilai kembali: `{Array<Object>}` Baris laporan yang lolos pencarian.
 * Contoh pemanggilan: `filterLaporanRows(this.rawLaporanRows, this.laporanSearch);`
 */
export function filterLaporanRows(rawRows, search) {
    if (!search) {
        return rawRows;
    }
    const q = search.toLowerCase();
    return rawRows.filter(row => {
        const fields = [
            row.col1,
            row.col2,
            row.col3,
            row.col4,
            row.col5,
            row.nomor_surat,
            row.judul,
            row.kode_unit,
            row.modul,
        ];
        return fields.some(val => String(val || '').toLowerCase().includes(q));
    });
}

/**
 * Mengambil irisan baris untuk satu halaman paginasi tertentu.
 *
 * Tujuan: mengekstrak logika slice paginasi yang dipakai bersama oleh tab Riwayat dan tab Laporan.
 * Parameter: `{Array<Object>} items`, `{number} page`, `{number} perPage`.
 * Nilai kembali: `{Array<Object>}` Subset item untuk halaman aktif.
 * Contoh pemanggilan: `paginateSlice(this.filteredLaporan, this.laporanPage, this.laporanPerPage);`
 */
export function paginateSlice(items, page, perPage) {
    const start = (page - 1) * perPage;
    return items.slice(start, start + perPage);
}
