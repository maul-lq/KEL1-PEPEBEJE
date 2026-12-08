{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade dropdown pilihan Unit Kerja dan Jurusan Politeknik Negeri Jakarta berbasis tabel master `units` pada formulir registrasi.
--}}
{{--
  Dropdown Unit Kerja / Jurusan Pendaftaran (`auth.partials.register-unit-select`).

  Tujuan: merender seluruh pilihan unit kerja langsung dari koleksi `$units` agar selalu sinkron dengan tabel master `units`.
  Parameter: `$units` (Collection<App\Models\Unit>) yang diteruskan dari `AuthController::showRegistrationForm()`.
  Nilai kembali: Elemen `<label>` berisi `<select name="kode_unit">` dan pesan error validasi `kode_unit`.
  Contoh pemanggilan: `@include('auth.partials.register-unit-select')`
--}}
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Unit Kerja / Jurusan <span class="text-red-600">*</span>
    </span>

    <select
        id="kode_unit"
        name="kode_unit"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none focus:border-[#3B82F6]"
    >
        <option value="" disabled {{ old('kode_unit') ? '' : 'selected' }}>
            Pilih unit kerja / jurusan
        </option>

        {{-- merender daftar unit langsung dari tabel master agar label dan kode unit selalu konsisten dengan validasi `exists:units,kode_unit`. --}}
        @foreach($units as $unit)
            <option value="{{ $unit->kode_unit }}" {{ old('kode_unit') === $unit->kode_unit ? 'selected' : '' }}>
                [{{ $unit->kode_unit }}] {{ $unit->nama_unit }}
            </option>
        @endforeach
    </select>

    @error('kode_unit')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>
