{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk kerangka vertikal sidebar kiri SIM-PBJ lengkap dengan
              backdrop seluler, tombol buka/tutup bilah sisi, dekorasi gelombang SVG Figma,
              dan penyematan menu navigasi `sidebar-menu`.
--}}
{{--
  Partial Kerangka Sidebar Vertikal (`layouts.partials.sidebar`).

  Tujuan: memisahkan struktur kontainer `<aside>` dan gelombang dekoratif dari daftar item menu
          serta komponen topbar agar tata letak induk tetap ringkas.
  Parameter: Menggunakan state Alpine `sidebarExpanded` dan `mobileSidebarOpen` dari `appShell`.
  Nilai kembali: Markup HTML bilah sisi navigasi kiri penuh dari atas ke bawah.
  Contoh pemanggilan: `@include('layouts.partials.sidebar')`
--}}
    <!-- Mobile Sidebar Backdrop Overlay -->
    <div x-show="mobileSidebarOpen"
         @click="mobileSidebarOpen = false"
         x-cloak
         x-transition:enter="transition-opacity ease-linear duration-200"
         x-transition:enter-start="opacity-0"
         x-transition:enter-end="opacity-100"
         x-transition:leave="transition-opacity ease-linear duration-200"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed inset-0 z-30 bg-slate-900/50 backdrop-blur-xs md:hidden"></div>

    <!-- 1. KOLOM KIRI: VERTICAL NAVBAR PENUH DARI ATAS KE BAWAH (FIGMA 484:3808) -->
    <aside id="vertical-navbar"
           data-node-id="484:3808"
           class="fixed inset-y-0 left-0 z-40 flex h-screen shrink-0 flex-col overflow-hidden bg-[#213153] pb-5 shadow-xl transition-all duration-300 md:sticky md:top-0 md:h-screen"
           :class="{
               'w-80 px-1': sidebarExpanded,
               'w-16 items-center px-1': !sidebarExpanded,
               'translate-x-0': mobileSidebarOpen,
               '-translate-x-full md:translate-x-0': !mobileSidebarOpen
           }">

    <!-- Header Sidebar (Tinggi presisi 73px sejajar Top Banner Figma 348:1913 & 484:3391) -->
    <div class="relative z-10 flex h-[73px] w-full shrink-0 items-center justify-between px-3.5">
        <a href="{{ route('dashboard') }}" x-show="sidebarExpanded" x-cloak class="flex shrink-0 items-center">
            <img src="{{ asset('favicon.ico') }}" alt="Logo SIM-PBJ" class="size-[45px] rounded-full object-contain">
        </a>
        <button @click="window.innerWidth < 768 ? (mobileSidebarOpen = false) : (sidebarExpanded = !sidebarExpanded)"
                type="button"
                title="Buka/Tutup Sidebar"
                :class="{ 'ml-auto': sidebarExpanded, 'mx-auto': !sidebarExpanded }"
                class="flex size-9 items-center justify-center rounded-xl text-slate-100 hover:bg-white/10 transition-colors cursor-pointer">
            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                <path stroke-linecap="round" stroke-linejoin="round" d="M4 6h16M4 12h16M4 18h16" />
            </svg>
        </button>
    </div>

    <!-- Garis Pembatas Atas (Line 3 tepat di y=73px sejajar garis bawah Top Banner) -->
    <div class="relative z-10 mx-3 mb-4 h-px w-[calc(100%-1.5rem)] shrink-0 bg-white/15"></div>

    @include('layouts.partials.sidebar-menu')

    <!-- DEKORASI UNIK GELOMBANG NAVBAR BIRU (FIGMA ELLIPSE 4 & ELLIPSE 5 / FRAME 29) -->
    <div class="pointer-events-none absolute bottom-[-224px] h-[572.5px] w-[1078.4px] select-none transition-all duration-300 ease-in-out z-0"
         :class="sidebarExpanded ? 'left-[-391px]' : 'left-[-396px]'"
         id="sidebar-frame-29"
         aria-hidden="true">
        <!-- Ellipse 5 (Figma node-id: 348:1895 / 359:2271) -->
        <div class="absolute h-[344px] left-[142px] top-[103px] w-[637px]" data-node-id="348:1895" data-name="Ellipse 5">
            <div class="sidebar-wave-outer absolute">
                <img src="{{ asset('images/sidebar/ellipse-5.svg') }}" alt="" class="block max-w-none size-full pointer-events-none select-none">
            </div>
        </div>
        <!-- Ellipse 4 (Figma node-id: 348:1896 / 359:2272) -->
        <div class="absolute h-[450.4px] left-0 top-0 w-[1078.4px]" data-node-id="348:1896" data-name="Ellipse 4">
            <div class="sidebar-wave-inner absolute">
                <img src="{{ asset('images/sidebar/ellipse-4.svg') }}" alt="" class="block max-w-none size-full pointer-events-none select-none">
            </div>
        </div>
    </div>
    </aside>
