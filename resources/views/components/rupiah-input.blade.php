{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Komponen input nominal Rupiah reusable dengan format titik ribuan & koma desimal otomatis,
              prefix `Rp` terpadu, hidden input angka murni untuk backend, dan validasi min/max browser.
--}}
{{--
  Komponen Input Nominal Rupiah (`<x-rupiah-input>`).

  Tujuan: memformat angka nominal langsung saat diketik (`150.000.000` / `150.000.000,50`) sambil
          mengirim nilai numerik murni (`150000000` / `150000000.50`) lewat input tersembunyi.
  Parameter:
  - `id` (string|null): ID elemen input tampilan (terhubung ke `<label for="...">` dan selektor DOM).
  - `name` (string|null): Nama field form statis untuk `<input type="hidden">`.
  - `bindName` (string|null): Ekspresi Alpine `:name` untuk baris dinamis (`x-for`).
  - `value` (string|int|float|null): Nilai awal dari server / `old()`.
  - `model` (string|null): Ekspresi Alpine `x-model` dua arah dengan komponen induk.
  - `syncExpr` (string|null): Ekspresi Alpine satu arah untuk prefill reaktif (`selectedItem`).
  - `min` (int|float|string|null): Batas minimum nominal (default `1`).
  - `max` (int|float|string|null): Batas maksimum nominal statis.
  - `bindMax` (string|null): Ekspresi Alpine `:data-max` untuk batas maksimum dinamis.
  - `required` (bool): Apakah kolom wajib diisi secara statis.
  - `bindRequired` (string|null): Ekspresi Alpine `:required` untuk kondisi wajib dinamis.
  - `placeholder` (string): Contoh nominal bertitik di dalam kotak input.
  - `inputClass` (string): Kelas Tailwind kotak input mengikuti gaya form masing-masing.
  - `prefixClass` (string): Posisi dan ukuran teks prefix `Rp` di sisi kiri dalam kotak.
  - `onChange` (string|null): Handler Alpine untuk event `@rupiah-change`.
  Nilai kembali: Markup wrapper input Rupiah terformat beserta hidden input numerik.
  Contoh pemanggilan: `<x-rupiah-input id="nilai_hps" name="nilai_hps" model="hps" min="1" required placeholder="75.000.000" />`
--}}
@props([
    'id' => null,
    'name' => null,
    'bindName' => null,
    'value' => null,
    'model' => null,
    'syncExpr' => null,
    'min' => 1,
    'max' => null,
    'bindMax' => null,
    'required' => false,
    'bindRequired' => null,
    'placeholder' => 'Contoh: 150.000.000',
    'inputClass' => '',
    'prefixClass' => 'left-3 text-xs',
    'onChange' => null,
])

@php
    $initialRaw = '';
    $initialDisplay = '';

    if ($value !== null && $value !== '') {
        // menormalkan angka awal server/old() (termasuk format decimal:2 seperti 150000000.00) agar tidak terjadi kilas tampilan belum terformat.
        $rawString = trim((string) $value);
        if (is_numeric($rawString)) {
            $numeric = abs((float) $rawString);
            $fixed = number_format($numeric, 2, '.', '');
            [$intPart, $decPart] = explode('.', $fixed);
            $intFormatted = number_format((float) $intPart, 0, ',', '.');

            if ($decPart === '00') {
                $initialRaw = $intPart;
                $initialDisplay = $intFormatted;
            } else {
                $initialRaw = $intPart . '.' . $decPart;
                $initialDisplay = $intFormatted . ',' . $decPart;
            }
        }
    }
@endphp

<div
    class="relative"
    x-data="rupiahInput()"
    x-modelable="raw"
    @if($model) x-model="{!! $model !!}" @endif
    @if($syncExpr) x-effect="syncExternal({!! $syncExpr !!})" @endif
    @if($onChange) @rupiah-change="{!! $onChange !!}" @endif
    @rupiah-set="setFromExternal($event.detail?.value)"
    data-initial="{{ $initialRaw }}"
    @if($min !== null && $min !== '') data-min="{{ $min }}" @endif
    @if($bindMax)
        :data-max="{!! $bindMax !!}"
    @elseif($max !== null && $max !== '')
        data-max="{{ $max }}"
    @endif
>
    <span class="pointer-events-none absolute inset-y-0 flex items-center font-bold text-slate-400 select-none {{ $prefixClass }}">
        Rp
    </span>

    <input
        type="text"
        inputmode="decimal"
        autocomplete="off"
        x-ref="display"
        @if($id) id="{{ $id }}" @endif
        value="{{ $initialDisplay }}"
        placeholder="{{ $placeholder }}"
        @if($bindMax)
            :max="{!! $bindMax !!}"
        @elseif($max !== null && $max !== '')
            max="{{ $max }}"
        @endif
        @if($bindRequired)
            :required="{!! $bindRequired !!}"
        @elseif($required)
            required
        @endif
        @keydown="handleKeydown($event)"
        @input="handleInput($event)"
        @paste="handlePaste($event)"
        @blur="handleBlur()"
        @invalid="validate()"
        class="{{ $inputClass }}"
    >

    <input
        type="hidden"
        x-ref="raw"
        @if($bindName)
            :name="{!! $bindName !!}"
        @elseif($name)
            name="{{ $name }}"
        @endif
        value="{{ $initialRaw }}"
        :value="normalizedRaw"
    >
</div>
