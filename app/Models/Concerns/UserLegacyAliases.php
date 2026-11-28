<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait accessor/mutator kompatibilitas atribut lama (`name` dan `unit_kerja`) milik model User.
 */

namespace App\Models\Concerns;

use App\Models\Unit;

/**
 * Trait Alias Atribut Lama User (UserLegacyAliases)
 *
 * Memetakan properti konvensi Laravel `name` dan atribut `unit_kerja` ke kolom resmi `nama` dan `kode_unit`
 * sehingga kode factory, seeder, maupun pengujian terdahulu tetap berjalan tanpa duplikasi kolom.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Accessor/mutator Eloquent yang di-use oleh model `User`.
 *
 * Contoh pemanggilan:
 * `$nama = $user->name; $user->unit_kerja = 'TIK';`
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

    /**
     * Menyelaraskan penulisan atribut `name` langsung ke kolom `nama`.
     *
     * @param  string|null  $value  Nama lengkap pengguna dari factory/Auth bawaan Laravel.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$user->name = 'Budi Santoso';`
     */
    public function setNameAttribute(?string $value): void
    {
        $this->attributes['nama'] = $value;
    }

    /**
     * Menyediakan accessor `unit_kerja` yang mengutamakan nama unit dari relasi lalu fallback ke `kode_unit`.
     *
     * @return string|null Nama unit kerja atau kode unit pengguna.
     *
     * Contoh pemanggilan:
     * `$unit = $user->unit_kerja;`
     */
    public function getUnitKerjaAttribute(): ?string
    {
        return $this->unit?->nama_unit ?? ($this->attributes['kode_unit'] ?? null);
    }

    /**
     * Memetakan input teks `unit_kerja` menjadi `kode_unit` yang valid dengan mencocokkan kode atau nama unit di database.
     *
     * @param  string|null  $value  Kode unit atau potongan nama unit kerja.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$user->unit_kerja = 'TIK';`
     */
    public function setUnitKerjaAttribute(?string $value): void
    {
        if (! empty($value)) {
            $unit = Unit::where('kode_unit', $value)->orWhere('nama_unit', 'like', "%{$value}%")->first();
            if ($unit) {
                $this->attributes['kode_unit'] = $unit->kode_unit;
            }
        }
    }
}
