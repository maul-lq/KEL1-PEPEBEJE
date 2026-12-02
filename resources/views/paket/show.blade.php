{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini rancang untuk menampilkan detail spesifikasi satu paket pengadaan,
              progres 8 siklusnya, lalu merangkai partial berkas usulan awal serta dokumen siklus
              dan riwayat reviu PP/PPK maupun mutasi PPK.
--}}
@extends('layouts.app')

@section('title', 'Detail Paket Pengadaan ' . ($paket->kode_paket ?? $paket->nomor_paket) . ' - SIM-PBJ PNJ')

{{--
   Seksi Konten Detail Paket Pengadaan (`paket.show`).

  Tujuan: memetakan seluruh varian `status_paket` ke nomor tahap 1..8 lewat `$stepMap` dan
          membedakan tombol aksi antara paket Belanja Langsung (<=50jt) dengan paket kontrak SPK/PPK.
  Parameter (Data dari PaketPengadaanController::show):
    - `$paket` (PaketPengadaan): Entitas paket beserta relasi permohonan, PPK, PP, vendor, dan reviu.
  Nilai kembali: Halaman HTML rincian paket lengkap dengan stepper 8 tahap pengadaan.
  Contoh pemanggilan: `return view('paket.show', compact('paket'));`
--}}
@section('content')
<div class="space-y-6">

    @php
        // memetakan status paket yang beragam dari jalur langsung, PP, dan PPK ke langkah 3..8 pada stepper.
        $stepMap = [
            'terdaftar' => 3,
            'reviu_dokumen' => 4,
            'menunggu_reviu_pp' => 4,
            'menunggu_approval_ppk' => 4,
            'menunggu_reviu_ppk' => 4,
            'perlu_perbaikan' => 4,
            'reviu_dokumen_disetujui' => 4,
            'disetujui_ppk_siap_belanja_pp' => 5,
            'siap_upload_dokumen_ppbj' => 5,
            'belanja_langsung' => 5,
            'belanja_langsung_selesai' => 5,
            'spk_terbit' => 5,
            'surat_pesanan_terbit' => 5,
            'surat_kontrak_terbit' => 5,
            'pengiriman' => 6,
            'pemeriksaan_fisik' => 6,
            'penerimaan_pending' => 6,
            'penerimaan_tidak_sesuai' => 6,
            'bast_terbit' => 7,
            'penerimaan_selesai' => 7,
            'pengajuan_pembayaran' => 7,
            'reviu_memo' => 7,
            'perintah_bayar' => 7,
            'spp_terbit' => 7,
            'pencairan' => 8,
            'sp2d_lunas' => 8,
            'lunas' => 8,
            'selesai' => 8,
        ];
        $currentStep = $stepMap[$paket->status_paket] ?? 3;
        $isBelanjaLangsung = $paket->jalur_routing === 'langsung_sd_50jt' || (float)($paket->nilai_hps ?: $paket->alokasi_pagu_paket) <= 50000000;
    @endphp

    {{-- 1. Stepper 8 Siklus --}}
    <x-stepper-8-siklus :currentStep="$currentStep" :status="$paket->status_paket" />

    {{-- 2. Header & Action Bar --}}
    <div class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-100 pb-5 mb-6">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-[#0969da] border border-blue-200 font-mono">
                        {{ $paket->kode_paket ?? $paket->nomor_paket }}
                    </span>
                    <x-status-badge :status="$paket->status_paket" size="sm" />
                </div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">{{ $paket->nama_paket }}</h1>
                <p class="text-xs text-slate-500 mt-0.5">
                    Terdaftar pada {{ $paket->tanggal_registrasi_paket ? \Carbon\Carbon::parse($paket->tanggal_registrasi_paket)->format('d F Y') : '-' }} &bull; Unit Pengadaan: {{ $paket->ppbjUser->nama ?? '-' }}
                </p>
            </div>

            <div class="flex items-center gap-2.5 shrink-0 flex-wrap">
                <a
                    href="{{ route('paket.index') }}"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
                >
                    &larr; Kembali
                </a>

                @if($isBelanjaLangsung)
                    @if($paket->nomor_kwitansi_belanja)
                        <span class="px-3.5 py-2 rounded-xl bg-teal-50 border border-teal-200 text-teal-800 text-xs font-bold inline-flex items-center gap-1.5">
                            <svg class="size-4 text-teal-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Kwitansi Sah: {{ $paket->nomor_kwitansi_belanja }}
                        </span>
                    @elseif($paket->status_paket === \App\Models\PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                        <span class="px-3.5 py-2 rounded-xl bg-amber-50 border border-amber-200 text-amber-800 text-xs font-bold inline-flex items-center gap-1.5">
                            Menunggu Persetujuan Dokumen PPK
                        </span>
                    @elseif(Auth::user() && Auth::user()->hasPermission('paket.create') && in_array($paket->status_paket, [\App\Models\PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ, 'disetujui']))
                        <a
                            href="{{ route('paket.index', ['selected' => $paket->nomor_paket, 'action' => 'belanja-langsung']) }}"
                            class="px-4 py-2 rounded-xl bg-teal-600 text-xs font-bold text-white hover:bg-teal-700 shadow-sm transition inline-flex items-center gap-1.5"
                        >
                            <span>Eksekusi Belanja Langsung</span>
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </a>
                    @endif
                @else
                    <a
                        href="{{ route('kontrak.index') }}"
                        class="px-4 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-1.5"
                    >
                        <span>Modul Kontrak Pengadaan</span>
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </a>
                @endif
            </div>
        </div>

        {{-- 3. Grid Spesifikasi Paket & Pagu --}}
        <div class="grid grid-cols-1 md:grid-cols-3 gap-6">

            {{-- Kolom 1: Spesifikasi Pengadaan --}}
            <div class="rounded-xl bg-slate-50/70 p-5 border border-slate-100 space-y-3">
                <h3 class="text-xs font-bold text-[#213153] uppercase tracking-wider">Spesifikasi Pengadaan</h3>
                <dl class="space-y-2 text-xs">
                    <div>
                        <dt class="text-slate-400">Jenis Pengadaan:</dt>
                        <dd class="font-bold text-slate-800 capitalize">{{ str_replace('_', ' ', $paket->jenis_pengadaan) }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Metode Pengadaan:</dt>
                        <dd class="font-bold text-slate-800">{{ $paket->metode_pengadaan }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Jalur Pengadaan:</dt>
                        <dd class="mt-0.5">
                            @if($paket->jalur_routing === 'ppk_diatas_200jt')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-100 text-purple-800">
                                    &ge; 200 Juta (PPK Mandiri)
                                </span>
                            @elseif($paket->jalur_routing === 'pp_50jt_sd_200jt')
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 text-amber-800">
                                    50 - 200 Juta (Pejabat Pengadaan &amp; PPK)
                                </span>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-100 text-teal-800">
                                    &le; 50 Juta (Belanja Langsung)
                                </span>
                            @endif
                        </dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Nomor Memo Unit Pengadaan:</dt>
                        <dd class="font-mono text-slate-800">
                            {{ $paket->nomor_memo_ppbj ?? '(Tanpa Memo Pengadaan)' }}
                        </dd>
                    </div>
                    @if($paket->file_dokumen_pengadaan)
                        <div>
                            <dt class="text-slate-400">Dokumen Pengadaan:</dt>
                            <dd class="mt-0.5">
                                <a href="{{ asset('storage/' . $paket->file_dokumen_pengadaan) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline font-mono text-[11px]">
                                    {{ basename($paket->file_dokumen_pengadaan) }}
                                </a>
                            </dd>
                        </div>
                    @endif
                </dl>
            </div>

            {{-- Kolom 2: Keuangan & Perkiraan Harga --}}
            <div class="rounded-xl bg-slate-50/70 p-5 border border-slate-100 space-y-3">
                <h3 class="text-xs font-bold text-[#213153] uppercase tracking-wider">Keuangan &amp; Perkiraan Harga</h3>
                <dl class="space-y-2 text-xs">
                    <div>
                        <dt class="text-slate-400">Perkiraan Harga:</dt>
                        <dd class="text-lg font-bold font-mono text-emerald-600">
                            Rp {{ number_format($paket->nilai_hps, 0, ',', '.') }}
                        </dd>
                    </div>
                    @if($paket->nilai_hasil_negosiasi)
                        <div>
                            <dt class="text-slate-400">Hasil Negosiasi:</dt>
                            <dd class="text-sm font-bold font-mono text-[#0969da]">
                                Rp {{ number_format($paket->nilai_hasil_negosiasi, 0, ',', '.') }}
                            </dd>
                        </div>
                    @endif
                    <div>
                        <dt class="text-slate-400">Rekanan Terhubung:</dt>
                        <dd class="font-semibold text-slate-800">
                            {{ $paket->vendor->nama_vendor ?? 'Belum ada rekanan terkait' }}
                        </dd>
                    </div>
                </dl>
            </div>

            {{-- Kolom 3: Pejabat Penanggung Jawab --}}
            <div class="rounded-xl bg-slate-50/70 p-5 border border-slate-100 space-y-3">
                <h3 class="text-xs font-bold text-[#213153] uppercase tracking-wider">Pejabat Penanggung Jawab</h3>
                <dl class="space-y-2 text-xs">
                    <div>
                        <dt class="text-slate-400">Unit Pengadaan:</dt>
                        <dd class="font-semibold text-slate-800">{{ $paket->ppbjUser->nama ?? '-' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Pejabat Pengadaan:</dt>
                        <dd class="font-semibold text-slate-800">{{ $paket->ppUser->nama ?? 'Tidak Ditugaskan' }}</dd>
                    </div>
                    <div>
                        <dt class="text-slate-400">Pejabat Pembuat Komitmen (PPK):</dt>
                        <dd class="font-bold text-[#213153]">
                            {{ $paket->ppkUser->nama ?? ($paket->jalur_routing === 'langsung_sd_50jt' ? '(Belanja Langsung Unit Pengadaan)' : 'Belum Ditugaskan') }}
                        </dd>
                        @if($paket->alasan_pengalihan_ppk)
                            <div class="mt-1 text-[11px] text-amber-700 bg-amber-50 rounded-md p-1.5 border border-amber-200">
                                <span class="font-bold">Alasan Alih Tugas:</span> {{ $paket->alasan_pengalihan_ppk }}
                            </div>
                        @endif
                    </div>
                </dl>
            </div>

        </div>
    </div>

    {{-- 4-7. Dossier Permohonan & Dokumen Rangkaian Siklus --}}
    @include('paket.partials.show-permohonan-dossier')
    @include('paket.partials.show-siklus-and-audit')

</div>
@endsection
