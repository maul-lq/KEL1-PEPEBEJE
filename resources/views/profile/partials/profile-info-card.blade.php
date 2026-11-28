{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade kartu kiri halaman profil yang menampilkan biodata pegawai, tombol buka modal edit profil, serta formulir unggah/hapus foto profil.
--}}
<div class="rounded-[20px] border border-[rgba(120,120,120,0.5)] bg-white px-6 py-8 sm:px-[38px] sm:pb-10 sm:pt-[35px] shadow-sm">
    {{-- HEADER AVATAR & NAMA --}}
    <div class="flex flex-wrap items-center gap-8">
        <div class="relative size-[103px] sm:size-[125px] shrink-0">
            @if($user->foto_profil)
                <img src="{{ asset('storage/' . $user->foto_profil) }}?v={{ time() }}" alt="{{ $user->nama }}" class="size-full rounded-full object-cover border border-slate-200" />
            @else
                <div class="flex size-full items-center justify-center rounded-full bg-[#0088E8] text-4xl font-bold text-white shadow-inner">
                    {{ strtoupper(substr($user->nama ?? 'U', 0, 1)) }}
                </div>
            @endif
        </div>
        <div>
            <h2 class="text-[32px] sm:text-[40px] font-semibold leading-tight text-black">{{ $user->nama }}</h2>
            <p class="mt-1 text-lg font-medium text-black">{{ $user->username ?? strtolower(str_replace(' ', '', $user->nama)) }}</p>
            <span class="mt-1 inline-block rounded-[10px] bg-[#B0CBE6] px-[13px] py-[3px] text-[15px] font-medium text-[#0969DA] uppercase">
                {{ $user->roleEntity?->label ?? 'Pengguna' }}
            </span>
        </div>
    </div>

    <hr class="my-[33px] border-[rgba(170,170,170,0.5)]" />

    {{-- INFORMASI UMUM --}}
    <div class="flex items-center gap-[18px] text-2xl font-medium text-[#3F3F3F]">
        <svg class="size-7" fill="currentColor" viewBox="0 0 20 20">
            <path fill-rule="evenodd" d="M10 9a3 3 0 100-6 3 3 0 000 6zm-7 9a7 7 0 1114 0H3z" clip-rule="evenodd"/>
        </svg>
        Informasi Umum
    </div>

    <div class="mt-[30px] grid gap-x-[95px] gap-y-[25px] md:grid-cols-2">
        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Nama Lengkap</span>
            <input readOnly value="{{ $user->nama }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Username</span>
            <input readOnly value="{{ $user->username ?? '-' }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">NIP</span>
            <input readOnly value="{{ $user->nip ?? '-' }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Nomor HP / WhatsApp</span>
            <input readOnly value="{{ $user->no_hp ?? '-' }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Email</span>
            <input readOnly value="{{ $user->email }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Unit Kerja / Jurusan</span>
            <input readOnly value="{{ $user->unit->nama_unit ?? $user->kode_unit ?? '-' }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        <label class="flex flex-col gap-2">
            <span class="text-[15px] font-medium text-black">Jabatan</span>
            <input readOnly value="{{ $user->jabatan ?? '-' }}" class="h-[34px] w-full rounded-[5px] border border-[#D2D2D2] bg-[#F5F6FF] px-[14px] text-[13px] text-[#4A4A4A] outline-none" />
        </label>

        {{-- TOMBOL EDIT PROFIL --}}
        <div class="flex items-end justify-end md:col-start-2">
            <button @click="editModalOpen = true" type="button" class="flex h-11 items-center gap-2.5 rounded-[6px] border border-[#B0CBE6] bg-[#E8F5FD] px-[18px] text-[15px] font-semibold text-[#3B82F6] hover:bg-[#dbeffd] transition-all shadow-sm">
                <svg class="size-5 shrink-0 text-[#3B82F6]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M12 20h9"/>
                    <path d="M16.5 3.5a2.121 2.121 0 0 1 3 3L7 19l-4 1 1-4L16.5 3.5z"/>
                </svg>
                Edit Profil
            </button>
        </div>
    </div>

    <hr class="my-[28px] border-[rgba(170,170,170,0.5)]" />

    {{-- FOTO PROFIL UPLOAD --}}
    <div class="flex items-center gap-[19px] text-base font-medium text-black">
        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 9a2 2 0 012-2h.93a2 2 0 001.664-.89l.812-1.22A2 2 0 0110.07 4h3.86a2 2 0 011.664.89l.812 1.22A2 2 0 0018.07 7H19a2 2 0 012 2v9a2 2 0 01-2 2H5a2 2 0 01-2-2V9z"/><path stroke-linecap="round" stroke-linejoin="round" d="M15 13a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
        Foto Profil
    </div>

    <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data" class="mt-4 flex items-start gap-8" x-data="profilePhotoUpload">
        @csrf
        @method('PUT')
        <input type="hidden" name="nama" value="{{ $user->nama }}">
        <input type="hidden" name="email" value="{{ $user->email }}">

        <div class="size-[58px] shrink-0 rounded-full overflow-hidden bg-slate-100 border border-slate-200">
            @if($user->foto_profil)
                <img src="{{ asset('storage/' . $user->foto_profil) }}?v={{ time() }}" alt="" class="size-full object-cover" />
            @else
                <div class="flex size-full items-center justify-center bg-[#0088E8] text-xl font-bold text-white">
                    {{ strtoupper(substr($user->nama ?? 'U', 0, 1)) }}
                </div>
            @endif
        </div>

        <div>
            <p class="text-xs font-medium text-[#AAA]">JPG, PNG (Maks. 2MB)</p>
            <div class="mt-[10px] flex items-center gap-4">
                <label class="flex h-[30px] cursor-pointer items-center gap-2 rounded-[5px] border border-[#B0CBE6] bg-white px-3 text-xs font-bold text-[#3B82F6] hover:bg-[#E8F5FD] transition-colors">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-8l-4-4m0 0L8 8m4-4v12"/></svg>
                    <span x-text="photoName ? photoName : 'Ubah Foto'"></span>
                    <input type="file" name="foto_profil" accept="image/*" @change="photoName = $event.target.files[0]?.name; $nextTick(() => $el.form.submit())" class="sr-only" />
                </label>

                @if($user->foto_profil)
                    <button type="submit" name="hapus_foto" value="1" class="flex size-[30px] items-center justify-center rounded-[5px] border border-[#B0CBE6] bg-white text-[#F00] hover:bg-red-50 transition-colors" title="Hapus foto">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                    </button>
                @endif
            </div>
            @error('foto_profil')
                <p class="mt-2 text-xs font-semibold text-rose-600">{{ $message }}</p>
            @enderror
        </div>
    </form>
</div>
