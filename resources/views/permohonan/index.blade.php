{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View utama SPA Tracking & Daftar Permohonan Pengadaan yang menyatukan header,
              bar filter, tampilan fullscreen/split-view, serta modal pengajuan, revisi, dan hapus.
--}}
@extends('layouts.app')

@section('title', 'Tracking Pengajuan - SIM-PBJ')

{{--
   Seksi Konten Halaman Pelacakan & Daftar Permohonan (`permohonan.index`).

  Tujuan: menyerahkan koleksi `$permohonanList` ke komponen `trackingManager` melalui atribut
          `data-items` lalu merender partial filter, mode fullscreen/split-view, serta modal aksinya.
  Parameter (Data dari PermohonanPengadaanController::permohonanIndex):
    - `$permohonanList` (LengthAwarePaginator|Collection<PermohonanPengadaan>).
  Nilai kembali: Halaman HTML split-view daftar usulan, panel detail, dan modal aksinya.
  Contoh pemanggilan: `return view('permohonan.index', compact('permohonanList', ...));`
--}}
@section('content')
<div x-data="trackingManager"
     data-items="{{ isset($permohonanList) ? json_encode($permohonanList->items() ?? $permohonanList) : '[]' }}"
     data-default-status="Semua"
     data-current-user-id="{{ Auth::id() ?? 0 }}"
     data-can-view-all="{{ Auth::user()?->hasPermission('permohonan.view_all') ? 'true' : 'false' }}"
     data-initial-q="{{ request('q', request('keyword', '')) }}"
     data-initial-status="{{ request('status', '') }}"
     data-initial-jenis="{{ request('jenis', request('type', 'Semua')) }}"
     data-initial-tanggal="{{ request('tanggal', '') }}"
     class="space-y-6 mx-1 px-4 sm:px-6 lg:px-8 py-6">

    <!-- 1. HEADER SECTION (Figma 455:6666, 465:8991, 506:1335) -->
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <!-- Tombol Kembali Mode Fullscreen (Figma 465:9002 / 506:1346) -->
            <div x-show="viewMode === 'fullscreen'" class="mb-3">
                <button @click="viewMode = 'split'" type="button" 
                        class="inline-flex items-center gap-2 text-sm font-bold text-[#4A4A4A] hover:text-gray-700 transition-colors cursor-pointer group">
                    <svg class="size-4 transition-transform group-hover:-translate-x-1" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M10 19l-7-7m0 0l7-7m-7 7h18"/>
                    </svg>
                    <span>Kembali</span>
                </button>
            </div>

            <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]"
                x-text="viewMode === 'fullscreen' ? 'Detail & Tracking Pengajuan' : 'Tracking Pengajuan'">
                Tracking Pengajuan
            </h1>
            <p class="mt-1 text-sm text-slate-500"
               x-text="viewMode === 'fullscreen' 
                    ? 'Pantau status, dokumen, dan riwayat proses pengajuan ini.' 
                    : 'Pilih pengajuan di daftar untuk melihat detail.'">
                Pilih pengajuan di daftar untuk melihat detail.
            </p>
        </div>

        <!-- AREA TOMBOL KANAN ATAS (Figma 498:4945 / 498:5127) -->
        <div class="flex items-center gap-3">
            {{-- Tombol Permohonan Baru (Berbasis Permission RBAC) --}}
            @if(Auth::user()->hasPermission('permohonan.create'))
                <button x-show="viewMode !== 'fullscreen'" 
                        @click="openCreateModal()" 
                        data-action="openCreateModal()" 
                        type="button" 
                        class="inline-flex items-center justify-center h-11 px-5 rounded-xl bg-[#0969da] hover:bg-blue-700 text-white font-bold text-sm transition-all shadow-sm hover:shadow-md gap-2 cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"/>
                    </svg>
                    <span>Permohonan Baru</span>
                </button>
            @endif

            {{-- Tombol Hapus / Batalkan saat mode Fullscreen --}}
            @if(Auth::user()->hasPermission('permohonan.delete'))
                <button x-show="viewMode === 'fullscreen' && selectedItem" 
                        @click="openHapusModal(selectedItem)" 
                        type="button" 
                        class="inline-flex items-center justify-center h-10 px-5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs transition-all shadow-sm gap-2 cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                    </svg>
                    <span>Hapus Pengajuan</span>
                </button>
            @elseif(Auth::user()->hasPermission('permohonan.create'))
                <template x-if="viewMode === 'fullscreen' && canCancelOwnItem(selectedItem)">
                    <button @click="openHapusModal(selectedItem)" 
                            type="button" 
                            class="inline-flex items-center justify-center h-10 px-5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-bold text-xs transition-all shadow-sm gap-2 cursor-pointer">
                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/>
                        </svg>
                        <span>Batalkan Pengajuan</span>
                    </button>
                </template>
            @endif
        </div>
    </div>

    {{-- Banner Validasi Form --}}
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50/90 p-4 shadow-xs text-rose-800 space-y-1">
            <div class="flex items-center gap-2 font-bold text-xs text-rose-900">
                <svg class="size-4 shrink-0 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span>Mohon periksa kendala berikut:</span>
            </div>
            <ul class="list-disc list-inside text-xs space-y-0.5 pl-1">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('permohonan.partials.index-filter-bar')

    @include('permohonan.partials.index-fullscreen-mode')

    @include('permohonan.partials.index-split-list-and-detail')

    @include('permohonan.partials.create-modal')

    @include('permohonan.partials.revisi-modal')

    <!-- ========================================================================= -->
    <!-- 7. MODAL 4: HAPUS PENGAJUAN (Figma 744:7604 / Frame 385)                   -->
    <!-- ========================================================================= -->
    @if(Auth::user()->hasAnyPermission(['permohonan.delete', 'permohonan.create']))
        @include('permohonan.partials.delete-modal')
    @endif

</div>
@endsection
