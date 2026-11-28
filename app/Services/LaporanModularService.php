<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Facade orkestrasi layanan laporan dan riwayat pengadaan modular berbasis permission
 *             RBAC yang mendelegasikan penyusunan tiap sub-modul, riwayat, dan ekspor CSV ke kelas domain.
 */

namespace App\Services;

use App\Models\Role;
use App\Models\User;
use App\Services\Laporan\BuildAuditRiwayatList;
use App\Services\Laporan\BuildLaporanCsvExport;
use App\Services\Laporan\BuildSemuaModulSummary;
use App\Services\Laporan\Constants\LaporanModuleConstants;
use App\Services\Laporan\Modules\BuildAdministrasiRbacReport;
use App\Services\Laporan\Modules\BuildAnggaranMakReport;
use App\Services\Laporan\Modules\BuildKomitmenPpkReport;
use App\Services\Laporan\Modules\BuildPembayaranSp2dReport;
use App\Services\Laporan\Modules\BuildPenerimaanBmnReport;
use App\Services\Laporan\Modules\BuildPengadaanPpbjReport;
use App\Services\Laporan\Modules\BuildPenugasanPpReport;
use App\Services\Laporan\Modules\BuildPermohonanSendiriReport;
use App\Services\Laporan\Modules\BuildRekapitulasiDipaReport;
use App\Services\Laporan\Modules\BuildVerifikasiUsulanReport;
use App\Services\Laporan\ResolveActiveReportModules;

/**
 * Menyusun laporan dan riwayat pengadaan modular berbasis izin RBAC pengguna.
 *
 * Tujuan: mempertahankan satu pintu masuk publik bagi `LaporanController` sementara
 * setiap builder modul laporan, resolver RBAC, riwayat audit, dan ekspor CSV terpisah rapi.
 *
 * Contoh pemanggilan:
 * `$service = app(LaporanModularService::class); $payload = $service->buildModularPayload($user, $request->all());`
 */
class LaporanModularService
{
    /**
     * Urutan kanonik 10 modul laporan independen berbasis kelompok izin RBAC.
     *
     * @var array<int, string>
     */
    public const MODULE_ORDER = LaporanModuleConstants::MODULE_ORDER;

    /**
     * Menginisialisasi dependensi sub-modul laporan melalui container DI Laravel.
     *
     * @param  ResolveActiveReportModules  $moduleResolver  Resolver daftar modul aktif RBAC & isolasi PPK.
     * @param  BuildAuditRiwayatList  $riwayatBuilder  Penyusun riwayat aktivitas union audit + fallback.
     * @param  BuildSemuaModulSummary  $summaryBuilder  Penyusun view gabungan dan descriptor tab.
     * @param  BuildLaporanCsvExport  $exportBuilder  Validator ekspor 403 dan pembangun CSV UTF-8 BOM.
     * @param  BuildRekapitulasiDipaReport  $rekapitulasiDipa  Builder modul rekapitulasi anggaran DIPA.
     * @param  BuildPermohonanSendiriReport  $permohonanSendiri  Builder modul usulan unit sendiri.
     * @param  BuildVerifikasiUsulanReport  $verifikasiUsulan  Builder modul telaah dan verifikasi usulan.
     * @param  BuildAnggaranMakReport  $anggaranMak  Builder modul alokasi pos anggaran MAK.
     * @param  BuildPengadaanPpbjReport  $pengadaanPpbj  Builder modul paket dan kontrak PPBJ.
     * @param  BuildPenugasanPpReport  $penugasanPp  Builder modul penugasan Pejabat Pengadaan.
     * @param  BuildKomitmenPpkReport  $komitmenPpk  Builder modul paket dan komitmen PPK.
     * @param  BuildPenerimaanBmnReport  $penerimaanBmn  Builder modul penerimaan barang dan BAST BMN.
     * @param  BuildPembayaranSp2dReport  $pembayaranSp2d  Builder modul pembayaran dan pencairan SP2D.
     * @param  BuildAdministrasiRbacReport  $administrasiRbac  Builder modul pengguna dan hak akses RBAC.
     */
    public function __construct(
        private ResolveActiveReportModules $moduleResolver,
        private BuildAuditRiwayatList $riwayatBuilder,
        private BuildSemuaModulSummary $summaryBuilder,
        private BuildLaporanCsvExport $exportBuilder,
        private BuildRekapitulasiDipaReport $rekapitulasiDipa,
        private BuildPermohonanSendiriReport $permohonanSendiri,
        private BuildVerifikasiUsulanReport $verifikasiUsulan,
        private BuildAnggaranMakReport $anggaranMak,
        private BuildPengadaanPpbjReport $pengadaanPpbj,
        private BuildPenugasanPpReport $penugasanPp,
        private BuildKomitmenPpkReport $komitmenPpk,
        private BuildPenerimaanBmnReport $penerimaanBmn,
        private BuildPembayaranSp2dReport $pembayaranSp2d,
        private BuildAdministrasiRbacReport $administrasiRbac,
    ) {}

