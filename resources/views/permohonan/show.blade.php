{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : View Blade ini kami susun untuk menampilkan detail menyeluruh satu permohonan pengadaan,
              progres 8 siklus vertikal, kartu ringkasan unit & pagu, serta partial lampiran dan
              aksi tindak lanjut berbasis peran.
--}}
@extends('layouts.app')

@section('title', 'Detail Permohonan - ' . $permohonan->nomor_surat)

{{--
   Seksi Konten Halaman Detail Permohonan Pengadaan (`permohonan.show`).

  Tujuan: menerjemahkan status permohonan berjalan ke nomor tahap 1..8 lalu menyusun rincian
          riwayat keputusan paralel, paket turunan, kontrak, BAST, dan pembayaran terkait.
  Parameter (Data dari PermohonanPengadaanController::permohonanShow):
    - `$permohonan` (PermohonanPengadaan), `$makList` (Collection<AnggaranMAK>), `$ppkUsers` (Collection<User>).
  Nilai kembali: Halaman HTML detail lengkap surat pengadaan beserta aksi verifikasi atau revisi.
  Contoh pemanggilan: `return view('permohonan.show', compact('permohonan', 'makList', 'ppkUsers'));`
--}}
@section('content')
@php
    $st = strtolower((string) ($permohonan->status_permohonan ?? $permohonan->status ?? 'diajukan'));
    $displayStatus = $permohonan->isDiajukanPraMak()
        ? 'diajukan'
        : ($permohonan->status_permohonan ?? $permohonan->status ?? 'diajukan');
    $currentStep = $permohonan->hitungTahapSiklus();
@endphp

