<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun payload laporan Modul 10 Administrasi Pengguna & RBAC bagi administrator.
 */

namespace App\Services\Laporan\Modules;

use App\Models\Role;
use App\Models\User;
use App\Services\Laporan\LaporanRowFormatter;
use Illuminate\Database\Eloquent\Builder;

/**
 * Membangun data KPI manajemen pengguna dan tabel distribusi peran akun (`administrasi_rbac`).
 *
 * Tujuan: menyajikan rekapitulasi akun aktif, pendaftar menunggu persetujuan admin, dan sebaran
 * peran di institusi secara terpisah dari modul pengadaan.
 *
 * Contoh pemanggilan:
 * `$data = (new BuildAdministrasiRbacReport())->build($filters);`
 */
final class BuildAdministrasiRbacReport
{
    /**
     * Modul 10: Administrasi Pengguna dan RBAC (`admin.approval_registrasi`, `admin.user_manage`, `admin.role_manage`).
     *
     * Tujuan: menyediakan rekapitulasi akun pengguna PNJ, status verifikasi pendaftaran,
     * serta distribusi peran aktif bagi administrator sistem.
     *
     * @param  array<string, mixed>  $filters  Filter unit, status akun, filter peran, dan kata kunci.
     * @return array<string, mixed> Payload KPI administrasi RBAC dan tabel daftar akun pengguna.
     *
     * Contoh pemanggilan:
     * `$admin = $builder->build($filters);`
     */
    public function build(array $filters): array
    {
        $kodeUnit = $filters['unit'];
        $status = $filters['status'];
        $roleFilter = $filters['role_filter'];
        $search = $filters['q'];

        $allUsers = User::with(['unit', 'roleEntity'])
            ->when($kodeUnit !== '', fn (Builder $q) => $q->where('kode_unit', $kodeUnit))
            ->when($roleFilter !== '', function (Builder $q) use ($roleFilter) {
                $q->whereHas('roleEntity', fn (Builder $rq) => $rq->where('nama_role', $roleFilter));
            })
            ->when($status !== '', function (Builder $q) use ($status) {
                if ($status === 'aktif') {
                    $q->where('status_aktif', true);
                } elseif ($status === User::STATUS_REGISTRASI_MENUNGGU) {
                    $q->where('status_registrasi', User::STATUS_REGISTRASI_MENUNGGU);
                } elseif ($status === 'nonaktif') {
                    $q->where('status_aktif', false);
                }
            })
            ->latest()
            ->get();

        $totalUsers = $allUsers->count();
        $activeUsers = $allUsers->where('status_aktif', true)->count();
        $pendingUsers = $allUsers->where('status_registrasi', User::STATUS_REGISTRASI_MENUNGGU)->count();
        $rejectedUsers = $allUsers->where('status_registrasi', User::STATUS_REGISTRASI_DITOLAK)->count();
        $totalRoles = Role::count();
        $pctAktif = $totalUsers > 0 ? round(($activeUsers / $totalUsers) * 100, 1) : 0.0;

        $rows = [];
        $csvRows = [];
        $no = 1;
        foreach ($allUsers as $u) {
            $roleLabel = $u->roleEntity?->label ?? 'Pengguna';
            $statusLabel = $u->status_aktif
                ? 'Aktif'
                : ($u->status_registrasi === User::STATUS_REGISTRASI_MENUNGGU ? 'Menunggu Persetujuan' : 'Nonaktif');

            $row = [
                'no' => $no,
                'col1' => $u->nama,
                'col2' => $u->nip ?? $u->username ?? '-',
                'col3' => $u->unit?->nama_unit ?? $u->kode_unit ?? 'Pusat',
                'col4' => $roleLabel,
                'col5' => $statusLabel,
                'link' => route('admin.persetujuan-registrasi.index'),
                'nomor_surat' => $u->nip ?? $u->username ?? '',
                'judul' => $u->nama,
                'kode_unit' => $u->kode_unit ?? '',
            ];

            if (! LaporanRowFormatter::matchesSearch($row, $search)) {
                continue;
            }

            $rows[] = $row;
            $csvRows[] = [
                $no,
                $u->nama,
                $u->nip ?? $u->username ?? '-',
                $u->email,
                $u->unit?->nama_unit ?? $u->kode_unit ?? 'Pusat',
                $u->roleEntity?->nama_role ?? '-',
                $roleLabel,
                ucwords(str_replace('_', ' ', (string) $u->status_registrasi)),
                $u->status_aktif ? 'Aktif' : 'Nonaktif',
            ];
            $no++;
        }

        return [
            'key' => 'administrasi_rbac',
            'tab_label' => 'Pengguna & Hak Akses',
            'description' => 'Rekapitulasi akun pengguna, status pendaftaran, dan pembagian peran.',
            'ringkasan_title' => 'Ringkasan Manajemen Pengguna & Sistem (Administrasi)',
            'table_title' => 'Distribusi dan Status Pengguna Institusi PNJ',
            'filters' => [
                'tahun' => false,
                'bulan' => false,
                'unit' => 'all',
                'status_label' => 'Status Akun',
                'status_options' => [
                    ['value' => 'aktif', 'label' => 'Akun Aktif'],
                    ['value' => User::STATUS_REGISTRASI_MENUNGGU, 'label' => 'Menunggu Persetujuan Admin'],
                    ['value' => 'nonaktif', 'label' => 'Nonaktif / Ditolak'],
                ],
                'has_role_filter' => true,
            ],
            'cards' => [
                ['label' => 'Total Pengguna Terdaftar', 'val' => $totalUsers.' Akun', 'icon' => 'users', 'sub' => 'Pengguna terdaftar sesuai filter'],
                ['label' => 'Pengguna Aktif Terverifikasi', 'val' => $activeUsers.' Akun', 'icon' => 'check-circle', 'sub' => 'Dapat mengakses sistem'],
                ['label' => 'Registrasi Menunggu Persetujuan', 'val' => $pendingUsers.' Pendaftar', 'icon' => 'clock', 'sub' => 'Memerlukan persetujuan admin'],
                ['label' => 'Registrasi Ditolak', 'val' => $rejectedUsers.' Akun', 'icon' => 'x-circle', 'sub' => 'Permohonan akun ditolak'],
                ['label' => 'Total Peran Terdaftar', 'val' => $totalRoles.' Peran', 'icon' => 'shield-check', 'sub' => 'Daftar peran & hak akses'],
                ['label' => 'Persentase Akun Aktif', 'val' => $pctAktif.'%', 'icon' => 'chart-pie', 'sub' => 'Rasio akun terverifikasi'],
            ],
            'columns' => ['No.', 'Nama Pengguna', 'NIP / Username', 'Unit Kerja / Jurusan', 'Peran Akses', 'Status Akun'],
            'rows' => $rows,
            'csv_columns' => ['No', 'Nama Pengguna', 'NIP / Username', 'Email', 'Unit Kerja', 'Kode Role', 'Label Role', 'Status Registrasi', 'Status Aktif'],
            'csv_rows' => $csvRows,
        ];
    }
}
