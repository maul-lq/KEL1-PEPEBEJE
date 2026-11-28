<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun data KPI, antrean persetujuan akun, ringkasan role, dan log audit untuk modul dashboard Administrator.
 */

namespace App\Services\Dashboard;

use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\Role;
use App\Models\Unit;
use App\Models\User;

/**
 * Penyusun Modul Dashboard Administrasi Sistem & RBAC
 *
 * Mengumpulkan statistik sistem, daftar pendaftar menunggu verifikasi, ringkasan role, serta audit log terbaru
 * secara kumulatif apabila pengguna memiliki salah satu izin pengelolaan admin.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Menambahkan modul `'admin'` dan datanya ke array `$data` dashboard.
 *
 * Contoh pemanggilan:
 * `$data = app(BuildAdminDashboardModule::class)->append($user, $data);`
 */
class BuildAdminDashboardModule
{
    /**
     * Menambahkan statistik dan antrean modul admin ke payload dashboard bila pengguna memegang izin admin.
     *
     * @param  User  $user  Pengguna aktif yang diperiksa izin RBAC-nya.
     * @param  array<string, mixed>  $data  Payload dashboard kumulatif.
     * @return array<string, mixed> Payload dashboard setelah diperkaya modul admin.
     *
     * Contoh pemanggilan:
     * `$data = $builder->append($user, $data);`
     */
    public function append(User $user, array $data): array
    {
        if (! $user->hasAnyPermission(['admin.approval_registrasi', 'admin.user_manage', 'admin.role_manage'])) {
            return $data;
        }

        $data['active_modules'][] = 'admin';
        $data['stats'] = array_merge($data['stats'], [
            'pending_registrations' => User::where('status_registrasi', User::STATUS_REGISTRASI_MENUNGGU)->count(),
            'active_users' => User::where('status_aktif', true)->count(),
            'total_roles' => Role::count(),
            'total_units' => Unit::count(),
            'total_permohonan_all' => PermohonanPengadaan::where('status_permohonan', '!=', 'digantikan_oleh_revisi')->count(),
        ]);

        $data['pending_users'] = $user->hasPermission('admin.approval_registrasi')
            ? User::with('unit')
                ->where('status_registrasi', User::STATUS_REGISTRASI_MENUNGGU)
                ->latest('created_at')
                ->take(6)
                ->get()
            : collect();

        $data['roles_summary'] = Role::withCount('users')
            ->orderByDesc('users_count')
            ->get();

        $data['roles_list'] = $user->hasPermission('admin.approval_registrasi')
            ? Role::orderBy('label')->get()
            : collect();

        $data['admin_audit_logs'] = $user->hasPermission('audit_log.view')
            ? AuditLog::with('user')->latest('waktu_log')->take(10)->get()
            : collect();

        return $data;
    }
}