<div class="mx-auto max-w-[1650px] space-y-6">

    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-xs">
            <ul class="list-disc list-inside space-y-1 text-xs font-medium">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 1. HEADER HALAMAN & TOMBOL AKSI -->
    <div class="flex flex-wrap items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <a href="{{ route('permohonan.index') }}" 
               class="inline-flex size-10 items-center justify-center rounded-xl border border-slate-200/80 bg-white text-slate-600 shadow-xs hover:bg-slate-50 hover:text-[#0969da] transition-all"
               title="Kembali ke Daftar Permohonan">
                <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 19l-7-7 7-7"/></svg>
            </a>
            <div>
                <div class="flex items-center gap-2.5">
                    <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                        {{ $permohonan->perihal ?? $permohonan->judul_pengadaan }}
                    </h1>
                </div>
                <p class="text-xs md:text-sm text-slate-500 mt-1">
                    No. Surat Srikandi: <span class="font-mono font-bold text-[#0969da]">{{ $permohonan->nomor_surat }}</span> &bull;
                    Diajukan pada: {{ $permohonan->tanggal_pengajuan ? $permohonan->tanggal_pengajuan->format('d M Y H:i') : '-' }}
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2.5">
            <x-status-badge :status="$displayStatus" size="md" />

            @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                <a href="{{ route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $permohonan->nomor_surat]) }}" 
                   target="_blank"
                   class="inline-flex items-center gap-2 rounded-xl bg-[#0969da] px-4 py-2.5 text-xs font-bold text-white shadow-xs hover:bg-blue-700 transition-colors">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    Unduh PDF Resmi
                </a>
            @endif

            @if(Auth::user()->hasPermission('permohonan.delete') || (Auth::user()->hasPermission('permohonan.create') && (int) Auth::user()->id_user === (int) $permohonan->id_user && $permohonan->canBeDeletedByOwner()))
                <form action="{{ route('permohonan.destroy', $permohonan->nomor_surat) }}" 
                      method="POST" 
                      data-confirm="Apakah Anda yakin ingin membatalkan dan menghapus usulan pengadaan ini beserta seluruh data proses terkait? Tindakan ini tidak dapat dibatalkan."
                      class="inline-block">
                    @csrf
                    @method('DELETE')
                    <button type="submit" 
                            class="inline-flex items-center gap-1.5 rounded-xl border border-rose-200 bg-rose-50 px-3.5 py-2.5 text-xs font-bold text-rose-700 hover:bg-rose-100 transition-colors cursor-pointer">
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                        {{ Auth::user()->hasPermission('permohonan.delete') ? 'Hapus Pengajuan' : 'Batalkan Usulan' }}
                    </button>
                </form>
            @endif
        </div>
    </div>

    <!-- 2. KARTU RINGKASAN METADATA (x-stat-card) -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card title="Unit Pengusul" 
                     :value="$permohonan->unit->nama_unit ?? $permohonan->kode_unit" 
                     :subtitle="'Kode Unit: ' . $permohonan->kode_unit" 
                     color="blue" />

        <x-stat-card title="Pegawai Pemohon" 
                     :value="$permohonan->user->nama ?? '-'" 
                     :subtitle="'NIP: ' . ($permohonan->user->nip ?? '-')" 
                     color="navy" />

        <x-stat-card title="Estimasi Pagu" 
                     :value="'Rp ' . number_format($permohonan->estimasi_total_pagu ?? $permohonan->anggaran_diajukan, 0, ',', '.')" 
                     subtitle="Sesuai usulan" 
                     color="teal" />

        <x-stat-card title="Pos Anggaran" 
                     :value="$permohonan->kode_mak ?: 'Belum Ditetapkan'" 
                     :subtitle="$permohonan->anggaranMak->uraian_mak ?? 'Ditetapkan Bagian Perencanaan'" 
                     color="amber" />
    </div>

    {{-- Banner Informatif Alur Verifikasi Paralel (Wadir 2, Perencanaan, & PPK) --}}
    @php
        $vpWadir = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
        $vpPerencanaan = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'perencanaan');
        $vpPpk = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
    @endphp

    @if(in_array($st, ['reviu_paralel', 'menunggu_acc_wadir_ppk', 'menunggu_persetujuan_wadir2_dan_ppk'], true))
        @if($vpWadir?->status_keputusan === 'disetujui' && empty($permohonan->id_user_ppk_awal))
            <div class="rounded-2xl border border-indigo-200 bg-gradient-to-r from-indigo-50 to-blue-50 p-5 shadow-xs flex items-start gap-4">
                <div class="size-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-indigo-950 flex items-center gap-2">
                        <span>Wadir II Telah Menyetujui Usulan</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 text-emerald-800">Disetujui Wadir II</span>
                    </h3>
                    <p class="text-xs text-indigo-900/80 leading-relaxed">
                        Perlu penetapan pos anggaran dan penugasan PPK oleh Bagian Perencanaan di menu <a href="{{ route('verifikasi.perencanaan') }}" class="font-bold underline text-[#0969da]">Verifikasi Anggaran</a>.
                    </p>
                </div>
            </div>
        @elseif($vpWadir?->status_keputusan === 'disetujui' && !empty($permohonan->id_user_ppk_awal) && (!$vpPpk || $vpPpk->status_keputusan !== 'disetujui'))
            <div class="rounded-2xl border border-teal-200 bg-gradient-to-r from-teal-50 to-cyan-50 p-5 shadow-xs flex items-start gap-4">
                <div class="size-10 rounded-xl bg-teal-600 text-white flex items-center justify-center shrink-0 shadow-sm">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="space-y-1">
                    <h3 class="text-sm font-bold text-teal-950 flex items-center gap-2">
                        <span>Menunggu Persetujuan PPK</span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-100 text-teal-800">Menunggu Persetujuan PPK</span>
                    </h3>
                    <p class="text-xs text-teal-900/80 leading-relaxed">
                        Berkas sedang menunggu persetujuan awal dari <strong>{{ $permohonan->ppkAwal->nama ?? 'PPK Penanggung Jawab' }}</strong>.
                    </p>
                </div>
            </div>
        @endif
    @endif

    <!-- 3. KONTEN UTAMA DUA KOLOM -->
    <div class="grid gap-6 lg:grid-cols-3 items-start">

        <!-- KOLOM KIRI (2 COLS): PELACAKAN 8 SIKLUS & FORM REVISI -->
        <div class="lg:col-span-2 space-y-6">

            <!-- Stepper 8 Siklus Pelacakan -->
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-6">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <div>
                        <h2 class="text-xl font-bold text-[#213153]">Riwayat Tahapan</h2>
                    </div>
                    <span class="text-xs font-bold font-mono text-[#0969da]">Tahap {{ $currentStep }} dari 8</span>
                </div>

                <x-stepper-8-siklus mode="vertical" 
                                    :currentStep="$currentStep" 
                                    :status="$permohonan->status_permohonan ?? $permohonan->status" />
            </div>

            @include('permohonan.partials.show-revisi-or-rejected-card')

        </div>

        <!-- KOLOM KANAN (1 COL): CATATAN VERIFIKASI & SILSILAH BERKAS -->
        <div class="space-y-6">

            @include('permohonan.partials.show-documents-and-audit-sidebar')

            {{-- 🚀 PANEL AKSI CEPAT TINDAK LANJUT BERBASIS RBAC PERMISSIONS --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-100 space-y-4">
                <h3 class="text-lg font-bold text-slate-800 mb-2 flex items-center gap-2">
                    <svg class="size-5 text-[#0088E8]" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/>
                    </svg>
                    Tindak Lanjut &amp; Keputusan Verifikasi
                </h3>

                @include('permohonan.partials.role-actions-show', [
                    'nomorSurat' => $permohonan->nomor_surat,
                    'pagu' => $permohonan->anggaran_diajukan ?? $permohonan->estimasi_total_pagu,
                    'statusLabel' => $permohonan->status_permohonan ?? $permohonan->status,
                    'permohonan' => $permohonan,
                ])
            </div>

        </div>

    </div>

</div>
@endsection
