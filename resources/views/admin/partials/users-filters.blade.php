{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade kartu statistik pengguna dan bilah filter pencarian peran, unit kerja, serta status aktif.
--}}
{{-- 2. STAT CARDS --}}
<div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
    <x-stat-card
        title="Total Pengguna"
        :value="$stats['total_users']"
        icon="users"
        color="navy"
        subtitle="Sivitas terdaftar di sistem"
    />

    <x-stat-card
        title="Pengguna Aktif"
        :value="$stats['active_users']"
        icon="check"
        color="emerald"
        badge="Aktif"
        badgeColor="bg-emerald-50 text-emerald-700 border-emerald-200"
        subtitle="Dapat login & beroperasi"
    />

    <x-stat-card
        title="Menunggu Persetujuan"
        :value="$stats['pending_approval']"
        icon="bell"
        color="amber"
        badge="Menunggu Persetujuan"
        badgeColor="bg-amber-50 text-amber-700 border-amber-200"
        subtitle="Pendaftaran akun baru"
        :href="route('admin.persetujuan-registrasi.index')"
    />

    <x-stat-card
        title="Akun Nonaktif / Ditolak"
        :value="$stats['inactive_users']"
        icon="clock"
        color="rose"
        subtitle="Akses login dinonaktifkan"
    />
</div>

{{-- 3. FILTER & SEARCH BAR --}}
<div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200/80">
    <form method="GET" action="{{ route('admin.users.index') }}" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3.5">
        <div class="lg:col-span-2">
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Cari Pengguna</label>
            <div class="relative">
                <input
                    type="text"
                    name="search"
                    value="{{ request('search') }}"
                    placeholder="Cari nama, NIP, username, atau email..."
                    class="w-full h-9.5 rounded-xl border border-slate-200 bg-slate-50/50 pl-9 pr-3 text-xs text-slate-800 placeholder-slate-400 focus:bg-white focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da] transition"
                >
                <svg class="size-4 text-slate-400 absolute left-3 top-2.5 pointer-events-none" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
            </div>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Peran Pengguna</label>
            <select name="role" data-auto-submit class="w-full h-9.5 rounded-xl border border-slate-200 bg-slate-50/50 px-2.5 text-xs text-slate-800 focus:bg-white focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da] transition">
                <option value="">Semua Peran</option>
                @foreach($availableRoles as $r)
                    <option value="{{ $r->nama_role }}" {{ request('role') == $r->nama_role ? 'selected' : '' }}>
                        {{ $r->label ?? ucfirst(str_replace('_', ' ', $r->nama_role)) }}
                    </option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block text-[11px] font-bold text-slate-600 mb-1">Unit Kerja / Jurusan</label>
            <select name="kode_unit" data-auto-submit class="w-full h-9.5 rounded-xl border border-slate-200 bg-slate-50/50 px-2.5 text-xs text-slate-800 focus:bg-white focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da] transition">
                <option value="">Semua Unit</option>
                @foreach($availableUnits as $u)
                    <option value="{{ $u->kode_unit }}" {{ request('kode_unit') == $u->kode_unit ? 'selected' : '' }}>
                        {{ $u->nama_unit }} ({{ $u->kode_unit }})
                    </option>
                @endforeach
            </select>
        </div>

        <div class="flex items-end gap-2">
            <div class="flex-1">
                <label class="block text-[11px] font-bold text-slate-600 mb-1">Status Akun</label>
                <select name="status_aktif" data-auto-submit class="w-full h-9.5 rounded-xl border border-slate-200 bg-slate-50/50 px-2.5 text-xs text-slate-800 focus:bg-white focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da] transition">
                    <option value="">Semua</option>
                    <option value="1" {{ request('status_aktif') === '1' ? 'selected' : '' }}>Aktif</option>
                    <option value="0" {{ request('status_aktif') === '0' ? 'selected' : '' }}>Nonaktif</option>
                </select>
            </div>
            <button type="submit" class="h-9.5 px-3.5 rounded-xl bg-[#213153] hover:bg-slate-800 text-white text-xs font-bold transition shadow-sm shrink-0">
                Filter
            </button>
            @if(request()->hasAny(['search', 'role', 'kode_unit', 'status_aktif', 'status_registrasi']))
                <a href="{{ route('admin.users.index') }}" class="h-9.5 px-2.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-600 text-xs font-semibold transition flex items-center justify-center shrink-0" title="Reset Filter">
                    ✕
                </a>
            @endif
        </div>
    </form>
</div>
