{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade kumpulan field input identitas pegawai dan kata sandi dengan toggle visibilitas pada formulir registrasi.
--}}
<!-- NIP Pegawai -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        NIP Pegawai <span class="text-red-600">*</span>
    </span>
    <input
        type="text"
        name="nip"
        value="{{ old('nip') }}"
        placeholder="Contoh: 199001012020011001"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('nip')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Username -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Username <span class="text-red-600">*</span>
    </span>
    <input
        type="text"
        name="username"
        value="{{ old('username') }}"
        placeholder="Contoh: budi_santoso"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('username')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Nama Lengkap -->
<label class="flex flex-col gap-[8px] sm:col-span-2">
    <span class="text-base font-medium text-black">
        Nama Lengkap <span class="text-red-600">*</span>
    </span>
    <input
        type="text"
        name="nama"
        value="{{ old('nama') }}"
        placeholder="Contoh: Budi Santoso"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('nama')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Email Kampus / Resmi -->
<label class="flex flex-col gap-[8px] sm:col-span-2">
    <span class="text-base font-medium text-black">
        Email Kampus / Resmi <span class="text-red-600">*</span>
    </span>
    <input
        type="email"
        name="email"
        value="{{ old('email') }}"
        placeholder="nama@instansi.ac.id"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('email')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

@include('auth.partials.register-unit-select')

<!-- Jabatan Kedinasan -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Jabatan Struktural / Akademik <span class="text-red-600">*</span>
    </span>
    <input
        type="text"
        name="jabatan"
        value="{{ old('jabatan') }}"
        placeholder="Masukkan jabatan"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('jabatan')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Nomor HP / WhatsApp -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Nomor HP / WhatsApp <span class="text-red-600">*</span>
    </span>
    <input
        type="tel"
        name="no_hp"
        value="{{ old('no_hp', old('phone')) }}"
        placeholder="08xxxxxxxxxxx"
        required
        class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[22px] text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6]"
    />
    @error('no_hp')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Password -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Password <span class="text-red-600">*</span>
    </span>
    <div class="relative flex items-center">
        <input
            name="password"
            :type="showPassword ? 'text' : 'password'"
            placeholder="Minimal 6 karakter"
            minlength="6"
            required
            class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] pl-[22px] pr-14 text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6] [&::-ms-reveal]:hidden"
        />
        <button
            type="button"
            @click="showPassword = !showPassword"
            :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
            class="absolute right-[22px] flex items-center justify-center text-[#787878] hover:text-black transition-colors"
        >
            <template x-if="showPassword">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .698 10.747 10.747 0 0 1-5.003 5.487"/>
                    <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/>
                    <path d="M17.479 17.499A10.75 10.75 0 0 1 12 19c-4.664 0-8.8-2.903-10.938-6.65a1 1 0 0 1 0-.7 10.733 10.733 0 0 1 3.528-4.238"/>
                    <line x1="2" x2="22" y1="2" y2="22"/>
                </svg>
            </template>
            <template x-if="!showPassword">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
            </template>
        </button>
    </div>
    @error('password')
        <span class="text-xs text-rose-600 font-medium">{{ $message }}</span>
    @enderror
</label>

<!-- Konfirmasi Password -->
<label class="flex flex-col gap-[8px]">
    <span class="text-base font-medium text-black">
        Konfirmasi Password <span class="text-red-600">*</span>
    </span>
    <div class="relative flex items-center">
        <input
            name="password_confirmation"
            :type="showPasswordConfirm ? 'text' : 'password'"
            placeholder="Ulangi password"
            required
            class="h-[55px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] pl-[22px] pr-14 text-base text-black outline-none placeholder:text-[#AAA] focus:border-[#3B82F6] [&::-ms-reveal]:hidden"
        />
        <button
            type="button"
            @click="showPasswordConfirm = !showPasswordConfirm"
            :aria-label="showPasswordConfirm ? 'Sembunyikan password' : 'Tampilkan password'"
            class="absolute right-[22px] flex items-center justify-center text-[#787878] hover:text-black transition-colors"
        >
            <template x-if="showPasswordConfirm">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .698 10.747 10.747 0 0 1-5.003 5.487"/>
                    <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242"/>
                    <path d="M17.479 17.499A10.75 10.75 0 0 1 12 19c-4.664 0-8.8-2.903-10.938-6.65a1 1 0 0 1 0-.7 10.733 10.733 0 0 1 3.528-4.238"/>
                    <line x1="2" x2="22" y1="2" y2="22"/>
                </svg>
            </template>
            <template x-if="!showPasswordConfirm">
                <svg class="size-5" xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M2.062 12.348a1 1 0 0 1 0-.696 10.75 10.75 0 0 1 19.876 0 1 1 0 0 1 0 .696 10.75 10.75 0 0 1-19.876 0"/>
                    <circle cx="12" cy="12" r="3"/>
                </svg>
            </template>
        </button>
    </div>
</label>