    /**
     * Menentukan daftar key modul laporan yang aktif sesuai izin RBAC pengguna saat ini.
     *
     * Tujuan: mendelegasikan penghimpunan modul kumulatif berdasarkan permission aktif akun.
     *
     * @param  User  $user  Entitas pengguna yang sedang mengakses laporan.
     * @return array<int, string> Daftar key modul terurut sesuai MODULE_ORDER.
     *
     * Contoh pemanggilan:
     * `$keys = $this->resolveActiveModuleKeys($user);`
     */
    public function resolveActiveModuleKeys(User $user): array
    {
        return $this->moduleResolver->resolve($user);
    }

    /**
     * Memeriksa apakah user hanya berhak melihat data pembayarannya sendiri (isolasi PPK murni).
     *
     * Tujuan: mendelegasikan evaluasi pembatasan cakupan PPK agar terhindar dari akses lintas paket.
     *
     * @param  User  $user  Entitas pengguna terautentikasi.
     * @return bool Bernilai true bila user harus diisolasi pada paket PPK miliknya sendiri.
     *
     * Contoh pemanggilan:
     * `$isolated = $this->isStrictPpkPembayaranScope($user);`
     */
    public function isStrictPpkPembayaranScope(User $user): bool
    {
        return $this->moduleResolver->isStrictPpkPembayaranScope($user);
    }

    /**
     * Membangun daftar Riwayat Aktivitas menggunakan gabungan query (union scope)
     * seluruh izin RBAC aktif pengguna.
     *
     * Tujuan: menghimpun log audit sesuai irisan izin pengguna lalu melengkapinya dengan
     * entitas fallback agar lini masa aktivitas tetap informatif meski log lama belum lengkap.
     *
     * @param  User  $user  Pengguna yang meminta daftar riwayat aktivitas.
     * @return array<int, array<string, mixed>> Maksimal 80 item riwayat terurut terbaru ke terlama.
     *
     * Contoh pemanggilan:
     * `$riwayat = $service->buildRiwayat($user);`
     */
    public function buildRiwayat(User $user): array
    {
        return $this->riwayatBuilder->build($user);
    }

    /**
     * Membangun payload lengkap Tab Laporan (komposisi seluruh modul aktif, filter adaptif, dan view gabungan).
     *
     * Tujuan: menormalisasi parameter filter mentah dari permintaan HTTP, merakit data setiap
     * modul aktif, lalu memilih tampilan aktif termasuk mode gabungan apabila modul lebih dari satu.
     *
     * @param  User  $user  Pengguna yang meminta halaman laporan modular.
     * @param  array<string, mixed>  $rawFilters  Parameter filter mentah dari query string HTTP.
     * @return array<string, mixed> Struktur lengkap tab, modul aktif, tampilan aktif, dan filter terpakai.
     *
     * Contoh pemanggilan:
     * `$payload = $service->buildModularPayload($user, $request->query());`
     */
    public function buildModularPayload(User $user, array $rawFilters): array
    {
        $activeKeys = $this->resolveActiveModuleKeys($user);
        $hasMultiple = count($activeKeys) >= 2;
        $requestedModule = (string) ($rawFilters['module'] ?? '');

        // prioritaskan tab 'semua' saat modul aktif > 1 agar pengguna langsung melihat ringkasan lintas peran.
        $selectedModule = $hasMultiple ? 'semua' : ($activeKeys[0] ?? 'kosong');
        if ($requestedModule === 'semua' && $hasMultiple) {
            $selectedModule = 'semua';
        } elseif ($requestedModule !== '' && in_array($requestedModule, $activeKeys, true)) {
            $selectedModule = $requestedModule;
        }

        $tahun = isset($rawFilters['tahun']) && $rawFilters['tahun'] !== '' && $rawFilters['tahun'] !== 'all'
            ? (int) $rawFilters['tahun']
            : null;
        $bulan = isset($rawFilters['bulan']) && $rawFilters['bulan'] !== ''
            ? (int) $rawFilters['bulan']
            : null;
        if ($bulan !== null && ($bulan < 1 || $bulan > 12)) {
            $bulan = null;
        }

        $kodeUnit = trim((string) ($rawFilters['unit'] ?? ''));
        $statusFilter = trim((string) ($rawFilters['status'] ?? ''));
        $roleFilter = trim((string) ($rawFilters['role_filter'] ?? ''));
        $search = trim((string) ($rawFilters['q'] ?? ''));

        $filters = [
            'tahun' => $tahun,
            'bulan' => $bulan,
            'unit' => $kodeUnit,
            'status' => $statusFilter,
            'role_filter' => $roleFilter,
            'q' => $search,
        ];

        $modules = [];
        foreach ($activeKeys as $key) {
            $modules[$key] = $this->buildSingleModule($key, $user, $filters);
        }

        $semuaView = $hasMultiple ? $this->summaryBuilder->buildSemua($modules, $user) : null;
        $tabs = $this->summaryBuilder->buildTabs($modules, $hasMultiple, $semuaView);
        $rolesList = in_array('administrasi_rbac', $activeKeys, true)
            ? Role::orderBy('label')->get(['nama_role', 'label'])->map(fn (Role $r): array => [
                'value' => $r->nama_role,
                'label' => $r->label ?: strtoupper($r->nama_role),
            ])->values()->all()
            : [];

        $currentView = $selectedModule === 'semua' && $semuaView !== null
            ? $semuaView
            : ($modules[$selectedModule] ?? LaporanModuleConstants::emptyModulePayload());

        return [
            'active_module_keys' => $activeKeys,
            'has_multiple_modules' => $hasMultiple,
            'selected_module' => $selectedModule,
            'tabs' => $tabs,
            'modules' => $modules,
            'semua_view' => $semuaView,
            'current_view' => $currentView,
            'roles_list' => $rolesList,
            'filters_applied' => [
                'tahun' => $tahun !== null ? (string) $tahun : '',
                'bulan' => $bulan !== null ? (string) $bulan : '',
                'unit' => $kodeUnit,
                'status' => $statusFilter,
                'role_filter' => $roleFilter,
                'q' => $search,
                'module' => $selectedModule,
            ],
        ];
    }

