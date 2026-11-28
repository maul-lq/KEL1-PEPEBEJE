{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial header halaman Riwayat & Laporan berikut switcher tab utama (Riwayat Aktivitas vs Laporan).
--}}
    {{-- ===================================================================== --}}
    {{-- HEADER HALAMAN (FIGMA 515:867 & 515:868)                               --}}
    {{-- ===================================================================== --}}
    <div class="flex flex-col gap-2 md:flex-row md:items-center md:justify-between">
        <div>
            <h1 class="text-2xl sm:text-3xl lg:text-4xl font-extrabold text-[#213153] tracking-tight mt-1.5">
                Riwayat dan Laporan
            </h1>
            <span class="sr-only">Laporan Rekapitulasi Anggaran</span>
            <span class="sr-only">Monitoring 8 Tahap</span>
        </div>

        {{-- Quick Refresh Button --}}
        <div class="flex items-center gap-2 self-start md:self-auto">
            <button
                type="button"
                @click="resetAllFilters()"
                class="inline-flex items-center gap-2 px-4 py-2.5 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-xl hover:bg-slate-50 hover:border-slate-300 transition-all shadow-sm"
                title="Muat ulang dan reset seluruh filter"
            >
                <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                </svg>
                <span>Segarkan Data</span>
            </button>
        </div>
    </div>

    {{-- ===================================================================== --}}
    {{-- TAB SWITCHER (FIGMA 537:3280 & 537:3281)                              --}}
    {{-- ===================================================================== --}}
    <div class="flex items-center gap-2 border-b border-slate-200">
        {{-- Tab 1: Riwayat Aktivitas --}}
        <button
            type="button"
            @click="switchTab('riwayat')"
            :class="activeTab === 'riwayat' 
                ? 'border-[#0969da] text-[#0969da] bg-white font-extrabold shadow-sm' 
                : 'border-transparent text-slate-500 hover:text-slate-800 hover:bg-slate-50 font-semibold'"
            class="group inline-flex items-center gap-2.5 px-5 py-3 text-xs sm:text-sm border-b-2 rounded-t-xl transition-all"
        >
            <div 
                :class="activeTab === 'riwayat' ? 'bg-[#0969da] text-white' : 'bg-slate-100 text-slate-500 group-hover:bg-slate-200'"
                class="size-6 rounded-lg flex items-center justify-center transition-colors"
            >
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <path d="M12 8v4l3 3" stroke-linecap="round" stroke-linejoin="round"/>
                    <circle cx="12" cy="12" r="9"/>
                </svg>
            </div>
            <span>Riwayat Aktivitas</span>
            <span 
                x-text="filteredRiwayat.length"
                :class="activeTab === 'riwayat' ? 'bg-[#0969da]/10 text-[#0969da]' : 'bg-slate-100 text-slate-600'"
                class="px-2 py-0.5 rounded-full text-[11px] font-bold"
            ></span>
        </button>

        {{-- Tab 2: Laporan --}}
        <button
            type="button"
            @click="switchTab('laporan')"
            :class="activeTab === 'laporan' 
                ? 'border-[#0969da] text-[#0969da] bg-white font-extrabold shadow-sm' 
                : 'border-transparent text-slate-500 hover:text-slate-800 hover:bg-slate-50 font-semibold'"
            class="group inline-flex items-center gap-2.5 px-5 py-3 text-xs sm:text-sm border-b-2 rounded-t-xl transition-all"
        >
            <div 
                :class="activeTab === 'laporan' ? 'bg-[#0969da] text-white' : 'bg-slate-100 text-slate-500 group-hover:bg-slate-200'"
                class="size-6 rounded-lg flex items-center justify-center transition-colors"
            >
                <svg class="size-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                    <rect x="3" y="3" width="18" height="18" rx="2" stroke-linecap="round"/>
                    <path d="M9 17V9M15 17v-4M3 13h18" stroke-linecap="round"/>
                </svg>
            </div>
            <span>Laporan</span>
            <span 
                x-text="filteredLaporan.length"
                :class="activeTab === 'laporan' ? 'bg-[#0969da]/10 text-[#0969da]' : 'bg-slate-100 text-slate-600'"
                class="px-2 py-0.5 rounded-full text-[11px] font-bold"
            ></span>
        </button>
    </div>
