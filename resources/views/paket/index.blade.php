{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini buat untuk halaman daftar Manajemen Paket Pengadaan dan Penugasan
              PPK mencakup 4 KPI jalur pengadaan, bilah filter paket, serta orkestrasi partial
              antrean pemaketan, perbaikan, tabel paket, mutasi PPK, dan modal interaktif.
--}}
@extends('layouts.app')

@section('title', 'Manajemen Paket Pengadaan & Penugasan PPK - SIM-PBJ PNJ')

{{--
   Seksi Konten Daftar Paket Pengadaan & Aksi Penugasan (`paket.index`).

  Tujuan: mengelompokkan tombol aksi manajerial sesuai izin RBAC (`permohonan.split_jenis`,
          `paket.reassign_ppk`, `paket.create`) dan merangkai seluruh partial daftar paket.
  Parameter (Data dari PaketPengadaanController::index):
    - `$paketList` (LengthAwarePaginator<PaketPengadaan>), `$stats` (array).
  Nilai kembali: Halaman HTML daftar paket pengadaan beserta dialog modal terkait.
  Contoh pemanggilan: `return view('paket.index', compact('paketList', 'stats', ...));`
--}}
@section('content')
<div
    x-data="paketIndexPage"
    data-selected-paket="{{ old('nomor_paket', old('kode_paket', request('selected', ''))) }}"
    class="space-y-6"
