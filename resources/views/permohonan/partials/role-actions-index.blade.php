{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : Partial Blade ini menampilkan banner aksi cepat berbasis izin RBAC dan status aktif surat
              di bagian bawah panel detail ringkas pada halaman `permohonan/index.blade.php`.
--}}
{{--
   Partial Banner Aksi Cepat Peran di Indeks Permohonan (`permohonan.partials.role-actions-index`).

  Tujuan: menampilkan tombol tindak lanjut secara kumulatif hanya ketika pengguna memiliki izin RBAC
          yang relevan sekaligus surat yang dipilih memang sedang berada pada giliran peran tersebut.
  Parameter: Menggunakan konteks `auth()->user()` dan objek reaktif Alpine `selectedItem`.
  Nilai kembali: Daftar kartu banner CTA kontekstual yang otomatis terkunci setelah tahap selesai.
  Contoh pemanggilan: `@include('permohonan.partials.role-actions-index')`
--}}
@php
    $u = auth()->user();

    $canPerencanaan = $u && $u->hasAnyPermission(['anggaran.mak_alokasi', 'permohonan.split_mak']);
    $canWadir2      = $u && $u->hasPermission('verifikasi.wadir_2_decide');
    $canPpkAwal     = $u && $u->hasPermission('verifikasi.ppk_approve');
    $canPpkDokumen  = $u && $u->hasPermission('reviu.ppk') && \Illuminate\Support\Facades\Route::has('ppk.persetujuan-dokumen.index');
    $canPpbj        = $u && $u->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.reassign_ppk', 'spk.create', 'permohonan.split_jenis']) && \Illuminate\Support\Facades\Route::has('paket.index');
    $canMonitorPp   = $u && $u->canMonitorPp() && \Illuminate\Support\Facades\Route::has('monitor-pp.index');
    $canPp          = $u && $u->hasPermission('reviu.pp') && \Illuminate\Support\Facades\Route::has('kontrak.index');
    $canPerlengkapan= $u && $u->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign']) && \Illuminate\Support\Facades\Route::has('penerimaan.index');
    $canKeuangan    = $u && $u->hasAnyPermission(['pembayaran.pencairan_sp2d', 'pembayaran.spp_terbitkan']) && \Illuminate\Support\Facades\Route::has('pembayaran.index');
@endphp

<div class="space-y-2.5">
    {{-- menyembunyikan tombol pilih pos anggaran begitu pos anggaran surat tersebut sudah ditetapkan. --}}
    @if($canPerencanaan)
        <div x-show="canPerencanaanAct(selectedItem)"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Cek Anggaran Perencanaan</span>
                    <span class="text-[11px] text-slate-500 block truncate">Pilih pos anggaran, alokasi pagu, dan PPK awal.</span>
                </div>
            </div>
            <button @click="viewMode = 'fullscreen'" type="button"
                    class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700 cursor-pointer">
                <span>Pilih Pos Anggaran</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </button>
        </div>
    @endif

    {{-- menyembunyikan tombol proses persetujuan Wadir II jika belum ditetapkan anggaran atau sudah disetujui. --}}
    @if($canWadir2)
        <div x-show="canWadir2Act(selectedItem)"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Persetujuan Wadir II</span>
                    <span class="text-[11px] text-slate-500 block truncate">Tetapkan keputusan persetujuan pimpinan.</span>
                </div>
            </div>
            <button @click="viewMode = 'fullscreen'" type="button"
                    class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700 cursor-pointer">
                <span>Proses Persetujuan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </button>
        </div>
    @endif

    {{-- menyembunyikan tombol persetujuan awal PPK bila surat bukan milik akun ini atau sudah disetujui. --}}
    @if($canPpkAwal)
        <div x-show="canPpkAwalAct(selectedItem)"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Persetujuan Awal PPK</span>
                    <span class="text-[11px] text-slate-500 block truncate">Tinjau usulan pengadaan dan pos anggaran.</span>
                </div>
            </div>
            <button @click="viewMode = 'fullscreen'" type="button"
                    class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700 cursor-pointer">
                <span>Proses Persetujuan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </button>
        </div>
    @endif

    @if($canPpkDokumen)
        <div x-show="selectedItem && (selectedItem.currentTahap || 1) >= 4"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Persetujuan Dokumen Paket PPK</span>
                    <span class="text-[11px] text-slate-500 block truncate">Tinjau dan setujui dokumen paket pengadaan.</span>
                </div>
            </div>
            <a href="{{ route('ppk.persetujuan-dokumen.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700">
                <span>Buka Persetujuan Dokumen</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif

    @if($canPpbj)
        <div x-show="selectedItem && (canRegisterPaketAct(selectedItem) || (selectedItem.currentTahap || 1) >= 3)"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Paket Pengadaan</span>
                    <span class="text-[11px] text-slate-500 block truncate">Buat paket pengadaan, tentukan jalur, dan unggah kontrak kerja.</span>
                </div>
            </div>
            <a href="{{ route('paket.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700">
                <span>Buka Paket Pengadaan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif

    @if($canMonitorPp && !$canPpbj)
        <div x-show="selectedItem && (selectedItem.currentTahap || 1) >= 4"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-purple-50/70 border-purple-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-purple-700 text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Pantau Pejabat Pengadaan</span>
                    <span class="text-[11px] text-slate-500 block truncate">Pantau pemeriksaan dokumen dan negosiasi harga.</span>
                </div>
            </div>
            <a href="{{ route('monitor-pp.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-purple-700 hover:bg-purple-800">
                <span>Pantau Pejabat Pengadaan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif

    @if($canPp)
        <div x-show="selectedItem && (selectedItem.currentTahap || 1) >= 4"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-amber-50/70 border-amber-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-amber-600 text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Reviu Pejabat Pengadaan</span>
                    <span class="text-[11px] text-slate-500 block truncate">Periksa spesifikasi teknis dan negosiasi harga rekanan.</span>
                </div>
            </div>
            <a href="{{ route('kontrak.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-amber-600 hover:bg-amber-700">
                <span>Buka Pemeriksaan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif

    @if($canPerlengkapan)
        <div x-show="selectedItem && (selectedItem.currentTahap || 1) >= 6"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-blue-50/70 border-blue-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-[#0969da] text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Penerimaan Barang</span>
                    <span class="text-[11px] text-slate-500 block truncate">Periksa barang masuk dan buat bukti serah terima.</span>
                </div>
            </div>
            <a href="{{ route('penerimaan.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-[#0969da] hover:bg-blue-700">
                <span>Buka Penerimaan</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif

    @if($canKeuangan)
        <div x-show="selectedItem && (selectedItem.currentTahap || 1) >= 7"
             class="flex flex-wrap items-center justify-between gap-3 p-3.5 rounded-xl border bg-emerald-50/70 border-emerald-200 shadow-xs">
            <div class="flex items-center gap-3 min-w-0">
                <div class="size-9 shrink-0 rounded-full bg-emerald-600 text-white flex items-center justify-center">
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-bold text-[#213153] block truncate">Tagihan &amp; Pembayaran</span>
                    <span class="text-[11px] text-slate-500 block truncate">Verifikasi berkas tagihan dan catat pencairan dana.</span>
                </div>
            </div>
            <a href="{{ route('pembayaran.index') }}"
               class="inline-flex items-center gap-1.5 h-9 px-4 rounded-lg text-white font-bold text-xs shadow-xs transition-colors shrink-0 bg-emerald-600 hover:bg-emerald-700">
                <span>Buka Pembayaran</span>
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    @endif
</div>
