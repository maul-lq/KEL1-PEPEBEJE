<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menyediakan helper pembuatan data master unit kerja, pembenihan matriks RBAC, dan akun pengguna per peran untuk seluruh Feature test SIM-PBJ.
 */

use App\Models\Role;
use App\Models\Unit;
use App\Models\User;
use Database\Seeders\RolePermissionSeeder;
use Illuminate\Support\Facades\Hash;

/**
 * Menyemai matriks peran dan hak akses resmi serta memastikan unit kerja uji tersedia.
 *
 * Tujuan: menjaga otorisasi setiap tes berbasis permission nyata dari RolePermissionSeeder
 * tanpa mengulang seeding unit dan role secara manual di tiap berkas pengujian.
 *
 * @return void
 *
 * Contoh pemanggilan:
 * `seedSimPbjRbac();`
 */
function seedSimPbjRbac(): void
{
    $defaultUnits = [
        ['kode_unit' => 'TIK', 'nama_unit' => 'Jurusan Teknik Informatika dan Komputer', 'jenis_unit' => 'jurusan'],
        ['kode_unit' => 'TM', 'nama_unit' => 'Jurusan Teknik Mesin', 'jenis_unit' => 'jurusan'],
        ['kode_unit' => 'TE', 'nama_unit' => 'Jurusan Teknik Elektro', 'jenis_unit' => 'jurusan'],
        ['kode_unit' => 'REN', 'nama_unit' => 'Subbagian Perencanaan & Anggaran', 'jenis_unit' => 'bagian'],
        ['kode_unit' => 'PPBJ', 'nama_unit' => 'Unit Pengadaan Barang dan Jasa', 'jenis_unit' => 'unit'],
        ['kode_unit' => 'PPK', 'nama_unit' => 'Pejabat Pembuat Komitmen', 'jenis_unit' => 'unit'],
        ['kode_unit' => 'LKP', 'nama_unit' => 'Unit Perlengkapan & BMN', 'jenis_unit' => 'unit'],
        ['kode_unit' => 'KEU', 'nama_unit' => 'Unit Keuangan', 'jenis_unit' => 'unit'],
        ['kode_unit' => 'B2', 'nama_unit' => 'Bidang II (Umum dan Keuangan)', 'jenis_unit' => 'bidang'],
        ['kode_unit' => 'PST', 'nama_unit' => 'Pusat Komputer & TI (Administrator)', 'jenis_unit' => 'unit'],
    ];

    // menyemai unit kerja dasar sebelum pengguna dibuat agar foreign key kode_unit selalu valid.
    foreach ($defaultUnits as $unit) {
        Unit::updateOrCreate(['kode_unit' => $unit['kode_unit']], $unit);
    }

    (new RolePermissionSeeder)->run();
}

/**
 * Membuat akun pengguna uji aktif berdasarkan slug peran RBAC tertentu.
 *
 * Tujuan: mempercepat penyusunan aktor lintas peran (pengusul, perencanaan, wadir II, PPBJ,
 * PP, PPK, perlengkapan, keuangan, admin) dengan atribut unik dan konsisten.
 *
 * @param  string  $roleSlug  Slug peran di tabel `roles` (misalnya `ppbj`, `ppk`).
 * @param  array<string, mixed>  $overrides  Atribut tambahan untuk menimpa nilai default UserFactory.
 * @return User Instans pengguna yang telah tersimpan di basis data uji.
 *
 * Contoh pemanggilan:
 * `$ppbj = makeSimPbjUser('ppbj', ['username' => 'ppbj_uji']);`
 */
function makeSimPbjUser(string $roleSlug, array $overrides = []): User
{
    seedSimPbjRbac();

    $role = Role::where('nama_role', $roleSlug)->firstOrFail();

    $defaultUnit = match ($roleSlug) {
        'admin' => 'PST',
        'staff_bidang_2', 'wadir_2' => 'B2',
        'perencanaan' => 'REN',
        'ppbj', 'pp' => 'PPBJ',
        'ppk' => 'PPK',
        'perlengkapan' => 'LKP',
        'keuangan' => 'KEU',
        default => 'TIK',
    };

    $attributes = array_merge([
        'id_role' => $role->id,
        'kode_unit' => $defaultUnit,
        'status_aktif' => true,
        'status_registrasi' => User::STATUS_REGISTRASI_DISETUJUI,
        'tanggal_approval' => now(),
        'password' => Hash::make('password123'),
    ], $overrides);

    return User::factory()->create($attributes);
}
