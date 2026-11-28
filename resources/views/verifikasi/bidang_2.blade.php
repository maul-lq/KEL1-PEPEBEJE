{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ruang pemantauan berkas Staf Bidang II yang merangkai KPI, filter pencarian, partial fullscreen, dan partial split-view.
--}}
@extends('layouts.app')

@section('title', 'Pemantauan Berkas Masuk - SIM-PBJ')

{{--
   Seksi Konten Pemantauan Berkas Staf Bidang II (`verifikasi.bidang_2`).

  Tujuan: Menormalisasi koleksi `$permohonanMasuk` menjadi struktur JSON `normalizedItems` untuk `trackingManager`
          serta menyusun partial fullscreen dan split-view agar struktur markup mudah dipelihara.
  Parameter (Data dari VerifikasiParalelController::verifikasiBidang2): `$permohonanMasuk`.
  Nilai kembali: Halaman HTML ruang pemantauan berkas baca-saja tanpa formulir persetujuan.
  Contoh pemanggilan: `return view('verifikasi.bidang_2', compact('permohonanMasuk'));`
--}}
@section('content')
@php
    $rawCollection = isset($permohonanMasuk) ? $permohonanMasuk : ($permohonanList ?? collect());

    $totalPermohonanCount = $rawCollection->count();
    $belumDitelaahCount = $rawCollection->whereIn('status_permohonan', ['diajukan', 'menunggu_bidang_2', 'cek_mak_perencanaan'])->count();
    $memoMakCount = $rawCollection->filter(fn ($p) => ! empty($p->kode_mak))->count();

    $normalizedItems = $rawCollection->map(function($p) {
        $status = $p->status_permohonan ?? $p->status ?? 'diajukan';
        return [
            'id' => $p->nomor_surat,
            'nomor' => $p->nomor_surat,
            'nomor_surat' => $p->nomor_surat,
            'judul' => $p->perihal ?? $p->judul_pengadaan ?? 'Pengadaan Barang/Jasa',
            'perihal' => $p->perihal ?? $p->judul_pengadaan ?? 'Pengadaan Barang/Jasa',
            'jenis' => ucfirst($p->jenis_pengadaan ?? 'Barang'),
            'deskripsi' => $p->tujuan_pengadaan_ringkas ?? 'Pengadaan barang/jasa untuk kebutuhan operasional institusi.',
            'status' => ucfirst(str_replace('_', ' ', $status)),
            'statusRaw' => $status,
            'pemohon' => $p->unit->nama_unit ?? $p->kode_unit ?? ($p->user->name ?? 'Unit Pengusul'),
            'kode_unit' => $p->kode_unit ?? '',
            'kode_mak' => $p->kode_mak ?? null,
            'penanggungJawab' => $p->unit->nama_unit ?? $p->kode_unit ?? 'Bagian Perencanaan',
            'anggaran' => (float)($p->anggaran_diajukan ?? $p->estimasi_total_pagu ?? 0),
            'anggaran_formatted' => 'Rp ' . number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu ?? 0, 0, ',', '.'),
            'tanggal' => $p->tanggal_pengajuan ? date('d M Y', strtotime($p->tanggal_pengajuan)) : date('d M Y'),
            'tanggal_pengajuan' => $p->tanggal_pengajuan ?? '',
            'fileName' => $p->file_surat_permohonan ? basename($p->file_surat_permohonan) : 'Surat_Permohonan.pdf',
            'dokumenList' => $p->dokumen_lampiran_list,
            'alasan_revisi' => $p->alasan_revisi ?? null,
            'isApproved' => in_array(strtolower($status), ['disetujui', 'selesai']),
        ];
    })->values();
@endphp

