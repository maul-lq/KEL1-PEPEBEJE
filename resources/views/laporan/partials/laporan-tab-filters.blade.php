{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial bar filter adaptif RBAC untuk tab Laporan lengkap dengan pemilih tahun,
              bulan, jurusan/unit kerja, status dinamis, peran, tombol reset, dan unduh PDF+CSV.
--}}
        {{-- FILTER BAR LAPORAN ADAPTIF RBAC --}}
        <div class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-sm">
            <div class="flex flex-col lg:flex-row lg:items-end justify-between gap-4">
                <div class="flex flex-wrap items-end gap-3.5 flex-1">

                    {{-- Filter Tahun Anggaran --}}
                    <div x-show="currentFiltersConfig.tahun" class="space-y-1.5 min-w-[160px] flex-1 sm:flex-none sm:w-44">
                        <label class="block text-xs font-bold text-slate-700">Tahun Anggaran</label>
                        <select
                            x-model="laporanFilterTahun"
                            @change="onQueryFilterChange()"
                            class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        >
                            <option value="all">Semua Tahun</option>
                            @php $curYear = (int) date('Y'); @endphp
                            @for($y = $curYear + 1; $y >= $curYear - 3; $y--)
                                <option value="{{ $y }}">
                                    Tahun {{ $y }}
                                </option>
                            @endfor
                        </select>
                    </div>

                    {{-- Filter Bulan Pengadaan --}}
                    <div x-show="currentFiltersConfig.bulan" class="space-y-1.5 min-w-[180px] flex-1 sm:flex-none sm:w-52">
                        <label class="block text-xs font-bold text-slate-700">Bulan Pengadaan</label>
                        <select
                            x-model="laporanFilterBulan"
                            @change="onQueryFilterChange()"
                            class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        >
                            <option value="">Semua Bulan (Januari - Desember)</option>
                            @php
                                $daftarBulan = [
                                    1 => 'Januari', 2 => 'Februari', 3 => 'Maret', 4 => 'April',
                                    5 => 'Mei', 6 => 'Juni', 7 => 'Juli', 8 => 'Agustus',
                                    9 => 'September', 10 => 'Oktober', 11 => 'November', 12 => 'Desember'
                                ];
                            @endphp
                            @foreach($daftarBulan as $num => $namaB)
                                <option value="{{ $num }}">
                                    {{ $namaB }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Filter Jurusan / Unit Kerja (Bebas Lintas Unit) --}}
                    <div x-show="currentFiltersConfig.unit === 'all'" class="space-y-1.5 min-w-[210px] flex-1 sm:max-w-xs">
                        <label class="block text-xs font-bold text-slate-700">Jurusan / Unit Kerja</label>
                        <select
                            x-model="laporanFilterUnit"
                            @change="onQueryFilterChange()"
                            class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        >
                            <option value="">Semua Jurusan & Unit Kerja</option>
                            @foreach($units as $u)
                                <option value="{{ $u->kode_unit }}">
                                    {{ $u->kode_unit }} - {{ $u->nama_unit }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Filter Jurusan / Unit Kerja (Terkunci ke Unit Sendiri) --}}
                    <div x-show="currentFiltersConfig.unit === 'locked_own'" class="space-y-1.5 min-w-[210px] flex-1 sm:max-w-xs">
                        <label class="block text-xs font-bold text-slate-700">Jurusan / Unit Kerja</label>
                        <select
                            disabled
                            class="w-full h-10 rounded-xl border border-slate-200 bg-slate-100 px-3 text-xs text-slate-500 transition cursor-not-allowed"
                        >
                            <option selected>{{ $userUnitCode !== '' ? $userUnitCode . ' - ' . $userUnitName : 'Unit Kerja Pengguna' }}</option>
                        </select>
                    </div>

                    {{-- Filter Status Dinamis per Modul --}}
                    <div x-show="(currentFiltersConfig.status_options || []).length > 0" class="space-y-1.5 min-w-[180px] flex-1 sm:flex-none sm:w-52">
                        <label class="block text-xs font-bold text-slate-700" x-text="currentFiltersConfig.status_label || 'Status'"></label>
                        <select
                            x-model="laporanFilterStatus"
                            @change="onQueryFilterChange()"
                            class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        >
                            <option value="">Semua Status</option>
                            <template x-for="opt in (currentFiltersConfig.status_options || [])" :key="opt.value">
                                <option :value="opt.value" x-text="opt.label"></option>
                            </template>
                        </select>
                    </div>

                    <div x-show="currentFiltersConfig.has_role_filter && rolesList.length > 0" class="space-y-1.5 min-w-[180px] flex-1 sm:flex-none sm:w-52">
                        <label class="block text-xs font-bold text-slate-700">Peran / Hak Akses</label>
                        <select
                            x-model="laporanFilterRole"
                            @change="onQueryFilterChange()"
                            class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 transition"
                        >
                            <option value="">Semua Peran</option>
                            <template x-for="r in rolesList" :key="r.value">
                                <option :value="r.value" x-text="r.label"></option>
                            </template>
                        </select>
                    </div>
                </div>

                {{-- Aksi Filter & Tombol Unduh Laporan Tunggal (PDF + CSV Simultan) --}}
                <div class="flex items-center gap-2 self-start lg:self-end shrink-0">
                    <span
                        x-show="isLoadingLaporan"
                        x-cloak
                        class="text-xs font-semibold text-slate-500 px-2"
                    >
                        Memuat...
                    </span>

                    <button
                        type="button"
                        @click="resetLaporanFilter()"
                        class="h-10 px-4 flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50 hover:bg-slate-100 text-xs font-bold text-slate-700 hover:border-slate-300 transition cursor-pointer"
                        title="Reset filter laporan"
                    >
                        <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Reset</span>
                    </button>

                    @if($canDownload)
                        <button
                            type="button"
                            @click="downloadLaporan()"
                            :disabled="isDownloading || activeModuleKeys.length === 0"
                            class="h-10 px-5 flex items-center gap-2 rounded-xl bg-[#0969da] hover:bg-blue-700 disabled:opacity-50 disabled:cursor-not-allowed text-xs font-bold text-white shadow-sm transition cursor-pointer"
                            title="Unduh laporan (PDF dan Data CSV)"
                        >
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1m-4-4l-4 4m0 0l-4-4m4 4V4"/>
                            </svg>
                            <span x-text="isDownloading ? downloadFeedback : 'Unduh Laporan'">Unduh Laporan</span>
                        </button>
                    @endif
                </div>
            </div>
        </div>
