<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 7 Komitmen PPK yang mengisolasi paket pengadaan
 *             sesuai penugasan id_user_ppk milik akun PPK yang sedang masuk.
 */

namespace App\Services\Laporan\Modules;

use App\Models\KontrakSPK;
use App\Models\MemoBayar;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PermohonanPengadaan;
use App\Models\TransaksiPencairan;
use App\Models\User;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI komitmen PPK dan daftar paket penugasannya (`komitmen_ppk`).
 *
 * Tujuan: menjaga isolasi data per akun PPK sambil merangkum kontrak, persetujuan awal,
 * memo bayar tertunda, dan realisasi pencairan dana.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildKomitmenPpkReport())->build($user, $filters);`
 */
final class BuildKomitmenPpkReport
{
    /**
     * Modul 7: Komitmen dan Paket PPK (`reviu.ppk`).
     *
     * Tujuan: mengisolasi paket pengadaan berdasarkan `id_user_ppk` pemilik sesi serta
     * menghitung antrean persetujuan awal, memo bayar tertunda, dan realisasi pencairan.
     *
     * @param  User  $user  Akun PPK pemilik sesi.
     * @param  array<string, mixed>  $filters  Filter tahun, bulan, unit, status paket, dan pencarian.
     * @return array<string, mixed> Payload KPI komitmen PPK dan tabel paket penugasan.
     *
     * Contoh pemanggilan:
     * `$ppk = $builder->build($user, $filters);`
     */
    public function build(User $user, array $filters): array
    {
        $tahun = $filters['tahun'];
        $bulan = $filters['bulan'];
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $search = $filters['q'];

        $pakets = PaketPengadaan::with(['permohonan.unit', 'vendor', 'kontrakSpk', 'pembayaran.transaksiPencairan'])
            ->where('id_user_ppk', $user->id_user)
            ->when($tahun, fn (Builder $q) => $q->whereYear('created_at', $tahun))
            ->when($bulan, fn (Builder $q) => $q->whereMonth('created_at', $bulan))
            ->when($kodeUnit !== '', fn (Builder $q) => $q->whereHas('permohonan', fn (Builder $pq) => $pq->where('kode_unit', $kodeUnit)))
            ->when($status !== '', fn (Builder $q) => $q->where('status_paket', $status))
            ->latest('created_at')
            ->get();

        $paketNomorList = $pakets->pluck('nomor_paket');
        $antreanAwal = PermohonanPengadaan::where('id_user_ppk_awal', $user->id_user)
            ->whereIn('status_permohonan', [PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK, PermohonanPengadaan::STATUS_REVIU_PARALEL])
            ->count();
        $totalKontrak = (float) KontrakSPK::whereIn('nomor_paket', $paketNomorList)->sum('nilai_kontrak');
        $tenderCount = $pakets->where('jalur_routing', PaketPengadaan::ROUTING_PPK)->count();
        $memoPending = MemoBayar::where('role_approver', 'ppk')
            ->whereIn('status_memo', ['diajukan', 'menunggu'])
            ->whereHas('pembayaran.paket', fn (Builder $q) => $q->where('id_user_ppk', $user->id_user))
            ->count();
        $pembayaranNomor = Pembayaran::whereIn('nomor_paket', $paketNomorList)->pluck('nomor_pembayaran');
        $totalCair = (float) TransaksiPencairan::whereIn('nomor_pembayaran', $pembayaranNomor)->sum('nominal_transfer');

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($pakets as $p) {
            $kontrakVal = (float) ($p->kontrakSpk?->nilai_kontrak ?? 0);
            $valDisplay = $kontrakVal > 0 ? $kontrakVal : (float) $p->nilai_hps;
            $cairVal = (float) $p->pembayaran->sum(
                fn (Pembayaran $byr) => (float) ($byr->transaksiPencairan?->nominal_transfer ?? 0)
            );

            $row = [
                'no' => $no,
                'col1' => $p->nomor_paket,
                'col2' => $p->nama_paket,
                'col3' => ucwords(str_replace('_', ' ', (string) ($p->metode_pengadaan ?? 'Tender / Non-Tender'))),
                'col4' => 'Rp '.number_format($valDisplay, 0, ',', '.'),
                'col5' => ucwords(str_replace('_', ' ', (string) $p->status_paket)),
                'link' => route('paket.index', ['selected' => $p->nomor_paket]),
                'nomor_surat' => $p->nomor_paket,
                'judul' => $p->nama_paket,
                'kode_unit' => $p->permohonan?->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $p->nomor_paket,
                $p->permohonan?->kode_unit ?? '-',
                $p->nama_paket,
                ucwords(str_replace('_', ' ', (string) ($p->metode_pengadaan ?? '-'))),
                $p->vendor?->nama_vendor ?? 'Belum ditetapkan',
                LaporanRowFormatter::rawNumeric($p->nilai_hps),
                LaporanRowFormatter::rawNumeric($kontrakVal),
                LaporanRowFormatter::rawNumeric($cairVal),
                ucwords(str_replace('_', ' ', (string) $p->status_paket)),
            ];
            $no++;
        }

        return [
            'key' => 'komitmen_ppk',
            'tab_label' => 'Komitmen & Paket PPK',
            'description' => 'Rekapitulasi paket pengadaan di bawah tanggung jawab PPK '.$user->nama.'.',
            'ringkasan_title' => 'Ringkasan Komitmen & Paket Pengadaan (PPK: '.$user->nama.')',
            'table_title' => 'Daftar Paket Komitmen PPK ('.$user->nama.')',
            'filters' => [
                'tahun' => true,
                'bulan' => true,
                'unit' => 'all',
                'status_label' => 'Status Paket',
                'status_options' => LaporanModuleConstants::paketStatusOptions(),
                'has_role_filter' => false,
            ],
            'cards' => [
                ['label' => 'Total Paket Komitmen PPK', 'val' => $pakets->count().' Paket', 'icon' => 'briefcase', 'sub' => 'Paket penugasan Anda'],
                ['label' => 'Antrean Persetujuan Awal', 'val' => $antreanAwal.' Berkas', 'icon' => 'clock', 'sub' => 'Usulan masuk tahap PPK'],
                ['label' => 'Total Nilai Kontrak', 'val' => 'Rp '.number_format($totalKontrak, 0, ',', '.'), 'icon' => 'document-check', 'sub' => 'Kontrak aktif'],
                ['label' => 'Paket Tender / Seleksi (>200Jt)', 'val' => $tenderCount.' Paket', 'icon' => 'shield-check', 'sub' => 'Paket skala besar'],
                ['label' => 'Memo Bayar Menunggu Persetujuan', 'val' => $memoPending.' Berkas', 'icon' => 'document-text', 'sub' => 'Persetujuan pembayaran'],
                ['label' => 'Total Pencairan Dana', 'val' => 'Rp '.number_format($totalCair, 0, ',', '.'), 'icon' => 'check-circle', 'sub' => 'Dana sudah cair'],
            ],
            'columns' => ['No.', 'Nomor Paket', 'Nama Paket Pengadaan', 'Metode Pengadaan', 'Nilai Kontrak / Perkiraan Harga', 'Status Paket'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nomor Paket', 'Kode Unit', 'Nama Paket Pengadaan', 'Metode Pengadaan', 'Vendor / Rekanan', 'Perkiraan Harga (IDR)', 'Nilai Kontrak (IDR)', 'Pencairan Dana (IDR)', 'Status Paket'],
            'csv_rows' => $csvRows,
        ];
    }
}
