<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait accessor kompatibilitas atribut konvensi Laravel (`name`) milik model User.
 */

namespace App\Models\Concerns;

/**
 * Trait Alias Atribut Lama User (UserLegacyAliases)
 *
 * Memetakan pembacaan properti konvensi Laravel `name` ke kolom resmi `nama`
 * agar tampilan yang masih membaca `$user->name` tetap berjalan tanpa duplikasi kolom.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Accessor Eloquent yang di-use oleh model `User`.
 *
 * Contoh pemanggilan:
 * `$nama = $user->name;`
 */
trait UserLegacyAliases
{
    /**
     * Menyediakan accessor `name` sebagai alias konvensi Laravel dari kolom `nama`.
     *
     * @return string|null Nama lengkap pengguna atau null.
     *
     * Contoh pemanggilan:
     * `$nama = $user->name;`
     */
    public function getNameAttribute(): ?string
    {
        return $this->attributes['nama'] ?? null;
    }
}