<div x-data="trackingManager" data-items="{{ json_encode($normalizedItems, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG) }}" class="space-y-6 max-w-7xl mx-auto px-4 sm:px-6 lg:px-8 py-6">

    <!-- 1. HEADER HALAMAN & ROLE BADGE -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div x-show="viewMode === 'fullscreen'" class="mb-3">
                <button @click="viewMode = 'split'" type="button"
                        class="inline-flex items-center gap-2 px-3.5 py-1.5 bg-slate-100 hover:bg-[#0969da] hover:text-white text-slate-700 font-bold text-xs rounded-xl transition-all duration-200 cursor-pointer shadow-xs">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span>Kembali ke Daftar Pengajuan</span>
                </button>
            </div>

            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]"
                    x-text="viewMode === 'fullscreen' ? 'Detail & Tracking Pengajuan' : 'Tracking Pengajuan Pengadaan'">
                    Tracking Pengajuan Pengadaan
                </h1>
            </div>
            <p class="mt-1 text-xs md:text-sm text-slate-500 leading-relaxed"
               x-text="viewMode === 'fullscreen'
                    ? 'Pantau status, kelengkapan berkas, dan riwayat pemeriksaan.'
                    : 'Pantau status berkas usulan, kerangka acuan, dan pos anggaran.'">
                Pantau status berkas usulan, kerangka acuan, dan pos anggaran.
            </p>
        </div>

        <div class="flex items-center gap-2 shrink-0">
            @if(Auth::check())
                <span class="inline-flex items-center gap-1.5 rounded-full bg-blue-50 border border-blue-200/80 px-3 py-1 text-xs font-bold text-[#0969da]">
                    <span class="size-2 rounded-full bg-[#0969da]"></span>
                    {{ Auth::user()->roleEntity->label ?? 'Pemantau Berkas Masuk' }}
                </span>
            @endif

            @if(Auth::check() && Auth::user()->hasPermission('permohonan.create'))
                <button x-show="viewMode !== 'fullscreen'"
                        @click="openModalCreate()"
                        type="button"
                        class="inline-flex items-center justify-center h-9 px-4 rounded-xl bg-[#0969da] hover:bg-blue-700 text-white font-bold text-xs transition-all shadow-sm gap-1.5 cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                    </svg>
                    <span>Permohonan Baru</span>
                </button>
            @endif
        </div>
    </div>

    <!-- 2. KPI STAT CARDS -->
    <div x-show="viewMode === 'split'" class="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div class="bg-white rounded-xl border border-slate-200/80 p-4 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-xs font-medium text-slate-400 block">Total Permohonan Masuk</span>
                <span class="text-2xl font-extrabold text-[#213153] mt-0.5 block font-mono">{{ $totalPermohonanCount }}</span>
                <span class="text-[11px] text-slate-500 font-medium">Antrean berkas Srikandi</span>
            </div>
            <div class="size-11 rounded-xl bg-blue-50 text-[#0969da] flex items-center justify-center shrink-0">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M19 11H5m14 0a2 2 0 012 2v6a2 2 0 01-2 2H5a2 2 0 01-2-2v-6a2 2 0 012-2m14 0V9a2 2 0 00-2-2M5 11V9a2 2 0 012-2m0 0V5a2 2 0 012-2h6a2 2 0 012 2v2M7 7h10"/>
                </svg>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200/80 p-4 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-xs font-medium text-slate-400 block">Tahap Awal &amp; Cek Anggaran</span>
                <span class="text-2xl font-extrabold text-amber-600 mt-0.5 block font-mono">{{ $belumDitelaahCount }}</span>
                <span class="text-[11px] text-slate-500 font-medium">Usulan baru &amp; penentuan anggaran</span>
            </div>
            <div class="size-11 rounded-xl bg-amber-50 text-amber-600 flex items-center justify-center shrink-0">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
        </div>

        <div class="bg-white rounded-xl border border-slate-200/80 p-4 shadow-sm flex items-center justify-between">
            <div>
                <span class="text-xs font-medium text-slate-400 block">Anggaran Sudah Ditetapkan</span>
                <span class="text-2xl font-extrabold text-teal-600 mt-0.5 block font-mono">{{ $memoMakCount }}</span>
                <span class="text-[11px] text-slate-500 font-medium">Memiliki pos anggaran</span>
            </div>
            <div class="size-11 rounded-xl bg-teal-50 text-teal-600 flex items-center justify-center shrink-0">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/>
                </svg>
            </div>
        </div>
    </div>

    <!-- 3. FILTER & PENCARIAN -->
    <div x-show="viewMode === 'split'" class="bg-white rounded-xl border border-slate-200/80 p-4 shadow-sm">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 items-center">
            <div class="lg:col-span-2 flex items-center gap-2">
                <div class="relative w-full">
                    <input type="text"
                           x-model="searchQuery"
                           placeholder="Cari nomor surat atau judul pengadaan..."
                           class="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    <svg class="size-4 text-slate-400 absolute left-3 top-3 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z" />
                    </svg>
                </div>
                <button type="button"
                        class="h-10 px-4 bg-[#0969da] hover:bg-blue-700 text-white font-semibold text-xs rounded-lg transition-colors flex items-center gap-1.5 shrink-0 shadow-sm cursor-pointer">
                    <svg class="size-3.5 shrink-0 fill-none stroke-current" stroke-width="2.5" viewBox="0 0 24 24">
                        <circle cx="11" cy="11" r="7" />
                        <path stroke-linecap="round" d="M16 16l4.5 4.5" />
                    </svg>
                    <span>Cari</span>
                </button>
            </div>

            <div>
                <select x-model="filterStatus" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    <option value="Semua">Semua Status</option>
                    <option value="diajukan">Diajukan</option>
                    <option value="reviu_paralel">Pemeriksaan Berkas &amp; Anggaran</option>
                    <option value="disetujui">Disetujui</option>
                    <option value="perlu_revisi">Perlu Revisi</option>
                    <option value="ditolak">Ditolak</option>
                    <option value="selesai">Selesai</option>
                </select>
            </div>

            <div>
                <select x-model="filterJenis" class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                    <option value="Semua">Semua Jenis</option>
                    <option value="Barang">Barang</option>
                    <option value="Jasa">Jasa</option>
                    <option value="Konstruksi">Konstruksi</option>
                </select>
            </div>

            <div class="flex items-center gap-2">
                <input type="date" x-model="filterTanggal" class="w-full h-10 px-2.5 rounded-lg border border-slate-300 text-xs text-slate-600 focus:ring-2 focus:ring-[#0969da]/20 focus:border-[#0969da] outline-none">
                <button @click="resetFilters()" type="button" class="h-10 px-3 bg-slate-100 hover:bg-slate-200 text-slate-700 font-semibold text-xs rounded-lg transition-colors flex items-center justify-center shrink-0 cursor-pointer" title="Reset Filter">
                    <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 4v5h.582m15.356 2A8.001 8.001 0 004.582 9m0 0H9m11 11v-5h-.581m0 0a8.003 8.003 0 01-15.357-2m15.357 2H15"/>
                    </svg>
                    <span class="ml-1">Reset</span>
                </button>
            </div>
        </div>
    </div>

    @include('verifikasi.partials.bidang2-fullscreen')
    @include('verifikasi.partials.bidang2-split-view')

</div>
@endsection
