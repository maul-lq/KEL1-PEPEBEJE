<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyediakan pemformatan nominal Rupiah ringkas untuk kartu KPI dashboard agar angka besar tidak meluap.
 */

namespace App\Services\Dashboard;

/**
 * Pemformat Nominal Rupiah Ringkas Dashboard
 *
 * Mengonversi nilai nominal penuh menjadi akronim satuan Miliar, Juta, atau Ribu agar kartu KPI selebar 150px tetap terbaca rapi.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : String Rupiah ringkas untuk tampilan statistik dashboard.
 *
 * Contoh pemanggilan:
 * `$ringkas = app(FormatCompactRupiah::class)->format(1500000000);`
 */
class FormatCompactRupiah
{
    /**
     * Meringkas nominal Rupiah ke satuan Miliar (`M`), Juta (`Jt`), atau Ribu (`Rb`).
     *
     * @param  float  $amount  Nominal angka penuh dalam satuan Rupiah.
     * @return string String Rupiah ringkas seperti `'Rp 1,25 M'` atau `'Rp 45 Jt'`.
     *
     * Contoh pemanggilan:
     * `$teks = $formatter->format(250000000);`
     */
    public function format(float $amount): string
    {
        if ($amount >= 1_000_000_000) {
            $formatted = rtrim(rtrim(number_format($amount / 1_000_000_000, 2, ',', '.'), '0'), ',');

            return 'Rp '.$formatted.' M';
        }
        if ($amount >= 1_000_000) {
            $formatted = rtrim(rtrim(number_format($amount / 1_000_000, 1, ',', '.'), '0'), ',');

            return 'Rp '.$formatted.' Jt';
        }
        if ($amount >= 1_000) {
            return 'Rp '.number_format($amount / 1_000, 0, ',', '.').' Rb';
        }

        return 'Rp '.number_format($amount, 0, ',', '.');
    }
}
