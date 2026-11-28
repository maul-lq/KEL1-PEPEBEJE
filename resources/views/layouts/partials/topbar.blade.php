{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Top Banner header aplikasi SIM-PBJ mencakup tombol drawer
              seluler, logo SIM-PBJ, pop-over lonceng notifikasi real-time (`headerNotificationBar`),
              dan dropdown profil mini beserta tombol logout.
--}}
{{--
  Partial Top Banner & Pop-Over Header (`layouts.partials.topbar`).

  Tujuan: memisahkan seluruh elemen bar atas (brand, tombol lonceng, popup notifikasi ringkas,
          dan popup profil akun) agar `layouts/app.blade.php` tetap rapi dan mudah dinavigasi.
  Parameter:
    - `$unreadHeaderCount` (int) : hitungan awal badge belum terbaca.
    - `$headerNotifPayloads` (Collection|array) : maksimal 8 notifikasi terbaru untuk pop-over.
  Nilai kembali: Elemen `<header id="top-banner">` lengkap.
  Contoh pemanggilan: `@include('layouts.partials.topbar')`
--}}
        <!-- TOP BANNER HEADER (FIGMA NODE 484:3391 - FRAME 133) -->
        <header id="top-banner"
                data-node-id="484:3391"
                class="sticky top-0 z-30 flex h-[73px] w-full shrink-0 items-center justify-between border-b border-slate-200/80 bg-white pl-[15px] pr-0 shadow-[0px_2px_2px_rgba(0,0,0,0.08)]">

            <!-- Kiri: Hamburger Mobile + Logo & Teks SIM-PBJ (Figma 484:3392) -->
            <div class="flex items-center gap-3">
                @auth
                <button @click="mobileSidebarOpen = !mobileSidebarOpen"
                        type="button"
                        title="Buka Menu Navigasi"
                        class="flex size-9 items-center justify-center rounded-lg text-[#213153] hover:bg-slate-100 transition-colors md:hidden cursor-pointer">
                    <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
                    </svg>
                </button>
                @endauth

                <a href="{{ route('dashboard') }}" class="flex items-center gap-3.5 group" data-node-id="484:3392">
                    <img src="{{ asset('favicon.ico') }}" alt="Logo SIM-PBJ" class="size-[44px] sm:size-[53px] rounded-full object-contain transition-transform group-hover:scale-105">
                    <span class="font-iceland text-[32px] sm:text-[40px] font-normal tracking-normal text-black group-hover:text-[#213153] transition-colors leading-none">
                        SIM-PBJ
                    </span>
                </a>
            </div>

            <!-- Kanan: Unit - Profil dan Notif (Figma 751:7821 & Popups 751:7822) -->
            @auth
            <div class="relative flex h-full items-center gap-[18px] sm:gap-[26px]"
                 data-node-id="751:7821"
                 x-data="headerNotificationBar"
                 data-unread-count="{{ $unreadHeaderCount }}"
                 data-initial-items='@json($headerNotifPayloads)'
                 @notification-updated.window="fetchTerbaru()"
                 @click.outside="closeMenus()"
                 @keydown.escape.window="closeMenus()">

                <!-- Tombol Lonceng Notifikasi (Figma 751:7798) -->
                <button @click="toggleNotif()"
                        type="button"
                        title="Notifikasi"
                        data-node-id="751:7798"
                        class="relative flex size-9 items-center justify-center rounded-full transition-colors hover:bg-slate-100 focus:outline-none cursor-pointer">
                    <!-- State Aktif (Solid Biru #3B82F6 seperti Variant3/Variant4 Figma) -->
                    <svg x-show="openNotif" x-cloak class="size-[22px] text-[#3b82f6]" viewBox="0 0 24 24" fill="currentColor">
                        <path d="M12 2a2 2 0 0 0-2 2v.34A7.002 7.002 0 0 0 5 11v3.586l-1.707 1.707A1 1 0 0 0 4 18h16a1 1 0 0 0 .707-1.707L19 14.586V11a7.002 7.002 0 0 0-5-6.66V4a2 2 0 0 0-2-2zm-2.5 17a2.5 2.5 0 0 0 5 0h-5z"/>
                    </svg>
                    <!-- State Default (Outline Hitam seperti Default/Variant2 Figma) -->
                    <svg x-show="!openNotif" class="size-[22px] text-black" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                    </svg>

                    <!-- Titik Unread Badge Dinamis -->
                    <template x-if="unreadCount > 0 && !openNotif">
                        <span class="absolute top-1 right-1 flex size-2.5">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-[#3b82f6] opacity-75"></span>
                            <span class="relative inline-flex size-2.5 rounded-full bg-[#3b82f6] ring-2 ring-white"></span>
                        </span>
                    </template>
                </button>

                <!-- Tombol Mini Profil + Garis Pemisah Vertikal (Figma 751:7814) -->
                <button @click="toggleProfile()"
                        type="button"
                        data-node-id="751:7814"
                        class="relative flex h-[73px] sm:w-[265px] items-center gap-3.5 bg-white px-4 hover:bg-slate-50/80 transition-colors focus:outline-none cursor-pointer">
                    <!-- Garis Pemisah Vertikal Kiri (Figma Line 5 - 751:7820) -->
                    <span class="absolute left-0 top-[14px] bottom-[14px] w-px bg-[#C4C4C4]" aria-hidden="true"></span>

                    <!-- Avatar Mini 45x45 (Figma Ellipse 6 - 751:7816) -->
                    <span class="flex size-[42px] sm:size-[45px] shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#213153] text-sm font-bold text-white shadow-xs">
                        @if(Auth::user()->foto_profil)
                            <img src="{{ asset('storage/' . Auth::user()->foto_profil) }}" alt="{{ Auth::user()->nama }}" class="size-full object-cover">
                        @else
                            {{ strtoupper(substr(Auth::user()->nama ?? 'U', 0, 1)) }}
                        @endif
                    </span>

                    <!-- Nama & Unit/Bidang (Figma 751:7817 & 751:7818) -->
                    <span class="hidden min-w-0 flex-1 text-left sm:block">
                        <span class="block truncate text-[15px] font-semibold leading-tight text-black">
                            {{ Auth::user()->nama }}
                        </span>
                        <span class="mt-0.5 block truncate text-[12px] font-normal leading-tight text-black">
                            {{ Auth::user()->unit->nama_unit ?? Auth::user()->jabatan ?? 'Pegawai' }}
                        </span>
                    </span>

                    <!-- Chevron Down (Figma Vector - 751:7819) -->
                    <svg class="size-4 shrink-0 text-black transition-transform duration-200"
                         :class="openProfile ? 'rotate-180' : ''"
                         fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 9l-7 7-7-7" />
                    </svg>
                </button>

                <!-- POPUP 1: MINI NOTIFIKASI (FIGMA NODE 751:7854 & 753:7964) -->
                <div x-show="openNotif"
                     x-cloak
                     data-node-id="751:7854"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                     x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                     class="absolute right-2 sm:right-3 top-[76px] z-50 w-[calc(100vw-1.5rem)] max-w-[400px] sm:w-[400px] rounded-[10px] border border-[#AAAAAA]/80 bg-white pt-[22px] pb-[12px] shadow-[0px_4px_12px_rgba(0,0,0,0.22)]">

                    <!-- Judul Notifikasi (Figma 751:7886) -->
                    <h3 class="px-[28px] text-[24px] font-semibold leading-tight text-black">
                        Notifikasi
                    </h3>

                    <!-- Baris Filter Tab ("Semua", "Belum Dibaca") & "Lihat Semua ->" -->
                    <div class="mt-2.5 flex items-center justify-between px-[28px]">
                        <div class="flex items-center gap-2">
                            <button type="button"
                                    @click="notifTab = 'semua'"
                                    :class="notifTab === 'semua' ? 'border-b-2 border-[#3b82f6] text-[#3b82f6] font-medium' : 'border-b-2 border-transparent text-black hover:text-[#3b82f6]'"
                                    class="px-[13px] py-[4px] text-[11px] transition-colors cursor-pointer">
                                Semua
                            </button>
                            <button type="button"
                                    @click="notifTab = 'belum_dibaca'"
                                    :class="notifTab === 'belum_dibaca' ? 'border-b-2 border-[#3b82f6] text-[#3b82f6] font-medium' : 'border-b-2 border-transparent text-black hover:text-[#3b82f6]'"
                                    class="px-[13px] py-[4px] text-[11px] transition-colors cursor-pointer">
                                Belum Dibaca
                            </button>
                        </div>

                        <a href="{{ route('notifikasi.index') }}"
                           class="rounded-full px-[10px] py-[4px] text-[11px] font-normal text-black hover:text-[#3b82f6] transition-colors whitespace-nowrap">
                            Lihat Semua &rarr;
                        </a>
                    </div>

                    <!-- Daftar Item Notifikasi Dinamis (Figma 753:7923) -->
                    <div class="mt-2 max-h-[420px] overflow-y-auto px-[10px] space-y-0.5">
                        <template x-for="item in displayedItems" :key="item.id">
                            <a :href="item.action_url"
                               class="flex min-h-[82px] items-center gap-[15px] rounded-[6px] bg-white px-[14px] py-[12px] hover:bg-slate-50 transition-colors">
                                <!-- Ikon Lingkaran Berwarna Sesuai Status -->
                                <span class="flex size-[48px] shrink-0 items-center justify-center rounded-full text-white shadow-2xs"
                                      :class="item.is_revisi ? 'bg-[#F3C635]' : (item.is_selesai ? 'bg-[#1CD000]' : 'bg-[#087AE6]')">
                                    <svg x-show="item.is_revisi" class="size-6" fill="none" stroke="currentColor" stroke-width="2.2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 10h10a5 5 0 015 5v2M3 10l4-4m-4 4l4 4" />
                                    </svg>
                                    <svg x-show="item.is_selesai && !item.is_revisi" class="size-6" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                                    </svg>
                                    <svg x-show="!item.is_revisi && !item.is_selesai" class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                                    </svg>
                                </span>

                                <!-- Teks Judul & Waktu -->
                                <div class="min-w-0 flex-1">
                                    <p class="line-clamp-2 text-[14px] sm:text-[15px] font-medium leading-snug"
                                       :class="!item.is_read ? 'text-black' : 'text-[#6e6e6e]'"
                                       x-text="item.judul"></p>
                                    <div class="mt-1 flex items-center gap-2 flex-wrap">
                                        <span class="text-[11px] font-semibold text-[#aaaaaa]" x-text="item.created_at_formatted || 'Baru saja'"></span>
                                        <span x-show="item.is_recurring"
                                              class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-[#0969da] border border-blue-200">
                                            Berkala
                                        </span>
                                    </div>
                                </div>

                                <!-- Titik Biru Belum Dibaca -->
                                <span x-show="!item.is_read" class="size-[10px] shrink-0 rounded-full bg-[#3b82f6]" title="Belum dibaca"></span>
                            </a>
                        </template>

                        <div x-show="displayedItems.length === 0" class="py-10 text-center text-xs text-slate-400"
                             x-text="notifTab === 'belum_dibaca' ? 'Tidak ada notifikasi yang belum dibaca.' : 'Belum ada notifikasi terbaru.'">
                        </div>
                    </div>
                </div>

                <!-- POPUP 2: PROFIL KECIL (FIGMA NODE 751:7823) -->
                <div x-show="openProfile"
                     x-cloak
                     data-node-id="751:7823"
                     x-transition:enter="transition ease-out duration-150"
                     x-transition:enter-start="opacity-0 scale-95 -translate-y-1"
                     x-transition:enter-end="opacity-100 scale-100 translate-y-0"
                     x-transition:leave="transition ease-in duration-100"
                     x-transition:leave-start="opacity-100 scale-100 translate-y-0"
                     x-transition:leave-end="opacity-0 scale-95 -translate-y-1"
                     class="absolute right-2 sm:right-3 top-[76px] z-50 w-[calc(100vw-1.5rem)] max-w-[400px] sm:w-[400px] rounded-[10px] border border-[#AAAAAA]/80 bg-white px-[28px] py-[22px] shadow-[0px_4px_12px_rgba(0,0,0,0.22)]">

                    <!-- Informasi Pengguna & Avatar Besar 90x90 (Figma 751:7853) -->
                    <div class="flex items-center justify-between gap-4">
                        <div class="min-w-0 flex-1">
                            <h4 class="truncate text-[22px] sm:text-[24px] font-semibold leading-tight text-black">
                                {{ Auth::user()->nama }}
                            </h4>
                            <p class="mt-1 truncate text-[16px] font-normal leading-snug text-black">
                                {{ Auth::user()->unit->nama_unit ?? Auth::user()->jabatan ?? 'Pegawai' }}
                            </p>
                            <span class="mt-2 inline-flex items-center justify-center rounded-full bg-[#5EB7EE]/50 px-[13px] py-[4px] text-[10px] font-normal text-black">
                                {{ Auth::user()->roleEntity?->label ?? 'Pengguna' }}
                            </span>
                        </div>

                        <!-- Avatar Foto Besar (Figma Ellipse 7 - 751:7838) -->
                        <div class="flex size-[80px] sm:size-[90px] shrink-0 items-center justify-center overflow-hidden rounded-full bg-[#213153] text-2xl font-bold text-white shadow-xs">
                            @if(Auth::user()->foto_profil)
                                <img src="{{ asset('storage/' . Auth::user()->foto_profil) }}" alt="{{ Auth::user()->nama }}" class="size-full object-cover">
                            @else
                                {{ strtoupper(substr(Auth::user()->nama ?? 'U', 0, 1)) }}
                            @endif
                        </div>
                    </div>

                    <!-- Garis Pembatas Horizontal (Figma Line 27 - 751:7839) -->
                    <div class="my-[18px] h-px w-full bg-[#CCCCCC]"></div>

                    <!-- Menu Aksi: Profil & Logout (Figma 751:7840 & 751:7845) -->
                    <div class="space-y-2">
                        <a href="{{ route('profile.index') }}"
                           class="flex items-center gap-[26px] rounded-lg px-[14px] py-2.5 text-[16px] font-normal text-black hover:bg-slate-50 transition-colors">
                            <svg class="size-[20px] shrink-0 text-black" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                <circle cx="12" cy="8" r="4" />
                                <path stroke-linecap="round" stroke-linejoin="round" d="M5 20c0-3.3 3.1-6 7-6s7 2.7 7 6" />
                            </svg>
                            <span>Profil Saya</span>
                        </a>

                        <form action="{{ route('logout') }}" method="POST">
                            @csrf
                            <button type="submit"
                                    class="flex w-full items-center gap-[26px] rounded-lg px-[14px] py-2.5 text-[16px] font-normal text-[#FF0000] hover:bg-rose-50/70 transition-colors cursor-pointer">
                                <svg class="size-[20px] shrink-0 text-[#FF0000]" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M10 17l-5-5m0 0l5-5m-5 5h11m-3 7h4a2 2 0 002-2V7a2 2 0 00-2-2h-4" />
                                </svg>
                                <span>Logout</span>
                            </button>
                        </form>
                    </div>
                </div>

            </div>
            @endauth
        </header>