>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs shadow-xs">
            <p class="font-bold mb-1">Perhatian: Terjadi kesalahan validasi pada formulir tindakan paket:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 1. Header & Quick Actions --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Manajemen Paket Pengadaan &amp; Penugasan PPK</h1>
            </div>

            @if(Auth::user() && Auth::user()->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.reassign_ppk', 'permohonan.split_jenis']))
                <div class="flex flex-wrap items-center gap-2 shrink-0">
                    @if(Auth::user()->hasPermission('permohonan.split_jenis'))
                        <button
                            type="button"
                            @click="$dispatch('open-modal', 'modal-split-jenis')"
                            class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 shadow-sm transition inline-flex items-center gap-1.5"
                        >
                            <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                            Pecah Jenis Pengadaan
                        </button>
                    @endif

                    @if(Auth::user()->hasPermission('paket.reassign_ppk'))
                        <button
                            type="button"
                            @click="selectedPaket = ''; $dispatch('open-modal', 'modal-reassign-ppk')"
                            class="px-3.5 py-2 rounded-xl border border-amber-200 bg-amber-50 text-xs font-bold text-amber-800 hover:bg-amber-100 shadow-sm transition inline-flex items-center gap-1.5"
                        >
                            <svg class="size-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                            Alih Tugas PPK
                        </button>
                    @endif

                    @if(Auth::user()->hasPermission('paket.create'))
                        <a
                            href="{{ route('paket.create') }}"
                            class="px-4 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm hover:shadow transition inline-flex items-center gap-1.5"
                        >
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                            + Registrasi Paket Baru
                        </a>
                    @endif
                </div>
            @endif
        </div>
    </div>

    {{-- 2. KPI Stat Cards (4 Columns) --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            title="Total Paket Pengadaan"
            :value="$stats['total_paket'] ?? $paketList->total()"
            icon="document"
            color="navy"
            subtitle="Seluruh siklus pengadaan terdaftar"
        />

        <x-stat-card
            title="Pengadaan Langsung"
            :value="$stats['routing_langsung'] ?? 0"
            icon="box"
            color="teal"
            badge="&le; Rp 50 Jt"
            badgeColor="bg-teal-50 text-teal-700 border-teal-200"
            subtitle="Belanja Langsung &amp; Kwitansi sah"
        />

        <x-stat-card
            title="Pejabat Pengadaan"
            :value="$stats['routing_pp'] ?? 0"
            icon="users"
            color="amber"
            badge="Rp 50 - 200 Jt"
            badgeColor="bg-amber-50 text-amber-700 border-amber-200"
            subtitle="Telaah teknis &amp; negosiasi harga"
        />

        <x-stat-card
            title="PPK Mandiri"
            :value="$stats['routing_ppk'] ?? 0"
            icon="check"
            color="blue"
            badge="&ge; Rp 200 Jt"
            badgeColor="bg-blue-50 text-[#0969da] border-blue-200"
            subtitle="4 akun PPK aktif (tanpa memo pengadaan)"
        />
    </div>

    {{-- 3. Filter Bar --}}
    <x-filter-bar
        :action="route('paket.index')"
        searchPlaceholder="Cari kode paket, nama paket, atau nomor surat..."
    >
        <x-slot:filters>
            <select
                name="status"
                data-auto-submit
                class="h-10 rounded-xl border border-slate-200 bg-slate-50/60 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all"
            >
                <option value="">Semua Status Paket</option>
                <option value="terdaftar" {{ request('status') === 'terdaftar' ? 'selected' : '' }}>Terdaftar</option>
                <option value="reviu_dokumen" {{ request('status') === 'reviu_dokumen' ? 'selected' : '' }}>Reviu Dokumen</option>
                <option value="menunggu_approval_ppk" {{ request('status') === 'menunggu_approval_ppk' ? 'selected' : '' }}>Menunggu Persetujuan PPK</option>
                <option value="perlu_perbaikan" {{ request('status') === 'perlu_perbaikan' ? 'selected' : '' }}>Perlu Perbaikan</option>
                <option value="siap_upload_dokumen_ppbj" {{ request('status') === 'siap_upload_dokumen_ppbj' ? 'selected' : '' }}>Siap Kontrak / Belanja</option>
                <option value="belanja_langsung_selesai" {{ request('status') === 'belanja_langsung_selesai' ? 'selected' : '' }}>Kwitansi Sah (Belanja Langsung)</option>
                <option value="spk_terbit" {{ request('status') === 'spk_terbit' ? 'selected' : '' }}>Kontrak Terbit</option>
                <option value="selesai" {{ request('status') === 'selesai' ? 'selected' : '' }}>Selesai</option>
            </select>

            <select
                name="jalur_routing"
                data-auto-submit
                class="h-10 rounded-xl border border-slate-200 bg-slate-50/60 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all"
            >
                <option value="">Semua Jalur Paket</option>
                <option value="langsung_sd_50jt" {{ request('jalur_routing') === 'langsung_sd_50jt' ? 'selected' : '' }}>&le; 50 Juta (Langsung)</option>
                <option value="pp_50jt_sd_200jt" {{ request('jalur_routing') === 'pp_50jt_sd_200jt' ? 'selected' : '' }}>50 - 200 Juta (Pejabat Pengadaan)</option>
                <option value="ppk_diatas_200jt" {{ request('jalur_routing') === 'ppk_diatas_200jt' ? 'selected' : '' }}>&ge; 200 Juta (PPK Mandiri)</option>
            </select>

            <select
                name="jenis_pengadaan"
                data-auto-submit
                class="h-10 rounded-xl border border-slate-200 bg-slate-50/60 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all"
            >
                <option value="">Semua Jenis Pengadaan</option>
                <option value="barang" {{ request('jenis_pengadaan') === 'barang' ? 'selected' : '' }}>Barang</option>
                <option value="jasa" {{ request('jenis_pengadaan') === 'jasa' ? 'selected' : '' }}>Jasa</option>
                <option value="konstruksi" {{ request('jenis_pengadaan') === 'konstruksi' ? 'selected' : '' }}>Konstruksi</option>
                <option value="jasa_lainnya" {{ request('jenis_pengadaan') === 'jasa_lainnya' ? 'selected' : '' }}>Jasa Lainnya</option>
                <option value="jasa_konsultansi" {{ request('jenis_pengadaan') === 'jasa_konsultansi' ? 'selected' : '' }}>Jasa Konsultansi</option>
            </select>
        </x-slot:filters>
    </x-filter-bar>

    {{-- 4. Antrean & Daftar Paket --}}
    @include('paket.partials.index-ready-permohonan')
    @include('paket.partials.index-revisi-queue')
    @include('paket.partials.index-paket-table')
    @include('paket.partials.index-mutasi-ppk')

    {{-- 5. Modal Interaktif --}}
    @include('paket.partials.index-modals')

</div>
@endsection
