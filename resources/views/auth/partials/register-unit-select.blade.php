{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade dropdown pilihan Unit Kerja dan Jurusan Politeknik Negeri Jakarta pada formulir registrasi.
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
        <option value="" disabled {{ old('kode_unit', old('unit_kerja')) ? '' : 'selected' }}>
            Pilih unit kerja / jurusan
        </option>

        <option value="TIK" {{ old('kode_unit', old('unit_kerja')) == 'TIK' ? 'selected' : '' }}>
            [TIK] Jurusan Teknik Informatika dan Komputer
        </option>
        <option value="TM" {{ old('kode_unit', old('unit_kerja')) == 'TM' ? 'selected' : '' }}>
            [TM] Jurusan Teknik Mesin
        </option>
        <option value="TS" {{ old('kode_unit', old('unit_kerja')) == 'TS' ? 'selected' : '' }}>
            [TS] Jurusan Teknik Sipil
        </option>
        <option value="TE" {{ old('kode_unit', old('unit_kerja')) == 'TE' ? 'selected' : '' }}>
            [TE] Jurusan Teknik Elektro
        </option>
        <option value="TGP" {{ old('kode_unit', old('unit_kerja')) == 'TGP' ? 'selected' : '' }}>
            [TGP] Jurusan Teknik Grafika Penerbitan
        </option>
        <option value="AK" {{ old('kode_unit', old('unit_kerja')) == 'AK' ? 'selected' : '' }}>
            [AK] Jurusan Akuntansi
        </option>
        <option value="AN" {{ old('kode_unit', old('unit_kerja')) == 'AN' ? 'selected' : '' }}>
            [AN] Jurusan Administrasi Niaga
        </option>
        <option value="LKP" {{ old('kode_unit', old('unit_kerja')) == 'LKP' ? 'selected' : '' }}>
            [LKP] Unit Perlengkapan
        </option>
        <option value="KEU" {{ old('kode_unit', old('unit_kerja')) == 'KEU' ? 'selected' : '' }}>
            [KEU] Unit Keuangan
        </option>
        <option value="REN" {{ old('kode_unit', old('unit_kerja')) == 'REN' ? 'selected' : '' }}>
            [REN] Subbagian Perencanaan &amp; Anggaran
        </option>
        <option value="PPBJ" {{ old('kode_unit', old('unit_kerja')) == 'PPBJ' ? 'selected' : '' }}>
            Unit Pengadaan Barang dan Jasa
        </option>
        <option value="PPK" {{ old('kode_unit', old('unit_kerja')) == 'PPK' ? 'selected' : '' }}>
            [PPK] Pejabat Pembuat Komitmen
        </option>
        <option value="PST" {{ old('kode_unit', old('unit_kerja')) == 'PST' ? 'selected' : '' }}>
            [PST] Pusat Komputer &amp; TI
        </option>
        <option value="B1" {{ old('kode_unit', old('unit_kerja')) == 'B1' ? 'selected' : '' }}>
            [B1] Bidang I (Akademik)
        </option>
        <option value="B2" {{ old('kode_unit', old('unit_kerja')) == 'B2' ? 'selected' : '' }}>
            [B2] Bidang II (Umum dan Keuangan)
        </option>
        <option value="B3" {{ old('kode_unit', old('unit_kerja')) == 'B3' ? 'selected' : '' }}>
            [B3] Bidang III (Kemahasiswaan)
        </option>
    </select>

    @error('kode_unit')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
    @error('unit_kerja')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>
