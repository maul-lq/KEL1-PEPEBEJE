{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial bilah pencarian dan filter daftar permohonan pengadaan berdasarkan kata kunci,
              status pra/pasca-MAK, jenis pengadaan, dan tanggal pengajuan.
--}}
    <!-- 2. SECTION FILTER & PENCARIAN (Figma 462:7620 / Rectangle 57) -->
    <form method="GET" action="{{ route('permohonan.index') }}" x-show="viewMode === 'split'" class="bg-white rounded-xl border border-slate-200/80 p-4 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-12 gap-3 items-end">

            <!-- Pencarian (Frame 85 / Rectangle 57) -->
            <div class="lg:col-span-4 space-y-1">
                <label class="block text-xs font-medium text-slate-500">Pencarian</label>
                <div class="flex items-center gap-2">
                    <div class="relative w-full">
                        <svg class="size-4 text-slate-400 absolute left-3 top-3 pointer-events-none" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/>
                        </svg>
                        <input type="search" 
                               id="search-input"
                               name="q" 
                               value="{{ request('q', request('keyword')) }}"
                               x-model="searchQuery"
                               placeholder="Cari nomor surat atau judul pengajuan" 
                               class="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    </div>
                    <button type="submit" 
                            title="Cari"
                            class="h-10 px-4 bg-[#0969da] hover:bg-blue-700 text-white font-semibold text-xs rounded-lg transition-colors flex items-center justify-center gap-1.5 shrink-0 shadow-sm cursor-pointer">
                        <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <circle cx="11" cy="11" r="7"/>
                            <path stroke-linecap="round" d="M16 16l4.5 4.5"/>
                        </svg>
                        <span>Cari</span>
                    </button>
                </div>
            </div>

            <!-- Filter Status (Frame 86 / Status Tracking) -->
            <div class="lg:col-span-3 sm:col-span-1 space-y-1">
                <label class="block text-xs font-medium text-slate-500">Status</label>
                <select id="status-filter" 
                        name="status" 
                        data-auto-submit
                        class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    <option value="">Status Tracking</option>
                    <option value="diajukan" {{ request('status') === 'diajukan' ? 'selected' : '' }}>Diajukan</option>
                    <option value="reviu_paralel" {{ request('status') === 'reviu_paralel' ? 'selected' : '' }}>Dalam Proses</option>
                    <option value="disetujui" {{ request('status') === 'disetujui' ? 'selected' : '' }}>Disetujui</option>
                    <option value="perlu_revisi" {{ in_array(request('status'), ['perlu_revisi', 'revisi'], true) ? 'selected' : '' }}>Perlu Revisi</option>
                    <option value="ditolak" {{ request('status') === 'ditolak' ? 'selected' : '' }}>Ditolak</option>
                    <option value="selesai" {{ request('status') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                </select>
            </div>

            <!-- Filter Jenis (Frame 87 / Jenis Pengadaan) -->
            <div class="lg:col-span-2 sm:col-span-1 space-y-1">
                @php $activeJenis = request('jenis', request('type')); @endphp
                <label class="block text-xs font-medium text-slate-500">Jenis Pengadaan</label>
                <select id="jenis-filter" 
                        name="jenis" 
                        data-auto-submit
                        class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    <option value="">Jenis Pengadaan</option>
                    <option value="barang" {{ $activeJenis === 'barang' ? 'selected' : '' }}>Barang</option>
                    <option value="jasa" {{ $activeJenis === 'jasa' ? 'selected' : '' }}>Jasa</option>
                    <option value="konstruksi" {{ $activeJenis === 'konstruksi' ? 'selected' : '' }}>Konstruksi</option>
                </select>
            </div>

            <!-- Tanggal + Tombol Reset (Frame 103 / Rectangle 72) -->
            <div class="lg:col-span-3 space-y-1">
                <label class="block text-xs font-medium text-slate-500">Tanggal</label>
                <div class="flex items-center gap-2">
                    <input type="date" 
                           name="tanggal"
                           value="{{ request('tanggal') }}"
                           x-model="filterTanggal"
                           data-auto-submit
                           class="w-full h-10 px-2.5 rounded-lg border border-slate-300 text-xs text-slate-600 focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">

                    <a href="{{ route('permohonan.index') }}" 
                       class="h-10 px-3.5 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-lg transition-colors flex items-center justify-center gap-1.5 shrink-0">
                        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                        </svg>
                        <span>Reset</span>
                    </a>
                </div>
            </div>

        </div>
    </form>
