<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun modul dashboard Unit Perlengkapan (BAST) dan Unit Keuangan (Pencairan SP2D) berbasis RBAC.
 */

namespace App\Services\Dashboard;

use App\Models\KontrakSPK;
use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Pembayaran;
use App\Models\PenerimaanBarang;
use App\Models\Reminder;
use App\Models\TransaksiPencairan;
use App\Models\User;

/**
 * Penyusun Modul Dashboard Perlengkapan & Keuangan
 *
 * Membangun statistik penerimaan barang (kontrak maupun belanja langsung <=50jt) serta antrean
 * pencairan SP2D dan reminder pembayaran Keuangan.
 *
 * Parameter konstruktor: `FormatCompactRupiah $rupiahFormatter` — pemformat string Rupiah ringkas untuk total pencairan.
 * Nilai kembali         : Payload `$data` dashboard yang diperkaya modul `perlengkapan` dan `keuangan`.
 *
 * Contoh pemanggilan:
 * `$data = app(BuildPerlengkapanKeuanganDashboardModule::class)->append($user, $data);`
 */
class BuildPerlengkapanKeuanganDashboardModule
{
    /**
     * Mengikat pemformat Rupiah ringkas untuk statistik dana cair Keuangan.
     *
     * @param  FormatCompactRupiah  $rupiahFormatter  Pemformat angka Rupiah ke satuan M/Jt/Rb.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$builder = app(BuildPerlengkapanKeuanganDashboardModule::class);`
     */
    public function __construct(
        public FormatCompactRupiah $rupiahFormatter
    ) {}

    /**
     * Menambahkan modul Perlengkapan dan modul Keuangan sesuai izin RBAC aktif pengguna.
     *
     * @param  User  $user  Pengguna aktif yang dievaluasi izin RBAC-nya.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard terbarui.
     *
     * Contoh pemanggilan:
     * `$data = $builder->append($user, $data);`
     */
    public function append(User $user, array $data): array
    {
        $data = $this->appendPerlengkapan($user, $data);

        return $this->appendKeuangan($user, $data);
    }

    /**
     * Menyusun jadwal penerimaan barang dan statistik BAST untuk Unit Perlengkapan.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `perlengkapan`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendPerlengkapan($user, $data);`
     */
    private function appendPerlengkapan(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign'])) {
            return $data;
        }

        $data['active_modules'][] = 'perlengkapan';

        $pendingSpk = KontrakSPK::with(['paket.vendor', 'paket.permohonan.unit'])
            ->whereDoesntHave('paket.penerimaanBarang')
            ->latest('tanggal_spk')
            ->take(5)
            ->get()
            ->map(function (KontrakSPK $spk): array {
                return [
                    'id_paket' => $spk->nomor_paket,
                    'nomor_referensi' => $spk->nomor_spk ?? $spk->nomor_paket,
                    'judul_paket' => $spk->paket->nama_paket ?? $spk->nomor_paket,
                    'vendor_nama' => $spk->paket->vendor->nama_vendor ?? 'Penyedia Resmi',
                    'unit_nama' => $spk->paket->permohonan->unit->nama_unit ?? ($spk->paket->permohonan->kode_unit ?? '-'),
                    'jenis_jalur' => 'Kontrak Kerja',
                    'is_langsung' => false,
                    'batas_kirim' => $spk->tanggal_selesai
                        ? date('d M Y', strtotime((string) $spk->tanggal_selesai))
                        : ($spk->tanggal_spk ? date('d M Y', strtotime((string) $spk->tanggal_spk)) : '-'),
                    'tanggal_sort' => $spk->tanggal_spk ? (string) $spk->tanggal_spk : (string) $spk->created_at,
                ];
            });

        $pendingLangsung = PaketPengadaan::with(['vendor', 'permohonan.unit'])
            ->where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
            ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
            ->whereDoesntHave('penerimaanBarang')
            ->latest('tanggal_registrasi_paket')
            ->take(5)
            ->get()
            ->map(function (PaketPengadaan $paket): array {
                return [
                    'id_paket' => $paket->nomor_paket,
                    'nomor_referensi' => $paket->nomor_paket,
                    'judul_paket' => $paket->nama_paket ?? $paket->nomor_paket,
                    'vendor_nama' => $paket->vendor->nama_vendor ?? 'Belanja Langsung',
                    'unit_nama' => $paket->permohonan->unit->nama_unit ?? ($paket->permohonan->kode_unit ?? '-'),
                    'jenis_jalur' => 'Belanja Langsung <=50Jt',
                    'is_langsung' => true,
                    'batas_kirim' => $paket->tanggal_eksekusi_belanja
                        ? date('d M Y', strtotime((string) $paket->tanggal_eksekusi_belanja))
                        : ($paket->tanggal_registrasi_paket ? date('d M Y', strtotime((string) $paket->tanggal_registrasi_paket)) : '-'),
                    'tanggal_sort' => $paket->tanggal_eksekusi_belanja
                        ? (string) $paket->tanggal_eksekusi_belanja
                        : ($paket->tanggal_registrasi_paket ? (string) $paket->tanggal_registrasi_paket : (string) $paket->created_at),
                ];
            });

