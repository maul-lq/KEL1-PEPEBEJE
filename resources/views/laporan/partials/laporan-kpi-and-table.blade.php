{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial 6 kartu ringkasan KPI, switcher sub-modul RBAC, tabel rincian data laporan,
              dan paginasi klien pada tab Laporan.
--}}
        {{-- 6 KARTU RINGKASAN KEUANGAN / SISTEM + TAB MODUL RBAC --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm space-y-4">
            <div class="flex flex-col gap-3">
                <div class="flex items-center gap-2">
                    <div class="size-7 rounded-lg bg-blue-50 text-[#0969da] flex items-center justify-center shrink-0">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <h2 class="text-base font-extrabold text-[#213153]" x-text="ringkasanTitle">
                        {{ $modularPayload['current_view']['ringkasan_title'] ?? 'Ringkasan Realisasi & Pengadaan' }}
                    </h2>
                </div>

                <template x-if="moduleTabs.length > 1">
                    <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 pt-3">
                        <template x-for="tab in moduleTabs" :key="'ringkasan-' + tab.key">
                            <button
                                type="button"
                                @click="switchModule(tab.key)"
                                :class="selectedModule === tab.key
                                    ? 'bg-[#0969da] text-white border-[#0969da] shadow-xs'
                                    : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-800'"
                                class="px-3 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer"
                                x-text="tab.label"
                            ></button>
                        </template>
                    </div>
                </template>
            </div>

            <template x-if="activeModuleKeys.length === 0">
                <div class="rounded-xl border border-slate-200 bg-slate-50/70 p-6 text-center">
                    <p class="text-sm font-bold text-slate-700">Belum ada modul laporan yang aktif pada akun Anda</p>
                    <p class="text-xs text-slate-500 mt-1">Hubungi Admin apabila peran Anda memerlukan akses laporan.</p>
                </div>
            </template>

            <div x-show="laporanCards.length > 0" class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                <template x-for="(card, cIdx) in laporanCards" :key="selectedModule + '-card-' + cIdx">
                    <div class="relative overflow-hidden rounded-xl border border-slate-200/80 bg-slate-50/50 p-4 hover:border-[#0969da]/40 hover:bg-white transition-all shadow-xs group">
                        <div class="flex items-center gap-3.5">
                            <div class="size-11 rounded-xl bg-white border border-slate-200/80 flex items-center justify-center text-[#0969da] shadow-xs group-hover:scale-105 transition-transform">
                                <svg class="size-5.5" fill="none" stroke="currentColor" stroke-width="1.8" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v12m-3-2.818l.879.659c1.171.879 3.07.879 4.242 0 1.172-.879 1.172-2.303 0-3.182C13.536 12.219 12.768 12 12 12c-.725 0-1.45-.22-2.003-.659-1.106-.879-1.106-2.303 0-3.182s2.9-.879 4.006 0l.415.33M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <p class="text-xs font-semibold text-slate-500 truncate" x-text="card.label"></p>
                                <p class="text-xl sm:text-2xl font-black text-[#213153] tracking-tight mt-0.5 truncate" x-text="card.val"></p>
                                <p class="text-[11px] text-slate-400 mt-0.5 truncate" x-text="card.sub"></p>
                            </div>
                        </div>
                    </div>
                </template>
            </div>
        </div>

        {{-- TABEL LAPORAN RINCIAN + TAB MODUL RBAC --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm space-y-4">

            {{-- Header Tabel & Input Search --}}
            <div class="flex flex-col gap-3">
                <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                    <div class="flex items-center gap-2">
                        <div class="size-7 rounded-lg bg-blue-50 text-[#0969da] flex items-center justify-center shrink-0">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"/>
                            </svg>
                        </div>
                        <h3 class="text-base font-extrabold text-[#213153]" x-text="tableTitle">
                            {{ $modularPayload['current_view']['table_title'] ?? 'Rincian Data Laporan' }}
                        </h3>
                    </div>

                    {{-- Input Search Tabel Laporan --}}
                    <div class="relative w-full sm:w-64">
                        <input
                            type="text"
                            x-model="laporanSearch"
                            @input.debounce.300ms="onSearchInput()"
                            placeholder="Cari dalam tabel laporan..."
                            class="w-full h-9 pl-8 pr-3 rounded-lg border border-slate-200 bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]/20 transition"
                        />
                        <div class="absolute inset-y-0 left-0 pl-2.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.35-5.65a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                    </div>
                </div>

                <template x-if="moduleTabs.length > 1">
                    <div class="flex flex-wrap items-center gap-1.5 border-t border-slate-100 pt-3">
                        <template x-for="tab in moduleTabs" :key="'table-' + tab.key">
                            <button
                                type="button"
                                @click="switchModule(tab.key)"
                                :class="selectedModule === tab.key
                                    ? 'bg-[#0969da] text-white border-[#0969da] shadow-xs'
                                    : 'bg-slate-50 text-slate-600 border-slate-200 hover:bg-slate-100 hover:text-slate-800'"
                                class="px-3 py-1.5 rounded-lg border text-xs font-bold transition cursor-pointer"
                                x-text="tab.label"
                            ></button>
                        </template>
                    </div>
                </template>
            </div>

            {{-- Table Grid --}}
            <div class="rounded-xl border border-slate-200/80 overflow-hidden">
                <div class="overflow-x-auto">
                    <table class="w-full text-left border-collapse">
                        <thead>
                            <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                                <template x-for="(col, cIdx) in tableColumns" :key="selectedModule + '-col-' + cIdx">
                                    <th
                                        :class="{
                                            'w-16 text-center': cIdx === 0,
                                            'w-36': cIdx === 1,
                                            'text-right': (col || '').includes('Pagu') || (col || '').includes('Nilai') || (col || '').includes('HPS') || (col || '').includes('Harga') || (col || '').includes('Saldo') || (col || '').includes('Nominal') || (col || '').includes('%'),
                                            'text-center': (col || '').includes('Status') || (col || '').includes('Tahun') || (col || '').includes('Jumlah') || cIdx === 0
                                        }"
                                        class="py-3 px-4"
                                        x-text="col"
                                    ></th>
                                </template>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                            <template x-for="(row, rIdx) in paginatedLaporan" :key="selectedModule + '-row-' + rIdx">
                                <tr
                                    @click="if (row.link) window.location.href = row.link"
                                    :class="row.link ? 'hover:bg-blue-50/50 cursor-pointer' : 'hover:bg-slate-50/60'"
                                    class="transition-colors group"
                                >
                                    {{-- No --}}
                                    <td class="py-3 px-4 text-center font-bold text-slate-400 group-hover:text-[#0969da]" x-text="row.no"></td>

                                    {{-- Col 1 --}}
                                    <td class="py-3 px-4 font-mono font-bold text-slate-800" x-text="row.col1"></td>

                                    {{-- Col 2 --}}
                                    <td class="py-3 px-4 font-semibold text-[#213153] group-hover:text-[#0969da]" x-text="row.col2"></td>

                                    {{-- Col 3 --}}
                                    <td
                                        :class="{
                                            'text-center': (tableColumns[3] || '').includes('Tahun') || (tableColumns[3] || '').includes('Status') || (tableColumns[3] || '').includes('Jumlah'),
                                            'text-right': (row.col3 || '').startsWith('Rp ') || (row.col3 || '').endsWith('%'),
                                            'font-medium text-slate-600': true
                                        }"
                                        class="py-3 px-4"
                                        x-text="row.col3"
                                    ></td>

                                    {{-- Col 4 --}}
                                    <td
                                        :class="{
                                            'text-right font-mono font-bold text-slate-800': (row.col4 || '').startsWith('Rp ') || (row.col4 || '').endsWith('%'),
                                            'font-medium text-slate-700': !(row.col4 || '').startsWith('Rp ') && !(row.col4 || '').endsWith('%')
                                        }"
                                        class="py-3 px-4"
                                        x-text="row.col4"
                                    ></td>

                                    {{-- Col 5 --}}
                                    <td
                                        :class="{
                                            'text-right font-mono font-bold text-[#0969da]': (row.col5 || '').startsWith('Rp ') || (row.col5 || '').endsWith('%'),
                                            'text-center': !(row.col5 || '').startsWith('Rp ') && !(row.col5 || '').endsWith('%')
                                        }"
                                        class="py-3 px-4"
                                    >
                                        <template x-if="(row.col5 || '').endsWith('%') || (row.col5 || '').startsWith('Rp ')">
                                            <span class="font-bold text-[#0969da]" x-text="row.col5"></span>
                                        </template>
                                        <template x-if="!(row.col5 || '').endsWith('%') && !(row.col5 || '').startsWith('Rp ')">
                                            <span
                                                class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold"
                                                :class="statusBadgeClass(row.col5)"
                                                x-text="row.col5"
                                            ></span>
                                        </template>
                                    </td>
                                </tr>
                            </template>

                            {{-- Empty State Laporan --}}
                            <template x-if="filteredLaporan.length === 0">
                                <tr>
                                    <td :colspan="Math.max(1, tableColumns.length)" class="py-10 px-6 text-center text-slate-500">
                                        <p class="text-sm font-bold text-slate-700">Tidak ada data laporan yang cocok</p>
                                    </td>
                                </tr>
                            </template>
                        </tbody>
                    </table>
                </div>

                {{-- PAGINATION LAPORAN (FIGMA 538:3788 & 538:3805) --}}
                <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-6 py-3.5 border-t border-slate-200 bg-slate-50/50">
                    <div class="text-xs text-slate-500 font-medium">
                        Menampilkan 
                        <span class="font-bold text-slate-800" x-text="laporanStartIndex"></span> 
                        - 
                        <span class="font-bold text-slate-800" x-text="laporanEndIndex"></span> 
                        dari 
                        <span class="font-bold text-slate-800" x-text="filteredLaporan.length"></span> 
                        data
                    </div>
                    <div class="flex items-center gap-1.5">
                        <button
                            type="button"
                            @click="if (laporanPage > 1) { laporanPage--; syncUrl(); }"
                            :disabled="laporanPage <= 1"
                            :class="laporanPage <= 1 ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-sm'"
                            class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg transition"
                        >
                            Sebelumnya
                        </button>
                        <span class="px-3 py-1.5 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-lg shadow-xs">
                            Halaman <span x-text="laporanPage"></span> / <span x-text="totalLaporanPages"></span>
                        </span>
                        <button
                            type="button"
                            @click="if (laporanPage < totalLaporanPages) { laporanPage++; syncUrl(); }"
                            :disabled="laporanPage >= totalLaporanPages"
                            :class="laporanPage >= totalLaporanPages ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-sm'"
                            class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg transition"
                        >
                            Selanjutnya
                        </button>
                    </div>
                </div>
            </div>
        </div>