    /**
     * Mengambil seksi-seksi modul yang siap diekspor ke PDF atau CSV dengan validasi RBAC ketat.
     *
     * Tujuan: memastikan permintaan unduh modul tertentu tidak bisa membypass hak akses RBAC
     * dengan memblokir kode HTTP 403 bila modul di luar izin pengguna.
     *
     * @param  User  $user  Pengguna yang meminta ekspor laporan.
     * @param  array<string, mixed>  $rawFilters  Filter dan modul target yang diminta.
     * @return array<string, mixed> Data terstruktur siap render oleh PDF maupun CSV.
     *
     * Contoh pemanggilan:
     * `$export = $service->resolveExportData($user, $request->all());`
     */
    public function resolveExportData(User $user, array $rawFilters): array
    {
        $requestedModule = trim((string) ($rawFilters['module'] ?? ''));
        $activeKeys = $this->resolveActiveModuleKeys($user);
        $payload = $this->buildModularPayload($user, $rawFilters);

        return $this->exportBuilder->formatExportPayload($user, $activeKeys, $requestedModule, $payload);
    }

    /**
     * Menghasilkan konten file CSV RAW (UTF-8 BOM, delimiter koma RFC-4180, angka murni numerik).
     *
     * Tujuan: menulis stream CSV secara in-memory dengan BOM UTF-8 supaya karakter maupun
     * kolom nominal di Microsoft Excel terbaca rapi tanpa merusak tipe angka mentah.
     *
     * @param  User  $user  Pengguna pengunduh file CSV.
     * @param  array<string, mixed>  $rawFilters  Filter laporan yang sedang aktif.
     * @return array{filename: string, content: string} Nama file unik berstempel waktu dan isi CSV mentah.
     *
     * Contoh pemanggilan:
     * `$csv = $service->buildCsvDownload($user, $request->query());`
     */
    public function buildCsvDownload(User $user, array $rawFilters): array
    {
        $export = $this->resolveExportData($user, $rawFilters);

        return $this->exportBuilder->buildCsv($user, $export);
    }

    /**
     * Dispatcher pembangunan data untuk satu key modul laporan.
     *
     * Tujuan: memetakan key modul ke kelas builder khusus masing-masing dan mengembalikan payload
     * kosong bila key tidak dikenali agar controller tidak pernah menerima null.
     *
     * @param  string  $key  Identifier modul laporan target.
     * @param  User  $user  Pengguna pemilik sesi untuk pembatasan isolasi data.
     * @param  array<string, mixed>  $filters  Filter ternormalisasi (tahun, bulan, unit, status, role_filter, q).
     * @return array<string, mixed> Payload KPI, tabel UI, serta kolom/baris ekspor CSV.
     *
     * Contoh pemanggilan:
     * `$moduleData = $this->buildSingleModule('anggaran_mak', $user, $filters);`
     */
    private function buildSingleModule(string $key, User $user, array $filters): array
    {
        return match ($key) {
            'rekapitulasi_dipa' => $this->rekapitulasiDipa->build($filters),
            'permohonan_sendiri' => $this->permohonanSendiri->build($user, $filters),
            'verifikasi_usulan' => $this->verifikasiUsulan->build($filters),
            'anggaran_mak' => $this->anggaranMak->build($filters),
            'pengadaan_ppbj' => $this->pengadaanPpbj->build($filters),
            'penugasan_pp' => $this->penugasanPp->build($user, $filters),
            'komitmen_ppk' => $this->komitmenPpk->build($user, $filters),
            'penerimaan_bmn' => $this->penerimaanBmn->build($filters),
            'pembayaran_sp2d' => $this->pembayaranSp2d->build($user, $filters),
            'administrasi_rbac' => $this->administrasiRbac->build($filters),
            default => LaporanModuleConstants::emptyModulePayload(),
        };
    }
}
