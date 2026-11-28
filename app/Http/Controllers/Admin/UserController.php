<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Controller Admin\UserController yang mengatur endpoint CRUD pengguna Admin dan mendelegasikan filter serta mutasi akun ke layanan domain Admin.
 */

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Admin\ManageAdminUserAccountService;
use App\Services\Admin\QueryAdminUsersService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

/**
 * Controller Manajemen Pengguna (Admin\UserController)
 *
 * Menyediakan titik masuk resource CRUD di bawah izin `admin.user_manage` sambil menjaga aturan
 * batas 1 akun PP aktif dan larangan menonaktifkan atau menghapus akun Administrator sendiri.
 *
 * Parameter konstruktor: Layanan kueri filter pengguna dan pengelola mutasi akun Admin.
 * Nilai kembali         : Instance resource controller yang didaftarkan melalui `Route::resource('users', ...)`.
 *
 * Contoh pemanggilan:
 * `Route::resource('users', AdminUserController::class)->middleware('role:admin.user_manage');`
 */
class UserController extends Controller
{
    /**
     * Menyuntikkan layanan kueri dan pengelola akun pengguna milik Administrator.
     *
     * @param  QueryAdminUsersService  $queryUsersService  Penyusun daftar terpaginasi, filter, master role/unit, dan statistik.
     * @param  ManageAdminUserAccountService  $manageAccountService  Pelaksana tambah/edit/hapus akun beserta guard dan notifikasi.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$controller = app(UserController::class);`
     */
    public function __construct(
        public QueryAdminUsersService $queryUsersService,
        public ManageAdminUserAccountService $manageAccountService
    ) {}

    /**
     * Menampilkan daftar akun pengguna terpaginasi beserta filter peran, unit, status akun, pencarian multi-kolom, dan statistik.
     *
     * @param  Request  $request  Query filter (`role`, `id_role`, `kode_unit`, `status_aktif`, `status_registrasi`, `search`).
     * @return View|JsonResponse View `admin.users` atau payload JSON daftar pengguna dan statistik.
     *
     * Contoh pemanggilan:
     * `GET /admin/users?role=ppk&status_aktif=1`
     */
    public function index(Request $request): View|JsonResponse
    {
        $payload = $this->queryUsersService->handle($request);

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'status' => 'success',
                'data' => [
                    'users' => $payload['users'],
                    'roles' => $payload['availableRoles'],
                    'units' => $payload['availableUnits'],
                    'stats' => $payload['stats'],
                ],
            ]);
        }

        return view('admin.users', $payload);
    }

    /**
     * Membuat akun pengguna baru langsung aktif dari panel Admin dengan batas maksimal 1 akun PP aktif.
     *
     * @param  Request  $request  Data NIP, username, email, kata sandi, peran, unit kerja, dan status aktif.
     * @return RedirectResponse|JsonResponse Redirect ke indeks pengguna atau JSON status 201 Created.
     *
     * @throws ValidationException Jika melanggar batas 1 akun Pejabat Pengadaan (PP) aktif.
     *
     * Contoh pemanggilan:
     * `POST /admin/users`
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $user = $this->manageAccountService->createUser($request);
        $message = "Pengguna {$user->nama} berhasil ditambahkan.";

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => $user,
            ], 201);
        }

        return redirect()->route('admin.users.index')->with('success', $message);
    }

    /**
     * Menampilkan rincian profil dan relasi unit/peran milik satu pengguna tertentu.
     *
     * @param  Request  $request  Mengevaluasi apakah klien membutuhkan respons JSON atau HTML.
     * @param  User  $user  Instance User target via route model binding.
     * @return View|JsonResponse View `admin.users_show` atau JSON detail user.
     *
     * Contoh pemanggilan:
     * `GET /admin/users/{user}`
     */
    public function show(Request $request, User $user): View|JsonResponse
    {
        $user->load('unit', 'roleEntity');

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'status' => 'success',
                'data' => $user,
            ]);
        }

        return view('admin.users_show', compact('user'));
    }

    /**
     * Memperbarui data akun, mutasi peran, atau status keaktifan pengguna sambil menjaga keunikan 1 akun PP aktif.
     *
     * @param  Request  $request  Data pembaruan akun pengguna target.
     * @param  User  $user  Model User sasaran pembaruan.
     * @return RedirectResponse|JsonResponse Redirect sukses atau JSON data user terbarui.
     *
     * @throws ValidationException Jika melanggar guard akun sendiri atau batas 1 akun PP aktif.
     *
     * Contoh pemanggilan:
     * `PUT /admin/users/{user}`
     */
    public function update(Request $request, User $user): RedirectResponse|JsonResponse
    {
        $updatedUser = $this->manageAccountService->updateUser($request, $user);
        $message = "Data pengguna {$updatedUser->nama} berhasil diperbarui.";

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
                'data' => $updatedUser,
            ]);
        }

        return redirect()->route('admin.users.index')->with('success', $message);
    }

    /**
     * Menghapus akun pengguna dari sistem dengan mencegah Administrator menghapus akunnya sendiri yang sedang aktif login.
     *
     * @param  Request  $request  Mengevaluasi format respons HTML redirect atau JSON 422 bila guard self-deletion terpicu.
     * @param  User  $user  Model User sasaran penghapusan.
     * @return RedirectResponse|JsonResponse Redirect ke indeks pengguna atau JSON hasil penghapusan.
     *
     * Contoh pemanggilan:
     * `DELETE /admin/users/{user}`
     */
    public function destroy(Request $request, User $user): RedirectResponse|JsonResponse
    {
        // memblokir penghapusan diri sendiri (422 / flash error) agar sistem tidak pernah kehilangan seluruh akun admin yang aktif login.
        if ($user->id_user === Auth::id()) {
            $errorMsg = 'Aksi ditolak: Anda tidak dapat menghapus akun Anda sendiri.';
            if ($request->expectsJson() || $request->is('api/*')) {
                return response()->json([
                    'status' => 'error',
                    'message' => $errorMsg,
                ], 422);
            }

            return redirect()->route('admin.users.index')->with('error', $errorMsg);
        }

        $userName = $this->manageAccountService->deleteUser($user);
        $message = "Pengguna {$userName} berhasil dihapus dari sistem.";

        if ($request->expectsJson() || $request->is('api/*')) {
            return response()->json([
                'status' => 'success',
                'message' => $message,
            ]);
        }

        return redirect()->route('admin.users.index')->with('success', $message);
    }
}
