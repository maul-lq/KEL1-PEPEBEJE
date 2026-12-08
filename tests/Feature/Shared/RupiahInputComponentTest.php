<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menguji rendering komponen Blade `<x-rupiah-input>` (prefill bilangan bulat, `.00`, desimal 2 digit,
 *             atribut min/max, hidden input angka murni) serta memastikan tidak ada input nominal `type="number"` tersisa.
 */

use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\File;

/**
 * Memastikan komponen `<x-rupiah-input>` memformat nilai awal dari server/database secara konsisten
 * dan menyimpan nilai angka murni pada `<input type="hidden">`.
 */
it('renders rupiah-input with formatted Indonesian display and raw numeric hidden value', function (): void {
    $htmlInteger = Blade::render(
        '<x-rupiah-input id="pagu_test" name="pagu_anggaran" value="150000000.00" min="1" max="500000000" required />'
    );

    expect($htmlInteger)
        ->toContain('type="text"')
        ->toContain('inputmode="decimal"')
        ->toContain('id="pagu_test"')
        ->toContain('value="150.000.000"')
        ->toContain('name="pagu_anggaran"')
        ->toContain('value="150000000"')
        ->toContain('data-min="1"')
        ->toContain('data-max="500000000"')
        ->toContain('Rp');

    $htmlDecimal = Blade::render(
        '<x-rupiah-input name="nilai_kontrak" value="125500000.50" />'
    );

    expect($htmlDecimal)
        ->toContain('value="125.500.000,50"')
        ->toContain('value="125500000.50"');
});

/**
 * Memastikan seluruh view Blade tidak lagi menyisakan `<input type="number">` untuk kolom nominal/uang
 * (hanya mengizinkan angka non-rupiah seperti `tahap_termin` dan `tahun_anggaran`).
 */
it('leaves no unformatted number inputs for currency fields across Blade views', function (): void {
    $allowedNonCurrencyNames = ['tahap_termin', 'tahun_anggaran'];
    $offending = [];

    foreach (File::allFiles(resource_path('views')) as $file) {
        $content = File::get($file->getPathname());
        if (! str_contains($content, 'type="number"')) {
            continue;
        }

        // tangkap setiap tag `<input ... type="number" ...>` lintas baris untuk memeriksa atribut `name`-nya.
        preg_match_all('/<input\b[^>]*type="number"[^>]*>/is', $content, $matches);
        foreach ($matches[0] ?? [] as $tag) {
            preg_match('/name="([^"]+)"/i', $tag, $nameMatch);
            $fieldName = $nameMatch[1] ?? '(tanpa-nama)';
            if (! in_array($fieldName, $allowedNonCurrencyNames, true)) {
                $offending[] = $file->getRelativePathname().':'.$fieldName;
            }
        }
    }

    expect($offending)->toBe([]);
});