        $data['stats'] = array_merge($data['stats'], [
            'spk_masuk' => KontrakSPK::count() + PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
                ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
                ->count(),
            'belum_diperiksa' => KontrakSPK::whereDoesntHave('paket.penerimaanBarang')->count()
                + PaketPengadaan::where('jalur_routing', PaketPengadaan::ROUTING_LANGSUNG)
                    ->where('status_paket', PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
                    ->whereDoesntHave('penerimaanBarang')
                    ->count(),
            'total_bast' => PenerimaanBarang::count(),
            'belanja_barang' => PenerimaanBarang::where('kategori_belanja', 'belanja_barang')->count(),
            'belanja_modal' => PenerimaanBarang::where('kategori_belanja', 'belanja_modal')->count(),
        ]);

        $data['jadwal_pengiriman'] = $pendingSpk->concat($pendingLangsung)
            ->sortByDesc('tanggal_sort')
            ->take(5)
            ->values();
        $data['bast_terbaru'] = PenerimaanBarang::with(['paket.vendor', 'user'])
            ->latest('tanggal_penerimaan')
            ->take(10)
            ->get();

        return $data;
    }

    /**
     * Menyusun antrean pencairan SP2D, statistik dana cair, dan daftar reminder Unit Keuangan.
     *
     * @param  User  $user  Pengguna aktif.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard yang telah ditambah modul `keuangan`.
     *
     * Contoh pemanggilan:
     * `$data = $this->appendKeuangan($user, $data);`
     */
    private function appendKeuangan(User $user, array $data): array
    {
        if (! $user->hasPermission('pembayaran.pencairan_sp2d')) {
            return $data;
        }

        $data['active_modules'][] = 'keuangan';

        $unreadReminders = NotifikasiUser::with('reminder.paket')
            ->where('id_user', $user->id_user)
            ->where('is_read', false)
            ->where('is_dismissed', false)
            ->latest('created_at')
            ->take(5)
            ->get();

        $remindersFallback = $unreadReminders->isEmpty()
            ? Reminder::with('paket')
                ->whereIn('tipe_reminder', ['tembusan_spk', 'pembayaran', 'pengingat'])
                ->latest('waktu_trigger')
                ->take(5)
                ->get()
            : $unreadReminders;

        $totalDanaCair = (float) (TransaksiPencairan::sum('nominal_transfer') ?? 0);

        $data['stats'] = array_merge($data['stats'], [
            'reminder_masuk' => $unreadReminders->count() ?: Reminder::whereIn('tipe_reminder', ['tembusan_spk', 'pembayaran', 'pengingat'])->count(),
            'paket_masuk_ppbj' => Pembayaran::whereIn('status_pembayaran', ['perintah_bayar', 'spp_terbit'])->count(),
            'transaksi_lunas' => TransaksiPencairan::count(),
            'total_dana_cair' => $totalDanaCair,
            'total_dana_cair_compact' => $this->rupiahFormatter->format($totalDanaCair),
            'spp_siap_verifikasi' => Pembayaran::where('status_pembayaran', 'menunggu_memo')->count(),
            'sp2d_siap_cair' => Pembayaran::whereIn('status_pembayaran', ['perintah_bayar', 'spp_terbit'])->count(),
        ]);
        $data['antrean_tagihan'] = Pembayaran::with(['paket.kontrakSpk.vendor', 'paket.kontrak.vendor', 'paket.vendor', 'pengaju.unit', 'memoBayar'])
            ->whereIn('status_pembayaran', ['perintah_bayar', 'spp_terbit'])
            ->latest('tanggal_perintah_bayar')
            ->take(5)
            ->get();
        $data['transaksi_cair'] = TransaksiPencairan::with(['pembayaran.paket.vendor'])
            ->latest('tanggal_transfer')
            ->take(10)
            ->get();
        $data['reminders'] = $remindersFallback;

        return $data;
    }
}
