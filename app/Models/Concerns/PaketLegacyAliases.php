<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait accessor/mutator kompatibilitas atribut lama (`kode_paket`, `ppbj_user_id`, `metode_pengadaan`, `kode_mak`) pada model PaketPengadaan.
 */

namespace App\Models\Concerns;

/**
 * Trait Alias Atribut Lama Paket Pengadaan (PaketLegacyAliases)
 *
 * Mempertahankan kompatibilitas penulisan dan pembacaan atribut warisan seeder/pengujian lama terhadap kolom resmi
 * tabel `paket_pengadaan` agar seluruh caller terdahulu tetap berjalan tanpa kolom duplikat di basis data.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Accessor/mutator Eloquent yang dipasang pada `PaketPengadaan`.
 *
 * Contoh pemanggilan:
 * `$kode = $paket->kode_paket; $paket->metode_pengadaan = PaketPengadaan::METODE_NON_TENDER;`
 */
trait PaketLegacyAliases
{
    /**
     * Menyediakan accessor `kode_paket` sebagai alias dari primary key `nomor_paket`.
     *
     * @return string|null Nomor/kode paket atau null bila belum terisi.
     *
     * Contoh pemanggilan:
     * `$kode = $paket->kode_paket;`
     */
    public function getKodePaketAttribute(): ?string
    {
        return $this->attributes['nomor_paket'] ?? $this->attributes['kode_paket'] ?? null;
    }

    /**
     * Menyelaraskan assignment atribut `kode_paket` ke kolom asli `nomor_paket` bila `nomor_paket` belum diisi.
     *
     * @param  string|null  $value  Nilai kode paket dari caller/seeder lama.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$paket->kode_paket = 'PKT-2026-001';`
     */
    public function setKodePaketAttribute(?string $value): void
    {
        if (! isset($this->attributes['nomor_paket']) && $value) {
            $this->attributes['nomor_paket'] = $value;
        }
    }

    /**
     * Menyediakan mutator alias `ppbj_user_id` untuk memetakan input lama langsung ke kolom `id_user_ppbj`.
     *
     * @param  int|null  $value  ID user PPBJ penanggung jawab.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$paket->ppbj_user_id = 5;`
     */
    public function setPpbjUserIdAttribute(?int $value): void
    {
        $this->attributes['id_user_ppbj'] = $value;
    }

    /**
     * Menyediakan accessor `metode_pengadaan` yang membaca kolom basis data `mekanisme_pengadaan`.
     *
     * @return string|null Metode pengadaan paket atau null.
     *
     * Contoh pemanggilan:
     * `$metode = $paket->metode_pengadaan;`
     */
    public function getMetodePengadaanAttribute(): ?string
    {
        return $this->attributes['mekanisme_pengadaan'] ?? null;
    }

    /**
     * Menyelaraskan penulisan properti `metode_pengadaan` ke kolom `mekanisme_pengadaan` di tabel `paket_pengadaan`.
     *
     * @param  string|null  $value  Slug/nama metode pengadaan yang dipilih PPBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$paket->metode_pengadaan = PaketPengadaan::METODE_NON_TENDER;`
     */
    public function setMetodePengadaanAttribute(?string $value): void
    {
        if ($value !== null) {
            $this->attributes['mekanisme_pengadaan'] = $value;
        }
    }

    /**
     * Menyediakan mutator no-op untuk `kode_mak` agar mass assignment lama yang mengirim kunci `kode_mak` tidak melempar exception.
     *
     * @param  string|null  $value  Diabaikan karena MAK kini disimpan di tabel permohonan dan alokasi_mak.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `PaketPengadaan::create(['nomor_paket' => '...', 'kode_mak' => '521211']);`
     */
    public function setKodeMakAttribute(?string $value): void
    {
        // biarkan kosong demi kompatibilitas ke belakang tanpa menyimpan kolom duplikat di paket_pengadaan.
    }
}
