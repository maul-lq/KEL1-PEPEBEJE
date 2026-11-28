<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyusun query terfilter, paginasi, daftar peran/unit, dan statistik akun untuk halaman manajemen user Admin.
 */

namespace App\Services\Admin;

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Illuminate\Http\Request;

/**
 * Layanan Kueri Daftar Pengguna Admin
 *
 * Mengisolasi filter peran, unit kerja, status aktif, status registrasi, pencarian multi-kolom, serta penghitungan
 * kartu statistik direktori akun dari Admin\UserController.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Array berisi `users`, `availableRoles`, `availableUnits`, dan `stats`.
 *
 * Contoh pemanggilan:
 * `$payload = app(QueryAdminUsersService::class)->handle($request);`
 */
class QueryAdminUsersService
{
    /**
     * Mengeksekusi kueri pengguna terfilter bersama master role, master unit, dan statistik ringkas.
     *
     * @param  Request  $request  Request GET berisi parameter filter opsional.
     * @return array<string, mixed> Data `users`, `availableRoles`, `availableUnits`, dan `stats`.
     *
     * Contoh pemanggilan:
     * `$data = $queryService->handle($request);`
     */
    public function handle(Request $request): array
    {
        $query = User::with(['unit', 'roleEntity']);

        if ($request->filled('role')) {
            $query->withRole($request->role);
        } elseif ($request->filled('id_role')) {
            $query->where('id_role', $request->id_role);
        }

        if ($request->filled('kode_unit')) {
            $query->where('kode_unit', $request->kode_unit);
        }

        if ($request->filled('status_aktif')) {
            $query->where('status_aktif', filter_var($request->status_aktif, FILTER_VALIDATE_BOOLEAN));
        }

        if ($request->filled('status_registrasi')) {
            $query->where('status_registrasi', $request->status_registrasi);
        }

        if ($request->filled('search')) {
            $search = trim($request->search);
            $query->where(function ($q) use ($search) {
                $q->where('nama', 'like', "%{$search}%")
                    ->orWhere('username', 'like', "%{$search}%")
                    ->orWhere('nip', 'like', "%{$search}%")
                    ->orWhere('email', 'like', "%{$search}%")
                    ->orWhere('jabatan', 'like', "%{$search}%");
            });
        }

        $users = $query->orderBy('nama')->paginate(15)->withQueryString();
        $availableRoles = Role::orderBy('nama_role')->get();
        $availableUnits = Unit::orderBy('nama_unit')->get();

        $stats = [
            'total_users' => User::count(),
            'active_users' => User::where('status_aktif', true)->count(),
            'pending_approval' => User::where('status_registrasi', User::STATUS_REGISTRASI_MENUNGGU)->count(),
            'inactive_users' => User::where('status_aktif', false)->count(),
        ];

        return compact('users', 'availableRoles', 'availableUnits', 'stats');
    }
}
