{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade untuk halaman pusat Notifikasi dan Pengingat, mencakup kontrol status
              izin notifikasi peramban (`browserNotificationControl`), filter jenis dan periode,
              serta pemuatan partial daftar notifikasi personal atau tab jadwal pengingat.
--}}
@extends('layouts.app')

@section('title', 'Notifikasi dan Pengingat - SIM-PBJ Politeknik Negeri Jakarta')

{{--
   Seksi Konten Pusat Notifikasi dan Pengingat (`notifikasi.index`).

  Tujuan: menyatukan kontrol izin notifikasi peramban, bilah filter kategori, dan navigasi tab
          serta mendelegasikan perenderan daftar item ke partial sesuai tab aktif.
  Parameter (Data dari NotifikasiUserController):
    - `$notifikasiList`, `$tabCounts`, `$currentTab`, `$jadwalList` (opsional sesuai tab aktif).
  Nilai kembali: Halaman HTML daftar notifikasi dan jadwal pengingat terfilter.
  Contoh pemanggilan: `return view('notifikasi.index', compact(...));`
--}}
@section('content')
<div class="w-full space-y-5 font-sans">

    <!-- 1. HEADER HALAMAN & KONTROL NOTIFIKASI PERAMBAN -->
    <div class="flex flex-wrap items-center justify-between gap-3">
        <div class="space-y-0.5">
            <h1 class="text-2xl md:text-3xl font-bold tracking-tight text-[#213153]">Notifikasi dan Pengingat</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if(($tabCounts['belum_dibaca'] ?? 0) > 0)
                <form action="{{ route('notifikasi.mark-all-read') }}" method="POST">
                    @csrf
                    <button type="submit"
                            class="h-9 px-3.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 hover:text-[#0969da] transition-all shadow-xs inline-flex items-center gap-1.5 cursor-pointer">
                        <svg class="size-4 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                        <span>Tandai Semua Dibaca ({{ $tabCounts['belum_dibaca'] }})</span>
                    </button>
                </form>
            @endif

            <div x-data="browserNotificationControl" class="inline-flex items-center">
                <template x-if="supported && permission === 'default'">
                    <button type="button"
                            @click="activate()"
                            class="h-9 px-4 rounded-xl bg-[#0969da] text-xs font-semibold text-white hover:bg-blue-700 transition-all inline-flex items-center gap-1.5 shadow-sm cursor-pointer">
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <span>Aktifkan Notifikasi Browser</span>
                    </button>
                </template>
                <template x-if="supported && permission === 'granted'">
                    <span class="h-9 px-3.5 rounded-xl border border-emerald-200 bg-emerald-50 text-xs font-semibold text-emerald-700 inline-flex items-center gap-1.5">
                        <span class="size-2 rounded-full bg-emerald-500"></span>
                        <span>Notifikasi Browser Aktif</span>
                    </span>
                </template>
                <template x-if="!secureContext">
                    <span class="px-3 py-1.5 rounded-xl border border-slate-200 bg-slate-50 text-[11px] font-medium text-slate-600 inline-flex items-center gap-1.5">
                        <span>Notifikasi browser memerlukan alamat localhost (127.0.0.1) atau koneksi HTTPS</span>
                    </span>
                </template>
                <template x-if="supported && permission === 'denied'">
                    <span class="px-3 py-1.5 rounded-xl border border-amber-200 bg-amber-50 text-[11px] font-medium text-amber-800 inline-flex items-center gap-1.5"
                          title="Klik ikon izin situs di bilah alamat peramban lalu ubah Notifikasi menjadi Izinkan">
                        <svg class="size-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Notifikasi browser diblokir (izinkan lewat pengaturan situs browser)</span>
                    </span>
                </template>
            </div>
        </div>
    </div>

    <!-- 2. PENCARIAN & FILTER -->
    @php
        $activeTab = $currentTab ?? 'semua';
        $isJadwalTab = $activeTab === 'jadwal';
    @endphp
    <form action="{{ route('notifikasi.index') }}" method="GET" class="w-full rounded-2xl bg-white p-3.5 shadow-sm border border-slate-100">
        <input type="hidden" name="tab" value="{{ $activeTab }}">

        <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">

            <div class="{{ $isJadwalTab ? 'md:col-span-11' : 'md:col-span-5' }} space-y-1">
                <label for="search-input" class="text-[11px] font-medium text-slate-600">
                    {{ $isJadwalTab ? 'Cari jadwal paket, nomor kontrak, atau tagihan' : 'Cari no. surat / judul' }}
                </label>
                <div class="relative w-full">
                    <span class="absolute inset-y-0 left-0 flex items-center pl-3 pointer-events-none text-slate-400">
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                    </span>
                    <input type="search" id="search-input" name="q" value="{{ request('q') }}"
                           placeholder="{{ $isJadwalTab ? 'Cari nomor paket, kontrak, atau jadwal pengingat...' : 'Cari nomor surat atau kata kunci notifikasi...' }}"
                           class="w-full h-9 rounded-xl border border-slate-200 bg-slate-50/50 pl-9 pr-3 text-xs text-slate-700 placeholder-slate-400 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all">
                </div>
            </div>

            @if(!$isJadwalTab)
                <div class="md:col-span-3 space-y-1">
                    <label for="type-filter" class="text-[11px] font-medium text-slate-600">Jenis Notifikasi</label>
                    <select id="type-filter" name="jenis" data-auto-submit
                            class="w-full h-9 rounded-xl border border-slate-200 bg-slate-50/50 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all cursor-pointer">
                        <option value="semua" {{ request('jenis', 'semua') === 'semua' ? 'selected' : '' }}>Semua Jenis</option>
                        <option value="verifikasi" {{ request('jenis') === 'verifikasi' ? 'selected' : '' }}>Verifikasi Usulan</option>
                        <option value="perlu_tindakan" {{ request('jenis') === 'perlu_tindakan' ? 'selected' : '' }}>Perlu Tindakan / Revisi</option>
                        <option value="pengingat" {{ request('jenis') === 'pengingat' ? 'selected' : '' }}>Pengingat Jadwal</option>
                        <option value="pembayaran" {{ request('jenis') === 'pembayaran' ? 'selected' : '' }}>Pembayaran &amp; Pencairan</option>
                        <option value="pengiriman" {{ request('jenis') === 'pengiriman' ? 'selected' : '' }}>Pengiriman Barang</option>
                        <option value="spk" {{ request('jenis') === 'spk' ? 'selected' : '' }}>Tembusan Kontrak</option>
                    </select>
                </div>

                <div class="md:col-span-3 space-y-1">
                    <label for="period-filter" class="text-[11px] font-medium text-slate-600">Periode</label>
                    <select id="period-filter" name="periode" data-auto-submit
                            class="w-full h-9 rounded-xl border border-slate-200 bg-slate-50/50 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all cursor-pointer">
                        <option value="semua" {{ request('periode', 'semua') === 'semua' ? 'selected' : '' }}>Semua Periode</option>
                        <option value="hari_ini" {{ request('periode') === 'hari_ini' ? 'selected' : '' }}>Hari Ini</option>
                        <option value="7_hari" {{ request('periode') === '7_hari' ? 'selected' : '' }}>7 Hari Terakhir</option>
                        <option value="30_hari" {{ request('periode') === '30_hari' ? 'selected' : '' }}>30 Hari Terakhir</option>
                        <option value="bulan_ini" {{ request('periode') === 'bulan_ini' ? 'selected' : '' }}>Bulan Ini</option>
                    </select>
                </div>
            @endif

            <div class="md:col-span-1 flex items-center justify-end gap-1.5">
                <button type="submit" title="Terapkan Filter"
                        class="h-9 w-9 rounded-xl bg-[#0969da] text-white flex items-center justify-center hover:bg-blue-700 transition-all shadow-xs cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                </button>
                @if(request('q') || (request('jenis') && request('jenis') !== 'semua') || (request('periode') && request('periode') !== 'semua'))
                    <a href="{{ route('notifikasi.index', ['tab' => $activeTab]) }}" title="Reset Filter"
                       class="h-9 w-9 rounded-xl border border-slate-200 bg-white flex items-center justify-center text-slate-500 hover:bg-slate-50 hover:text-slate-800 transition-all">
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    </a>
                @endif
            </div>
        </div>
    </form>

    <!-- 3. DAFTAR NOTIFIKASI / JADWAL PENGINGAT -->
    <div class="w-full rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">

        <!-- TAB + TOOLBAR -->
        <div class="px-4 pt-3 pb-0 border-b border-slate-100 flex flex-wrap items-center justify-between gap-4 bg-slate-50/40 rounded-t-2xl">
            <div class="flex items-center gap-1 overflow-x-auto text-xs font-medium">
                @php
                    $tabs = [
                        ['key' => 'semua', 'label' => 'Semua', 'badge' => 'bg-blue-100 text-[#0969da]'],
                        ['key' => 'belum_dibaca', 'label' => 'Belum dibaca', 'badge' => 'bg-slate-200/70 text-slate-700'],
                        ['key' => 'perlu_tindakan', 'label' => 'Perlu tindakan', 'badge' => 'bg-rose-100 text-rose-600'],
                        ['key' => 'pengingat', 'label' => 'Pengingat', 'badge' => 'bg-amber-100 text-amber-700'],
                        ['key' => 'jadwal', 'label' => 'Jadwal Pengingat', 'badge' => 'bg-indigo-100 text-indigo-700'],
                    ];
                @endphp

                @foreach($tabs as $t)
                    @php
                        $isActive = ($activeTab === $t['key']);
                        $tabUrl = route('notifikasi.index', array_merge(request()->only('q'), ['tab' => $t['key'], 'page' => 1]));
                    @endphp
                    <a href="{{ $tabUrl }}"
                       class="px-3.5 py-2.5 rounded-t-xl flex items-center gap-1.5 transition-all whitespace-nowrap {{ $isActive ? 'text-[#0969da] border-b-2 border-b-[#0969da] bg-white font-semibold' : 'text-slate-500 hover:text-slate-800' }}">
                        <span>{{ $t['label'] }}</span>
                        <span class="rounded-full px-2 py-0.5 text-[10px] font-semibold {{ $t['badge'] }}">
                            {{ $tabCounts[$t['key']] ?? 0 }}
                        </span>
                    </a>
                @endforeach
            </div>

            <div class="flex items-center gap-4 py-2 text-xs">
                @if(!$isJadwalTab && ($tabCounts['belum_dibaca'] ?? 0) > 0)
                    <form action="{{ route('notifikasi.mark-all-read') }}" method="POST">
                        @csrf
                        <button type="submit" class="inline-flex items-center gap-1.5 font-medium text-[#0969da] hover:underline cursor-pointer">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                            <span>Tandai semua dibaca</span>
                        </button>
                    </form>
                @endif

                <button type="button" data-reload-page class="inline-flex items-center gap-1.5 font-medium text-[#0969da] hover:underline cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/></svg>
                    <span>Refresh</span>
                </button>
            </div>
        </div>

        @if($isJadwalTab)
            @include('notifikasi.partials.index-jadwal-list')
        @else
            @include('notifikasi.partials.index-notifikasi-list')
        @endif

    </div>

</div>
@endsection
