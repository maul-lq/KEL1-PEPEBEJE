{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Tab 1 Riwayat Aktivitas berisi filter pencarian/jenis/waktu/status,
              tabel log aktivitas, empty state, dan kontrol paginasi sisi klien.
--}}
    {{-- ===================================================================== --}}
    {{-- TAB 1 CONTENT: RIWAYAT AKTIVITAS (FIGMA 515:863)                       --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'riwayat'" x-cloak class="space-y-6">

        {{-- FILTER BAR RIWAYAT (FIGMA 537:3273 / FRAME 248) --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3.5 items-end">
                
                {{-- Search Box (Figma Frame 85 / Rectangle 57) --}}
                <div class="md:col-span-5 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Pencarian</label>
                    <div class="relative flex items-center">
                        <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-slate-400">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35m1.35-5.65a7 7 0 11-14 0 7 7 0 0114 0z"/>
                            </svg>
                        </div>
                        <input
                            type="text"
                            x-model="riwayatSearch"
                            @input.debounce.300ms="riwayatPage = 1; syncUrl()"
                            placeholder="Cari nomor surat atau judul pengajuan..."
                            class="w-full h-10 pl-10 pr-24 rounded-xl border border-slate-200 bg-white text-xs text-slate-800 placeholder:text-slate-400 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        />
                        <button
                            type="button"
                            @click="riwayatPage = 1; syncUrl()"
                            class="absolute right-1.5 h-7 px-3 rounded-lg bg-[#0969da] text-white text-[11px] font-bold hover:bg-blue-700 transition"
                        >
                            Cari
                        </button>
                    </div>
                </div>

                {{-- Filter Jenis Aktivitas (Figma Frame 222) --}}
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Jenis Aktivitas</label>
                    <select
                        x-model="riwayatFilterAktivitas"
                        @change="riwayatPage = 1; syncUrl()"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                    >
                        <option value="">Semua Aktivitas</option>
                        <option value="Pengajuan">Pengajuan</option>
                        <option value="Persetujuan">Persetujuan</option>
                        <option value="Penolakan">Penolakan</option>
                        <option value="Revisi">Revisi</option>
                        <option value="Anggaran">Anggaran & Pos Anggaran</option>
                        <option value="Kontrak">Dokumen Kontrak</option>
                        <option value="Pengadaan Langsung (PP)">Pengadaan Langsung</option>
                        <option value="Penerimaan">Penerimaan & Serah Terima</option>
                        <option value="Pembayaran">Pembayaran & Pencairan</option>
                        <option value="Sistem">Sistem & Pengguna</option>
                    </select>
                </div>

                {{-- Filter Waktu (Figma Frame 231) --}}
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Filter Waktu</label>
                    <select
                        x-model="riwayatFilterWaktu"
                        @change="riwayatPage = 1; syncUrl()"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                    >
                        <option value="">Semua Waktu</option>
                        <option value="hari_ini">Hari Ini</option>
                        <option value="minggu_ini">Minggu Ini</option>
                        <option value="bulan_ini">Bulan Ini</option>
                        <option value="tahun_ini">Tahun {{ $tahun }}</option>
                    </select>
                </div>

                {{-- Filter Status (Figma Frame 237) --}}
                <div class="md:col-span-2 space-y-1.5">
                    <label class="block text-xs font-bold text-slate-700">Filter Status</label>
                    <select
                        x-model="riwayatFilterStatus"
                        @change="riwayatPage = 1; syncUrl()"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                    >
                        <option value="">Semua Status</option>
                        <option value="Disetujui">Disetujui</option>
                        <option value="Ditolak">Ditolak</option>
                        <option value="Dalam Proses">Dalam Proses</option>
                        <option value="Selesai">Selesai</option>
                    </select>
                </div>

                {{-- Tombol Reset (Figma Frame 221 / Rectangle 72) --}}
                <div class="md:col-span-1">
                    <button
                        type="button"
                        @click="resetRiwayatFilter()"
                        class="w-full h-10 flex items-center justify-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 hover:border-slate-300 transition"
                        title="Reset seluruh filter riwayat"
                    >
                        <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Reset</span>
                    </button>
                </div>
            </div>
        </div>

        {{-- TABEL RIWAYAT AKTIVITAS (FIGMA 535:3258 & 526:2902) --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left border-collapse">
                    <thead>
                        <tr class="bg-slate-50/90 border-b border-slate-200 text-[11px] font-extrabold uppercase tracking-wider text-slate-600">
                            <th class="py-3.5 px-4 sm:px-6 w-44">Waktu</th>
                            <th class="py-3.5 px-4 sm:px-6">Nama Pengadaan</th>
                            <th class="py-3.5 px-4 sm:px-6 w-32 text-center">Revisi</th>
                            <th class="py-3.5 px-4 sm:px-6 w-72">Aktivitas</th>
                            <th class="py-3.5 px-4 sm:px-6 w-36 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-xs text-slate-700">
                        <template x-for="(item, idx) in paginatedRiwayat" :key="item.id || idx">
                            <tr
                                @click="if (item.link) window.location.href = item.link"
                                :class="item.link ? 'hover:bg-blue-50/60 cursor-pointer' : 'hover:bg-slate-50/60'"
                                class="transition-colors group"
                                :title="item.link ? ('Klik untuk membuka detail ' + (item.nomor_surat || item.nama_pengadaan)) : (item.nomor_surat || item.nama_pengadaan)"
                            >
                                {{-- Kolom Waktu --}}
                                <td class="py-3.5 px-4 sm:px-6 whitespace-nowrap">
                                    <div class="flex items-center gap-2">
                                        <svg class="size-3.5 text-slate-400 group-hover:text-[#0969da] transition-colors" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                            <circle cx="12" cy="12" r="10"/>
                                            <path d="M12 6v6l4 2"/>
                                        </svg>
                                        <span class="font-medium text-slate-700" x-text="item.waktu"></span>
                                    </div>
                                </td>

                                {{-- Kolom Nama Pengadaan --}}
                                <td class="py-3.5 px-4 sm:px-6">
                                    <div class="font-bold text-[#213153] group-hover:text-[#0969da] transition-colors line-clamp-2" x-text="item.nama_pengadaan"></div>
                                    <div class="flex items-center gap-2 mt-0.5 text-[11px] text-slate-400 font-mono">
                                        <span x-text="item.nomor_surat || '-'"></span>
                                        <template x-if="item.kode_unit">
                                            <span class="px-1.5 py-0.2 rounded bg-slate-100 text-slate-600 font-sans font-semibold text-[10px]" x-text="item.kode_unit"></span>
                                        </template>
                                    </div>
                                </td>

                                {{-- Kolom Revisi --}}
                                <td class="py-3.5 px-4 sm:px-6 text-center whitespace-nowrap">
                                    <span 
                                        :class="item.revisi.includes('Revisi ke-0') ? 'bg-slate-100 text-slate-600 border-slate-200' : 'bg-amber-50 text-amber-700 border-amber-200'"
                                        class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold border"
                                        x-text="item.revisi"
                                    ></span>
                                </td>

                                {{-- Kolom Aktivitas --}}
                                <td class="py-3.5 px-4 sm:px-6">
                                    <div class="text-slate-700 font-medium line-clamp-2" x-text="item.aktivitas"></div>
                                    <div class="text-[10px] text-slate-400 uppercase tracking-wider font-semibold mt-0.5" x-text="item.jenis_aktivitas"></div>
                                </td>

                                {{-- Kolom Status --}}
                                <td class="py-3.5 px-4 sm:px-6 text-center whitespace-nowrap">
                                    <span
                                        :class="{
                                            'bg-emerald-50 text-emerald-700 border-emerald-200': item.status === 'Disetujui' || item.status === 'Selesai',
                                            'bg-rose-50 text-rose-700 border-rose-200': item.status === 'Ditolak',
                                            'bg-blue-50 text-[#0969da] border-blue-200': item.status === 'Dalam Proses'
                                        }"
                                        class="inline-flex items-center gap-1 px-2.5 py-1 rounded-full text-[11px] font-bold border"
                                    >
                                        <template x-if="item.status === 'Disetujui' || item.status === 'Selesai'">
                                            <svg class="size-3 text-emerald-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                        </template>
                                        <template x-if="item.status === 'Ditolak'">
                                            <svg class="size-3 text-rose-600" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                        </template>
                                        <template x-if="item.status === 'Dalam Proses'">
                                            <svg class="size-3 text-[#0969da]" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><circle cx="12" cy="12" r="10"/><path d="M12 6v6l4 2"/></svg>
                                        </template>
                                        <span x-text="item.status"></span>
                                    </span>
                                </td>
                            </tr>
                        </template>

                        {{-- Empty State --}}
                        <template x-if="filteredRiwayat.length === 0">
                            <tr>
                                <td colspan="5" class="py-12 px-6 text-center text-slate-500">
                                    <div class="flex flex-col items-center justify-center">
                                        <div class="size-12 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 mb-3">
                                            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="1.5" viewBox="0 0 24 24">
                                                <path stroke-linecap="round" stroke-linejoin="round" d="M19.5 14.25v-2.625a3.375 3.375 0 00-3.375-3.375h-1.5A1.125 1.125 0 0113.5 7.125v-1.5a3.375 3.375 0 00-3.375-3.375H8.25m5.231 13.481L15 18m-4.5-4.5l-4.5 4.5m4.5-4.5l4.5 4.5M3 13.5V6a2.25 2.25 0 012.25-2.25h8.25a2.25 2.25 0 012.25 2.25v7.5"/>
                                            </svg>
                                        </div>
                                        <p class="text-sm font-bold text-slate-700">Belum ada data riwayat yang sesuai</p>
                                        <button
                                            type="button"
                                            @click="resetRiwayatFilter()"
                                            class="mt-3.5 px-4 py-1.5 text-xs font-bold text-[#0969da] bg-blue-50 hover:bg-blue-100 rounded-lg transition"
                                        >
                                            Reset Filter
                                        </button>
                                    </div>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            {{-- PAGINATION RIWAYAT (FIGMA 515:906) --}}
            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 px-6 py-4 border-t border-slate-200 bg-slate-50/50">
                <div class="text-xs text-slate-500 font-medium">
                    Menampilkan 
                    <span class="font-bold text-slate-800" x-text="riwayatStartIndex"></span> 
                    - 
                    <span class="font-bold text-slate-800" x-text="riwayatEndIndex"></span> 
                    dari 
                    <span class="font-bold text-slate-800" x-text="filteredRiwayat.length"></span> 
                    data riwayat
                </div>
                <div class="flex items-center gap-1.5">
                    <button
                        type="button"
                        @click="if (riwayatPage > 1) { riwayatPage--; syncUrl(); }"
                        :disabled="riwayatPage <= 1"
                        :class="riwayatPage <= 1 ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-sm'"
                        class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg transition"
                    >
                        Sebelumnya
                    </button>
                    <span class="px-3 py-1.5 text-xs font-bold text-slate-700 bg-white border border-slate-200 rounded-lg shadow-xs">
                        Halaman <span x-text="riwayatPage"></span> / <span x-text="totalRiwayatPages"></span>
                    </span>
                    <button
                        type="button"
                        @click="if (riwayatPage < totalRiwayatPages) { riwayatPage++; syncUrl(); }"
                        :disabled="riwayatPage >= totalRiwayatPages"
                        :class="riwayatPage >= totalRiwayatPages ? 'opacity-40 cursor-not-allowed bg-slate-100 text-slate-400' : 'bg-white text-slate-700 hover:bg-slate-50 hover:border-slate-300 shadow-sm'"
                        class="px-3 py-1.5 text-xs font-bold border border-slate-200 rounded-lg transition"
                    >
                        Selanjutnya
                    </button>
                </div>
            </div>
        </div>
    </div>
