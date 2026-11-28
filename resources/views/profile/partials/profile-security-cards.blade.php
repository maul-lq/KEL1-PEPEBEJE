{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade kartu kanan halaman profil berisi toggle pengingat email, penautan akun Google OAuth, tombol ubah password, dan hapus akun.
--}}
<div class="flex flex-col gap-[39px]">
    {{-- REMINDER EMAIL --}}
    <div x-data="profileReminderToggle"
         data-enabled="{{ ($user->reminder_email_aktif ?? true) ? '1' : '0' }}"
         data-url="{{ route('profile.reminder-email') }}"
         class="rounded-[20px] border border-[rgba(120,120,120,0.5)] bg-white px-[34px] pb-[26px] pt-[28px] shadow-sm">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <svg class="size-9 shrink-0 text-black" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
                <h3 class="text-2xl font-semibold text-black">Reminder Email</h3>
            </div>

            {{-- TOGGLE REMINDER --}}
            <button
                type="button"
                role="switch"
                :aria-checked="enabled.toString()"
                :disabled="saving"
                @click="toggle()"
                :class="[enabled ? 'bg-[#0088E8]' : 'bg-gray-300', saving ? 'opacity-60 cursor-wait' : 'cursor-pointer']"
                class="relative inline-block h-6 w-12 shrink-0 overflow-hidden rounded-full transition-colors duration-200 ease-in-out focus:outline-none"
            >
                <span
                    class="absolute top-0.5 left-0.5 block h-5 w-5 rounded-full bg-white shadow-md transition-transform duration-200 ease-in-out"
                    :class="enabled ? 'translate-x-6' : 'translate-x-0'"
                ></span>
            </button>
        </div>
        <p class="mt-6 text-[17px] text-[#4A4A4A]">Aktifkan pengingat dan pemberitahuan pengadaan ke email Anda.</p>
        <div class="mt-5 flex items-center gap-4 rounded-[10px] border border-[#B0CBE6] bg-[#E8F5FD] px-[26px] py-[18px]">
            <svg class="size-8 shrink-0 text-black" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M3 8l7.89 5.26a2 2 0 002.22 0L21 8M5 19h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v10a2 2 0 002 2z"/></svg>
            <div class="min-w-0">
                <a href="mailto:{{ $user->email }}" class="block truncate text-base text-black font-medium">{{ $user->email }}</a>
                <div class="flex items-center gap-2 text-sm font-bold"
                     :class="enabled ? 'text-[#087F79]' : 'text-amber-700'">
                    <span class="size-2 rounded-full" :class="enabled ? 'bg-[#087F79]' : 'bg-amber-500'"></span>
                    <span x-text="enabled ? 'Aktif mengirim pengingat ke email' : 'Pengingat email dijeda'"></span>
                </div>
            </div>
        </div>
        <p x-show="feedback"
           x-cloak
           x-text="feedback"
           class="mt-3 text-xs font-medium"
           :class="feedbackError ? 'text-rose-600' : 'text-emerald-700'"></p>
    </div>

    {{-- KONEKSI AKUN GOOGLE (GOOGLE OAUTH) --}}
    <div class="rounded-[20px] border border-[rgba(120,120,120,0.5)] bg-white px-[34px] py-[30px] shadow-sm">
        <div class="flex items-center justify-between gap-4">
            <div class="flex items-center gap-4">
                <svg class="size-8 shrink-0" viewBox="0 0 24 24">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                </svg>
                <h3 class="text-2xl font-semibold text-black">Akun Google</h3>
            </div>
            @if($user->isGoogleLinked())
                <div class="inline-flex items-center gap-2 rounded-full bg-[#E6F4EA] px-3 py-1 text-sm font-bold text-[#137333]">
                    <span class="size-2 rounded-full bg-[#137333]"></span>
                    Terhubung
                </div>
            @else
                <div class="inline-flex items-center gap-2 rounded-full bg-gray-100 px-3 py-1 text-sm font-semibold text-gray-500">
                    <span class="size-2 rounded-full bg-gray-400"></span>
                    Belum Terhubung
                </div>
            @endif
        </div>

        @if($user->isGoogleLinked())
            <p class="mt-4 text-[17px] text-[#4A4A4A]">
                Akun Google Anda terhubung untuk masuk sekali klik.
            </p>

            <div class="mt-5 flex flex-wrap items-center justify-between gap-4 rounded-[10px] border border-[#B0CBE6] bg-[#E8F5FD] px-[26px] py-[18px]">
                <div class="flex items-center gap-4 min-w-0">
                    @if($user->google_avatar)
                        <img src="{{ $user->google_avatar }}" alt="Google Avatar" class="size-10 shrink-0 rounded-full object-cover border border-gray-200">
                    @else
                        <svg class="size-9 shrink-0 text-[#0088E8]" fill="currentColor" viewBox="0 0 24 24"><path d="M12 2C6.48 2 2 6.48 2 12s4.48 10 10 10 10-4.48 10-10S17.52 2 12 2zm0 3c1.66 0 3 1.34 3 3s-1.34 3-3 3-3-1.34-3-3 1.34-3 3-3zm0 14.2c-2.5 0-4.71-1.28-6-3.22.03-1.99 4-3.08 6-3.08 1.99 0 5.97 1.09 6 3.08-1.29 1.94-3.5 3.22-6 3.22z"/></svg>
                    @endif
                    <div class="min-w-0">
                        <div class="truncate text-base font-medium text-black">{{ $user->google_email ?? $user->email }}</div>
                        <div class="text-xs text-gray-500">
                            Ditautkan pada {{ $user->google_linked_at ? $user->google_linked_at->translatedFormat('d M Y, H:i') : 'Sebelumnya' }}
                        </div>
                    </div>
                </div>

                <form action="{{ route('profile.google.unlink') }}" method="POST" data-confirm="Apakah Anda yakin ingin memutuskan tautan akun Google ini? Anda nantinya hanya dapat masuk menggunakan password akun lokal." class="shrink-0">
                    @csrf
                    <button type="submit" class="flex h-10 items-center justify-center rounded-[5px] border border-red-200 bg-white px-4 text-sm font-semibold text-red-600 hover:bg-red-50 transition-colors">
                        Putuskan Tautan
                    </button>
                </form>
            </div>
        @else
            <p class="mt-4 text-[17px] text-[#4A4A4A]">
                Hubungkan akun Google untuk masuk sekali klik.
            </p>

            <a href="{{ route('profile.google.link') }}" class="mt-5 inline-flex h-11 w-full sm:w-auto items-center justify-center gap-3 rounded-[8px] border border-[#D2D2D2] bg-white px-6 text-base font-semibold text-black shadow-sm hover:bg-gray-50 transition-colors">
                <svg class="size-5 shrink-0" viewBox="0 0 24 24">
                    <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z"/>
                    <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z"/>
                    <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.06H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.94l2.85-2.22.81-.63z"/>
                    <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.06l3.66 2.84c.87-2.6 3.3-4.52 6.16-4.52z"/>
                </svg>
                Hubungkan Akun Google
            </a>
        @endif
    </div>

    {{-- UBAH PASSWORD --}}
    <div class="rounded-[20px] border border-[rgba(120,120,120,0.5)] bg-white px-[34px] py-[30px] shadow-sm flex gap-[30px]">
        <svg class="size-8 text-black mt-1 shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
        <div>
            <h3 class="text-2xl font-semibold text-black">Ubah Password</h3>
            <button @click="passwordModalOpen = true" type="button" class="mt-5 flex h-10 w-[245px] items-center justify-between rounded-[5px] border border-[#B0CBE6] bg-white px-4 text-base font-semibold text-[#3B82F6] hover:bg-[#E8F5FD] transition-colors">
                Ubah Password
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
            </button>
        </div>
    </div>

    {{-- HAPUS AKUN --}}
    <div class="rounded-[20px] border border-[rgba(120,120,120,0.5)] bg-[#FFF2F2] px-[34px] py-[30px] shadow-sm flex flex-wrap items-center gap-x-[30px] gap-y-4">
        <svg class="size-8 text-[#F00] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
        <div class="flex min-w-0 flex-1 flex-wrap items-end justify-between gap-4">
            <div>
                <h3 class="text-2xl font-semibold text-[#F00]">Hapus Akun</h3>
                <p class="mt-2 text-[17px] text-[#E97474]">Tindakan ini tidak dapat dibatalkan.</p>
            </div>
            <button @click="deleteAccountModalOpen = true" type="button" class="flex h-[47px] w-[167px] items-center justify-center gap-3 rounded-[10px] border border-[rgba(120,120,120,0.5)] bg-[#FFE4E4] text-base font-semibold text-[#F00] hover:brightness-95 transition-all">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                Hapus Akun
            </button>
        </div>
    </div>
</div>
