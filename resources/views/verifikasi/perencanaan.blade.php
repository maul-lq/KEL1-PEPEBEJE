{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : View Blade ini rancang untuk workspace Subbagian Perencanaan PNJ yang mencakup
              KPI pagu/sisa MAK, antrean alokasi rekening MAK beserta penunjukan 1 dari 4 akun PPK,
              pemecahan (split) usulan per MAK, serta pengelolaan kunci/buka rekening MAK.
--}}
@extends('layouts.app')

@section('title', 'Verifikasi Anggaran - Subbagian Perencanaan PNJ')

{{--
   Seksi Konten Verifikasi Anggaran & Pengelolaan MAK (`verifikasi.perencanaan`).

  Tujuan: menyajikan dua antrean kerja (usulan belum beralokasi dan daftar MAK DIPA) lengkap
          dengan kontrol penahanan anggaran (`hold`), penguncian permanen rekening, dan split MAK.
  Parameter (Data dari VerifikasiParalelController::verifikasiPerencanaan):
    - `$permohonanAntrean`, `$permohonanSudahMak`, `$makList`, `$ppkUsers`.
  Nilai kembali: Halaman HTML pusat manajemen alokasi anggaran MAK DIPA Bagian Perencanaan.
  Contoh pemanggilan: `return view('verifikasi.perencanaan', compact(...));`
--}}
@section('content')
<div class="mx-auto max-w-[1650px] space-y-8">

    <!-- 1. HEADER HALAMAN & ROLE PILL (Figma 565:17450) -->
    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-xs">
            <ul class="list-disc list-inside space-y-1 text-xs font-medium">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                    Verifikasi Anggaran &amp; Pagu
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 border border-teal-200/80 px-3.5 py-1 text-xs font-bold text-teal-800">
                <span class="size-2 rounded-full bg-teal-600 animate-pulse"></span>
                Subbagian Perencanaan PNJ
            </span>
        </div>
    </div>

    <!-- 2. STEPPER SIKLUS PENGADAAN (TAHAP 2: VERIFIKASI PARALEL) -->
    <x-stepper-8-siklus :currentStep="2" status="reviu_paralel" />

    <!-- 3. KPI STAT CARDS -->
    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card title="Total Pagu Anggaran" 
                     :value="'Rp ' . number_format($makList->sum('pagu_anggaran'), 0, ',', '.')" 
                     subtitle="Pagu anggaran tahun ini" 
                     color="blue" />

        <x-stat-card title="Sisa Pagu Bebas" 
                     :value="'Rp ' . number_format($makList->sum('sisa_pagu_mak'), 0, ',', '.')" 
                     subtitle="Siap dialokasikan" 
                     color="teal" />

        <x-stat-card title="Antrean Usulan Menunggu" 
                     :value="$permohonanAntrean->count()" 
                     subtitle="Menunggu cek anggaran" 
                     color="amber" />

        <x-stat-card title="Anggaran Ditahan" 
                     :value="\App\Models\PermohonanPengadaan::where('status_anggaran', 'hold')->count()" 
                     subtitle="Pagu belum mencukupi" 
                     color="rose" />
    </div>

    <!-- 4. SECTION 1: ANTREAN USULAN PERMOHONAN MENUNGGU ALOKASI ANGGARAN -->
    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-lg font-bold text-[#213153]">Antrean Pemilihan Pos Anggaran</h2>
            </div>
            <span class="rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-[#0969da] self-start sm:self-auto">
                {{ $permohonanAntrean->count() }} antrean
            </span>
        </div>

        @if($permohonanAntrean->isEmpty())
            <div class="p-8 text-center text-slate-400">
                <svg class="size-12 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <p class="text-xs font-medium">Tidak ada usulan yang menunggu pos anggaran.</p>
            </div>
        @else
            <div class="space-y-6">
                @foreach($permohonanAntrean as $p)
                    @php
                        $vpWadir = $p->verifikasiParalel->where('role_verifikator', 'wadir_2')->first();
                        $vpPpk = $p->verifikasiParalel->where('role_verifikator', 'ppk')->first();
                        $isRevisi = ($p->revisi_ke > 0) || !empty($p->alasan_revisi) || !empty($p->nomor_surat_revisi) || in_array($vpWadir?->status_keputusan, ['ditolak', 'revisi']) || ($vpPpk?->status_keputusan === 'ditolak');
                    @endphp
                    <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-5 md:p-6 space-y-4">
                        
                        <!-- Header Baris Usulan -->
                        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200/60">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="font-mono text-sm font-bold text-[#0969da]">{{ $p->nomor_surat }}</span>
                                    <x-status-badge :status="$p->status_permohonan ?? $p->status" size="sm" />
                                    @if($isRevisi)
                                        <span class="rounded-full bg-amber-500/10 text-amber-800 border border-amber-300 px-2 py-0.5 text-[10px] font-bold">
                                            Revisi ke-{{ $p->revisi_ke ?? 1 }}
                                        </span>
                                    @endif
                                </div>
                                <div class="text-xs text-slate-500 mt-0.5">
                                    Unit: <strong class="text-slate-800">{{ $p->unit->nama_unit ?? $p->kode_unit }}</strong> &bull;
                                    Diajukan: {{ $p->tanggal_pengajuan ? date('d/m/Y', strtotime($p->tanggal_pengajuan)) : '-' }}
                                    @if(!empty($p->nomor_memo_cek_mak))
                                        &bull; Memo B2: <strong class="text-indigo-700 font-mono">{{ $p->nomor_memo_cek_mak }}</strong>
                                    @endif
                                </div>
                                <div class="flex flex-wrap items-center gap-2 mt-2">
                                    @if(Auth::user()?->hasPermission('permohonan.view_all') || (Auth::user()?->hasPermission('permohonan.view_own') && (int) $p->id_user === (int) Auth::id()))
                                        <a href="{{ route('permohonan.show', $p->nomor_surat) }}" 
                                           class="text-[11px] font-bold text-[#0969da] hover:underline inline-flex items-center gap-1">
                                            <span>Detail Penuh &amp; Silsilah &rarr;</span>
                                        </a>
                                    @endif
                                    @foreach($p->dokumen_lampiran_list as $doc)
                                        @if(strtoupper($doc['type'] ?? '') === 'PDF')
                                            <button type="button" 
                                                    @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '' }}' })"
                                                    class="text-[11px] font-medium text-slate-600 hover:text-[#0969da] border border-slate-200 bg-white px-2 py-0.5 rounded cursor-pointer">
                                                {{ $doc['name'] }}
                                            </button>
                                        @else
                                            <a href="{{ $doc['url'] }}" download 
                                               class="text-[11px] font-medium text-slate-600 hover:text-emerald-600 border border-slate-200 bg-white px-2 py-0.5 rounded">
                                                {{ $doc['name'] }} (Unduh)
                                            </a>
                                        @endif
                                    @endforeach
                                </div>
                            </div>
                            <div class="text-right">
                                <span class="text-[11px] text-slate-400 block">Estimasi Anggaran Usulan</span>
                                <span class="text-base font-extrabold text-[#0969da] font-mono">
                                    Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }}
                                </span>
                            </div>
                        </div>

                        <!-- Banner Usulan Hasil Revisi & Konteks Verifikator -->
                        @if($isRevisi)
                            <div class="rounded-xl border border-amber-300 bg-amber-50/80 p-4 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-2">
                                        <span class="rounded-md bg-amber-600 px-2.5 py-0.5 text-xs font-bold text-white shadow-xs">
                                            Usulan Hasil Revisi Pengusul
                                        </span>
                                        @if(!empty($p->nomor_surat_revisi))
                                            <span class="text-xs text-amber-900 font-mono">Asal Surat: {{ $p->nomor_surat_revisi }}</span>
                                        @endif
                                    </div>
                                    <span class="text-[11px] text-amber-800 font-medium">Periksa riwayat catatan verifikator di bawah</span>
                                </div>

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                                    <!-- Status Wadir 2 -->
                                    <div class="rounded-lg p-2.5 {{ $vpWadir && $vpWadir->status_keputusan === 'disetujui' ? 'bg-emerald-50 border border-emerald-200 text-emerald-900' : ($vpWadir && in_array($vpWadir->status_keputusan, ['ditolak', 'revisi']) ? 'bg-rose-50 border border-rose-200 text-rose-900' : 'bg-slate-50 border border-slate-200 text-slate-700') }}">
                                        <div class="font-bold flex items-center justify-between mb-1">
                                            <span>Wakil Direktur II:</span>
                                            @if($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                                <span class="rounded bg-emerald-200/80 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">Telah Disetujui</span>
                                            @elseif($vpWadir && in_array($vpWadir->status_keputusan, ['ditolak', 'revisi']))
                                                <span class="rounded bg-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-800">Meminta Revisi/Tolak</span>
                                            @else
                                                <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Belum Verifikasi</span>
                                            @endif
                                        </div>
                                        @if($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                            <p class="text-[11px] text-emerald-800">Memo: <strong class="font-mono">{{ $vpWadir->nomor_memo ?? '-' }}</strong>. Status disetujui tetap dipertahankan.</p>
                                        @elseif($vpWadir && $vpWadir->catatan_alasan)
                                            <p class="text-[11px] italic text-rose-700">&ldquo;{{ $vpWadir->catatan_alasan }}&rdquo;</p>
                                        @endif
                                    </div>

                                    <!-- Status PPK Terpilih -->
                                    <div class="rounded-lg p-2.5 {{ $vpPpk && $vpPpk->status_keputusan === 'disetujui' ? 'bg-teal-50 border border-teal-200 text-teal-900' : ($vpPpk && $vpPpk->status_keputusan === 'ditolak' ? 'bg-rose-50 border border-rose-200 text-rose-900' : 'bg-slate-50 border border-slate-200 text-slate-700') }}">
                                        <div class="font-bold flex items-center justify-between mb-1">
                                            <span>PPK ({{ $p->ppkAwal->nama ?? 'PPK Terpilih' }}):</span>
                                            @if($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                                <span class="rounded bg-teal-200/80 px-1.5 py-0.5 text-[10px] font-bold text-teal-800">Telah Disetujui</span>
                                            @elseif($vpPpk && $vpPpk->status_keputusan === 'ditolak')
                                                <span class="rounded bg-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-800">Meminta Revisi/Tolak</span>
                                            @else
                                                <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Belum Verifikasi</span>
                                            @endif
                                        </div>
                                        @if($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                            <p class="text-[11px] text-teal-800">Memo: <strong class="font-mono">{{ $vpPpk->nomor_memo ?? '-' }}</strong>. Status disetujui tetap dipertahankan jika PPK sama.</p>
                                        @elseif($vpPpk && $vpPpk->catatan_alasan)
                                            <p class="text-[11px] italic text-rose-700">&ldquo;{{ $vpPpk->catatan_alasan }}&rdquo;</p>
                                        @endif
                                    </div>
                                </div>

                                @if(!empty($p->alasan_revisi))
                                    <div class="text-xs text-amber-950 bg-white/80 p-2.5 rounded-lg border border-amber-200/70">
                                        <span class="font-bold">Catatan Perbaikan Dokumen oleh Pengusul:</span>
                                        <p class="italic text-[11px] text-slate-700 mt-0.5">&ldquo;{{ $p->alasan_revisi }}&rdquo;</p>
                                    </div>
                                @endif
                            </div>
                        @endif

                        <!-- Perihal -->
                        <div>
                            <h3 class="text-sm font-bold text-[#213153]">{{ $p->perihal ?? $p->judul_pengadaan }}</h3>
                            <p class="text-xs text-slate-600 mt-1">{{ $p->tujuan_pengadaan_ringkas ?? 'Pengadaan barang/jasa institusi PNJ' }}</p>
                        </div>

                        <!-- Form Alokasi MAK (POST /verifikasi/perencanaan/mak) with Live Pagu Calculation -->
                        <form action="{{ route('verifikasi.perencanaan.mak') }}" 
                              method="POST" 
                              x-data="verifikasiMakForm"
                              data-selected-mak="{{ $p->kode_mak ?? '' }}"
                              data-nominal="{{ (float) ($p->anggaran_diajukan ?? $p->estimasi_total_pagu ?? 0) }}"
                              data-keputusan="setuju"
                              class="rounded-xl bg-white p-4 md:p-5 border border-slate-200/80 space-y-4">
                            @csrf
                            <input type="hidden" name="nomor_surat" value="{{ $p->nomor_surat }}">

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                
                                <!-- Pilih MAK -->
                                <div class="space-y-1 md:col-span-2">
                                    <label for="kode_mak_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                        Pilih Pos Anggaran <span class="text-rose-500">*</span>
                                    </label>
                                    <select id="kode_mak_{{ $p->nomor_surat }}" 
                                            name="kode_mak" 
                                            required 
                                            x-model="selectedMak"
                                            @change="updateMakInfo($event)"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-mono font-medium text-slate-800 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                        <option value="">-- Pilih Pos Anggaran yang Tersedia --</option>
                                        @foreach($makList as $mak)
                                            <option value="{{ $mak->kode_mak }}" 
                                                    data-sisa="{{ (float) $mak->sisa_pagu_mak }}"
                                                    {{ $mak->is_locked ? 'disabled' : '' }}
                                                    {{ ($p->kode_mak === $mak->kode_mak) ? 'selected' : '' }}>
                                                [{{ $mak->kode_mak }}] {{ $mak->uraian_mak }} &bull; Sisa Pagu: Rp {{ number_format($mak->sisa_pagu_mak, 0, ',', '.') }} ({{ $mak->sumber_dana }}) {{ $mak->is_locked ? '[TERKUNCI]' : '' }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Live Pagu Sufficiency Callout Banner -->
                                <template x-if="selectedMak && paguSisa > 0 && nominal > paguSisa">
                                    <div class="md:col-span-2 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 flex items-start gap-2.5">
                                        <svg class="size-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                        <div>
                                            <strong class="font-bold">Peringatan Ketercukupan Pagu:</strong>
                                            Nominal usulan (Rp <span x-text="Number(nominal).toLocaleString('id-ID')"></span>) melebihi sisa pagu rekening aktif (Rp <span x-text="Number(paguSisa).toLocaleString('id-ID')"></span>). Disarankan memilih opsi <strong>Tahan Anggaran</strong> atau gunakan fitur <strong>Pecah Anggaran</strong> di bawah.
                                        </div>
                                    </div>
                                </template>

                                <!-- Nominal Alokasi Anggaran -->
                                <div class="space-y-1">
                                    <div class="flex items-center justify-between">
                                        <label for="nominal_alokasi_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                            Nominal Alokasi Anggaran (Rp) <span class="text-rose-500">*</span>
                                        </label>
                                        <span class="text-xs font-bold text-[#0969da] font-mono" x-text="nominal ? 'Rp ' + Number(nominal).toLocaleString('id-ID') : 'Rp 0'"></span>
                                    </div>
                                    <input type="number" 
                                           id="nominal_alokasi_{{ $p->nomor_surat }}" 
                                           name="nominal_alokasi" 
                                           x-model="nominal"
                                           step="0.01" 
                                           min="1" 
                                           required 
                                           class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                </div>

                                <!-- Keputusan Anggaran Toggle -->
                                <div class="space-y-1">
                                    <label class="block text-xs font-bold text-slate-700">Keputusan Alokasi Anggaran <span class="text-rose-500">*</span></label>
                                    <div class="grid grid-cols-2 gap-2 pt-0.5">
                                        <label class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs font-bold transition-all"
                                               :class="keputusan === 'setuju' ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-600'">
                                            <input type="radio" name="keputusan_anggaran" value="setuju" x-model="keputusan" class="text-emerald-600 focus:ring-emerald-500">
                                            <span>Setujui Pos Anggaran</span>
                                        </label>
                                        <label class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs font-bold transition-all"
                                               :class="keputusan === 'tahan' ? 'border-rose-500 bg-rose-50 text-rose-800' : 'border-slate-200 bg-white text-slate-600'">
                                            <input type="radio" name="keputusan_anggaran" value="tahan" x-model="keputusan" class="text-rose-600 focus:ring-rose-500">
                                            <span>Tahan Anggaran</span>
                                        </label>
                                    </div>
                                </div>

                                <!-- Pilih PPK Penerima Memo Anggaran -->
                                <div class="space-y-1">
                                    <label for="id_user_ppk_awal_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                        Pilih PPK Penerima <span class="text-rose-500">*</span>
                                    </label>
                                    <select required id="id_user_ppk_awal_{{ $p->nomor_surat }}" 
                                            name="id_user_ppk_awal" 
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                        <option value="">-- Pilih Pejabat Pembuat Komitmen (PPK) --</option>
                                        @foreach($ppkUsers ?? [] as $ppk)
                                            <option value="{{ $ppk->id_user }}" {{ (int) $p->id_user_ppk_awal === (int) $ppk->id_user ? 'selected' : '' }}>
                                                {{ $ppk->nama }} ({{ $ppk->jabatan ?? 'PPK' }})
                                            </option>
                                        @endforeach
                                    </select>
                                </div>

                                <!-- Nomor Memo Ketersediaan Anggaran -->
                                <div class="space-y-1">
                                    <label for="nomor_memo_ketersediaan_mak_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                        Nomor Memo Ketersediaan Anggaran
                                    </label>
                                    <input type="text" 
                                           id="nomor_memo_ketersediaan_mak_{{ $p->nomor_surat }}" 
                                           name="nomor_memo_ketersediaan_mak" 
                                           value="{{ $p->nomor_memo_ketersediaan_mak ?? ('MEMO-PRC/MAK/' . date('Y') . '/' . rand(100, 999)) }}"
                                           placeholder="Contoh: MEMO-PRC/MAK/2026/001"
                                           class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                </div>

                                <!-- Catatan Perencanaan -->
                                <div class="space-y-1 md:col-span-2">
                                    <label for="catatan_anggaran_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                        Catatan Anggaran (Opsional)
                                    </label>
                                    <textarea id="catatan_anggaran_{{ $p->nomor_surat }}" 
                                              name="catatan_anggaran" 
                                              rows="2" 
                                              placeholder="Contoh: Menggunakan dana BOPTN 2026, pos anggaran siap diteruskan ke Wadir II & PPK."
                                              class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 placeholder-slate-400 focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20"></textarea>
                                </div>
                            </div>

                            <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
                                <div class="text-[11px] text-slate-500">
                                    @if($vpWadir && $vpWadir->status_keputusan === 'disetujui' && $vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                        <span class="text-emerald-700 font-semibold flex items-center gap-1">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            Wadir II dan PPK sudah menyetujui. Berkas langsung dilanjutkan ke Unit Pengadaan.
                                        </span>
                                    @elseif($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                        <span class="text-indigo-700 font-medium flex items-center gap-1">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            Wadir II sudah menyetujui sebelumnya. Memo diteruskan ke PPK.
                                        </span>
                                    @elseif($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                        <span class="text-teal-700 font-medium flex items-center gap-1">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                            PPK sudah menyetujui sebelumnya. Memo diteruskan ke Wadir II.
                                        </span>
                                    @endif
                                </div>
                                <button type="submit" 
                                        class="inline-flex items-center gap-2 rounded-xl bg-[#0969da] px-6 py-2.5 text-xs font-bold text-white shadow-md shadow-[#0969da]/20 hover:bg-blue-700 transition-all cursor-pointer">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Simpan &amp; Teruskan Memo Anggaran</span>
                                </button>
                            </div>
                        </form>

                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <!-- 4b. SECTION 1B: DAFTAR USULAN YANG TELAH MEMILIKI MAK -->
    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6" x-data="verifikasiMakList">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-lg font-bold text-[#213153]">Usulan Sudah Memilih Pos Anggaran</h2>
            </div>
            <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 self-start sm:self-auto">
                {{ $permohonanSudahMak->count() }} usulan
            </span>
        </div>

        @if($permohonanSudahMak->isEmpty())
            <div class="p-8 text-center text-slate-400">
                <p class="text-xs font-medium">Belum ada usulan yang memiliki pos anggaran.</p>
            </div>
        @else
            <div class="overflow-x-auto rounded-xl border border-slate-100">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50/80 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                        <tr>
                            <th class="px-4 py-3">No. Surat</th>
                            <th class="px-4 py-3">Unit Pengusul</th>
                            <th class="px-4 py-3">Perihal Pengadaan</th>
                            <th class="px-4 py-3">Pos Anggaran</th>
                            <th class="px-4 py-3 text-right">Nilai Alokasi</th>
                            <th class="px-4 py-3 text-center">Status</th>
                            <th class="px-4 py-3 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($permohonanSudahMak as $sm)
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-4 py-3 font-mono font-bold text-[#0969da] whitespace-nowrap">
                                    {{ $sm->nomor_surat }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                    {{ $sm->unit->nama_unit ?? $sm->kode_unit }}
                                </td>
                                <td class="px-4 py-3 max-w-xs truncate text-slate-800 font-medium" title="{{ $sm->judul_pengadaan ?? $sm->perihal }}">
                                    {{ $sm->judul_pengadaan ?? $sm->perihal }}
                                </td>
                                <td class="px-4 py-3 whitespace-nowrap">
                                    <span class="font-mono font-bold text-indigo-700">[{{ $sm->kode_mak }}]</span>
                                    <div class="text-[11px] text-slate-500 truncate max-w-xs">{{ $sm->anggaranMak?->uraian_mak ?? '-' }}</div>
                                </td>
                                <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">
                                    Rp {{ number_format($sm->anggaran_diajukan ?? $sm->estimasi_total_pagu ?? 0, 0, ',', '.') }}
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <x-status-badge :status="$sm->status_permohonan ?? $sm->status" size="sm" />
                                </td>
                                <td class="px-4 py-3 text-center whitespace-nowrap">
                                    <button type="button" 
                                            @click="expandedSurat = (expandedSurat === '{{ $sm->nomor_surat }}' ? null : '{{ $sm->nomor_surat }}')"
                                            class="inline-flex items-center gap-1 rounded-lg border border-indigo-200 bg-indigo-50 px-2.5 py-1 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 transition-colors cursor-pointer">
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        <span x-text="expandedSurat === '{{ $sm->nomor_surat }}' ? 'Tutup' : 'Ubah Pos'"></span>
                                    </button>
                                </td>
                            </tr>
                            <tr x-show="expandedSurat === '{{ $sm->nomor_surat }}'" x-cloak class="bg-indigo-50/40">
                                <td colspan="7" class="p-4 border-b border-indigo-100">
                                    <form action="{{ route('verifikasi.perencanaan.mak') }}" method="POST" class="bg-white p-4 rounded-xl border border-indigo-200 space-y-4">
                                        @csrf
                                        <input type="hidden" name="nomor_surat" value="{{ $sm->nomor_surat }}">
                                        <div class="flex items-center justify-between pb-2 border-b border-slate-100">
                                            <h4 class="font-bold text-xs text-[#213153]">Penyesuaian Pos Anggaran (Nomor Surat: {{ $sm->nomor_surat }})</h4>
                                            <span class="text-[11px] text-slate-500">Pagu saat ini: Rp {{ number_format($sm->anggaran_diajukan ?? $sm->estimasi_total_pagu ?? 0, 0, ',', '.') }}</span>
                                        </div>
                                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                                            <div>
                                                <label class="block text-xs font-bold text-slate-700 mb-1">Ganti Pos Anggaran <span class="text-rose-500">*</span></label>
                                                <select name="kode_mak" required class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none">
                                                    @foreach($makList as $mak)
                                                        <option value="{{ $mak->kode_mak }}" {{ $sm->kode_mak === $mak->kode_mak ? 'selected' : '' }} {{ $mak->is_locked ? 'disabled' : '' }}>
                                                            [{{ $mak->kode_mak }}] {{ $mak->uraian_mak }} (Sisa: Rp {{ number_format($mak->sisa_pagu_mak, 0, ',', '.') }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-xs font-bold text-slate-700 mb-1">Nominal Alokasi (Rp) <span class="text-rose-500">*</span></label>
                                                <input type="number" name="nominal_alokasi" step="0.01" min="1" required value="{{ (float) ($sm->anggaran_diajukan ?? $sm->estimasi_total_pagu ?? 0) }}" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none">
                                            </div>
                                            <div>
                                                <label class="block text-xs font-bold text-slate-700 mb-1">Pilih PPK Penerima Memo</label>
                                                <select name="id_user_ppk_awal" class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:outline-none">
                                                    @foreach($ppkUsers ?? [] as $ppk)
                                                        <option value="{{ $ppk->id_user }}" {{ (int) $sm->id_user_ppk_awal === (int) $ppk->id_user ? 'selected' : '' }}>
                                                            {{ $ppk->nama }} ({{ $ppk->jabatan ?? 'PPK' }})
                                                        </option>
                                                    @endforeach
                                                </select>
                                            </div>
                                            <div>
                                                <label class="block text-xs font-bold text-slate-700 mb-1">Keputusan</label>
                                                <select name="keputusan_anggaran" required class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-emerald-700 focus:border-[#0969da] focus:outline-none">
                                                    <option value="setuju">Setujui &amp; Simpan Pos Anggaran</option>
                                                    <option value="tahan">Tahan Anggaran</option>
                                                </select>
                                            </div>
                                            <div class="md:col-span-2">
                                                <label class="block text-xs font-bold text-slate-700 mb-1">Catatan Penyesuaian Anggaran</label>
                                                <input type="text" name="catatan_anggaran" placeholder="Alasan penyesuaian pos anggaran..." class="w-full rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs focus:border-[#0969da] focus:outline-none">
                                            </div>
                                        </div>
                                        <div class="flex justify-end gap-2 pt-2 border-t border-slate-100">
                                            <button type="button" @click="expandedSurat = null" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-semibold text-slate-600 hover:bg-slate-50">Batal</button>
                                            <button type="submit" class="px-5 py-2 rounded-xl bg-indigo-600 text-xs font-bold text-white hover:bg-indigo-700 shadow-sm">Simpan Perubahan Anggaran</button>
                                        </div>
                                    </form>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>

    <!-- 5. SECTION 2: FORM PEMOTONGAN / PEMECAHAN (SPLIT MAK) BERDASARKAN POS REKENING -->
    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6"
         x-data="splitMakManager"
         data-config="{{ json_encode(['permohonanList' => $permohonanAntrean, 'makList' => $makList], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
        
        <div class="pb-4 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-2">
            <div>
                <h2 class="text-lg font-bold text-[#213153]">Pecah Pos Anggaran</h2>
                <p class="text-xs text-slate-500 mt-0.5">
                    Bagi satu usulan ke beberapa pos anggaran berbeda.
                </p>
            </div>
            
            <button type="button" 
                    @click="addRow()" 
                    class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-[#213153] hover:bg-slate-50 transition-colors cursor-pointer self-start md:self-auto">
                <svg class="size-3.5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Tambah Baris Pecahan</span>
            </button>
        </div>

        <form action="{{ route('verifikasi.perencanaan.split') }}" method="POST" class="space-y-5">
            @csrf

            <!-- Pilih Surat Induk & Alasan -->
            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-slate-700">Pilih Surat Usulan Induk yang Akan Dipecah <span class="text-rose-500">*</span></label>
                    <select name="nomor_surat_induk" 
                            x-model="selectedIndukNomor" 
                            @change="onSelectInduk()" 
                            required
                            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                        <option value="">-- Pilih Surat Permohonan Induk --</option>
                        @foreach($permohonanAntrean as $p)
                            <option value="{{ $p->nomor_surat }}">
                                [{{ $p->nomor_surat }}] {{ $p->perihal ?? $p->judul_pengadaan }} (Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-bold text-slate-700">Alasan Pemecahan Anggaran <span class="text-rose-500">*</span></label>
                    <input type="text" 
                           name="alasan_pemecahan" 
                           required 
                           placeholder="Contoh: Pemisahan belanja modal peralatan lab dan belanja bahan habis pakai..."
                           class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                </div>
            </div>

            <!-- LIVE BUDGET GAUGE METER -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
                <div>
                    <span class="text-slate-400 block font-medium">Pagu Usulan Induk:</span>
                    <span class="font-extrabold text-[#213153] text-sm font-mono" 
                          x-text="'Rp ' + Number(parentTotalPagu).toLocaleString('id-ID')"></span>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Total Teralokasi Pecahan:</span>
                    <span class="font-extrabold text-sm font-mono" 
                          :class="isExceeding ? 'text-rose-600' : 'text-[#0969da]'"
                          x-text="'Rp ' + Number(totalAllocated).toLocaleString('id-ID')"></span>
                </div>
                <div>
                    <span class="text-slate-400 block font-medium">Sisa Pagu Usulan Induk:</span>
                    <span class="font-extrabold text-sm font-mono" 
                          :class="remainingPagu < 0 ? 'text-rose-600' : 'text-emerald-700'"
                          x-text="'Rp ' + Number(remainingPagu).toLocaleString('id-ID')"></span>
                </div>
            </div>

            <template x-if="isExceeding">
                <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-center gap-2">
                    <svg class="size-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                    <span><strong>Pagu Melebihi Batas:</strong> Total pagu pecahan tidak boleh melebihi pagu usulan induk. Sesuaikan kembali rincian pecahan.</span>
                </div>
            </template>

            <!-- TABEL DINAMIS BARIS PECAHAN (SUB-BERKAS) -->
            <div class="space-y-3">
                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Rincian Berkas Usulan Pecahan (Minimal 2 Baris)</h3>

                <div class="space-y-3">
                    <template x-for="(row, idx) in subBerkas" :key="idx">
                        <div class="p-4 rounded-xl border border-slate-200 bg-white grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                            
                            <div class="md:col-span-3 space-y-1">
                                <label class="text-[11px] font-bold text-slate-600">Nomor Surat Pecahan</label>
                                <input type="text" 
                                       :name="'items[' + idx + '][nomor_surat_pecahan]'" 
                                       x-model="row.nomor_surat_pecahan" 
                                       required 
                                       placeholder="Nomor surat pecahan..."
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                            </div>

                            <div class="md:col-span-4 space-y-1">
                                <label class="text-[11px] font-bold text-slate-600">Judul / Item Kegiatan Pecahan</label>
                                <input type="text" 
                                       :name="'items[' + idx + '][judul_pengadaan]'" 
                                       x-model="row.judul_pengadaan" 
                                       required 
                                       placeholder="Perihal pecahan..."
                                       class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                            </div>

                            <div class="md:col-span-3 space-y-1">
                                <label class="text-[11px] font-bold text-slate-600">Alokasikan ke Pos Anggaran</label>
                                <select :name="'items[' + idx + '][kode_mak]'" 
                                        x-model="row.kode_mak" 
                                        required 
                                        class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                                    <option value="">-- Pilih Pos Anggaran --</option>
                                    <template x-for="mak in makList" :key="mak.kode_mak">
                                        <option :value="mak.kode_mak" 
                                                :disabled="mak.is_locked"
                                                x-text="'[' + mak.kode_mak + '] ' + mak.uraian_mak + ' (Sisa: Rp ' + Number(mak.sisa_pagu_mak).toLocaleString('id-ID') + ')'"></option>
                                    </template>
                                </select>
                            </div>

                            <div class="md:col-span-2 space-y-1 flex items-center gap-2">
                                <div class="flex-1 space-y-1">
                                    <label class="text-[11px] font-bold text-slate-600">Estimasi Pagu (Rp)</label>
                                    <input type="number" 
                                           :name="'items[' + idx + '][estimasi_pagu_pecahan]'" 
                                           x-model="row.estimasi_pagu_pecahan" 
                                           min="1" 
                                           step="0.01" 
                                           required 
                                           class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                                </div>

                                <button type="button" 
                                        @click="removeRow(idx)" 
                                        :disabled="subBerkas.length <= 2"
                                        title="Hapus baris pecahan"
                                        class="size-8 rounded-lg border border-slate-200 flex items-center justify-center text-slate-400 hover:text-rose-600 hover:border-rose-200 disabled:opacity-30 disabled:cursor-not-allowed mt-5 transition-colors">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>

                        </div>
                    </template>
                </div>
            </div>

            <!-- Submit Split Button -->
            <div class="flex justify-end pt-3 border-t border-slate-100">
                <button type="submit" 
                        :disabled="!isValid"
                        class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-7 py-2.5 text-xs font-bold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer">
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                    <span>Proses Pemecahan (Split) Berkas Permohonan</span>
                </button>
            </div>
        </form>

    </div>

    <!-- 6. SECTION 3: KATALOG MASTER REKENING MAK DIPA & MODAL TAMBAH MAK -->
    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
            <div>
                <h2 class="text-lg font-bold text-[#213153]">Daftar Pos Anggaran</h2>
            </div>

            <button type="button" 
                    @click="$dispatch('open-modal', 'modal-tambah-mak')"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#0969da] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-blue-700 transition-all cursor-pointer self-start sm:self-auto">
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Tambah Pos Anggaran</span>
            </button>
        </div>

        <!-- Tabel Pos Anggaran -->
        <div class="overflow-x-auto rounded-xl border border-slate-100">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                    <tr>
                        <th class="px-4 py-3">Kode Pos</th>
                        <th class="px-4 py-3">Uraian Kegiatan</th>
                        <th class="px-4 py-3">Sumber Dana</th>
                        <th class="px-4 py-3 text-center">Tahun</th>
                        <th class="px-4 py-3 text-right">Pagu Awal</th>
                        <th class="px-4 py-3 text-right">Sisa Pagu Bebas</th>
                        <th class="px-4 py-3 text-center">Status Akun</th>
                        <th class="px-4 py-3 text-center">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($makList as $mak)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-4 py-3 font-mono font-bold text-[#0969da]">{{ $mak->kode_mak }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-800">{{ $mak->uraian_mak }}</td>
                            <td class="px-4 py-3">
                                <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700">
                                    {{ $mak->sumber_dana }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-center font-mono text-slate-600">{{ $mak->tahun_anggaran }}</td>
                            <td class="px-4 py-3 text-right font-mono text-slate-600">
                                Rp {{ number_format($mak->pagu_anggaran, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">
                                Rp {{ number_format($mak->sisa_pagu_mak, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center">
                                @if($mak->is_locked)
                                    <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-bold text-rose-800">Terkunci</span>
                                @else
                                    <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">Terbuka</span>
                                @endif
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                @if($mak->is_locked)
                                    <form action="{{ route('verifikasi.perencanaan.mak.unlock', $mak->kode_mak) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" 
                                                title="Buka Kunci Pos Anggaran"
                                                class="inline-flex items-center gap-1 rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 hover:bg-emerald-100 hover:border-emerald-400 transition-colors cursor-pointer">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                                            <span>Buka Kunci</span>
                                        </button>
                                    </form>
                                @else
                                    <form action="{{ route('verifikasi.perencanaan.mak.lock', $mak->kode_mak) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" 
                                                title="Kunci Pos Anggaran"
                                                class="inline-flex items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-100 hover:border-rose-400 transition-colors cursor-pointer">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            <span>Kunci</span>
                                        </button>
                                    </form>
                                @endif
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- 7. MODAL TAMBAH REKENING MAK DIPA BARU -->
    <x-modal id="modal-tambah-mak"
             title="Tambah Pos Anggaran"
             subtitle="Pendaftaran pos anggaran baru Kampus PNJ"
             maxWidth="2xl"
             :show="old('from_tambah_mak_modal') === '1' || $errors->hasAny(['kode_mak', 'uraian_mak', 'pagu_anggaran', 'sumber_dana', 'tahun_anggaran', 'catatan_mak'])">
        <form action="{{ route('verifikasi.perencanaan.mak.store') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="from_tambah_mak_modal" value="1">

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-700">Kode Pos Anggaran <span class="text-rose-500">*</span></label>
                    <input type="text" 
                           name="kode_mak" 
                           value="{{ old('from_tambah_mak_modal') === '1' ? old('kode_mak') : '' }}"
                           required 
                           placeholder="Contoh: MAK-TIK-2026-004 atau 023.17.WA.521211"
                           class="w-full rounded-xl border {{ $errors->has('kode_mak') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    @error('kode_mak')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-700">Sumber Dana <span class="text-rose-500">*</span></label>
                    <select name="sumber_dana" 
                            required 
                            class="w-full rounded-xl border {{ $errors->has('sumber_dana') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                        <option value="BOPTN" {{ old('sumber_dana') === 'BOPTN' ? 'selected' : '' }}>Dana BOPTN</option>
                        <option value="PNBP" {{ old('sumber_dana') === 'PNBP' ? 'selected' : '' }}>Dana Mandiri Kampus (PNBP)</option>
                        <option value="Rupiah Murni" {{ old('sumber_dana') === 'Rupiah Murni' ? 'selected' : '' }}>Rupiah Murni (APBN)</option>
                        <option value="Hibah / Kerjasama" {{ old('sumber_dana') === 'Hibah / Kerjasama' ? 'selected' : '' }}>Hibah / Kerjasama</option>
                    </select>
                    @error('sumber_dana')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1 md:col-span-2">
                    <label class="text-xs font-bold text-slate-700">Uraian Kegiatan <span class="text-rose-500">*</span></label>
                    <input type="text" 
                           name="uraian_mak" 
                           value="{{ old('uraian_mak') }}"
                           required 
                           placeholder="Contoh: Belanja Bahan Penunjang Laboratorium Komputer dan Cloud AI"
                           class="w-full rounded-xl border {{ $errors->has('uraian_mak') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    @error('uraian_mak')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-700">Tahun Anggaran <span class="text-rose-500">*</span></label>
                    <input type="number" 
                           name="tahun_anggaran" 
                           value="{{ old('tahun_anggaran', date('Y')) }}" 
                           min="2020" 
                           max="2035" 
                           required
                           class="w-full rounded-xl border {{ $errors->has('tahun_anggaran') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    @error('tahun_anggaran')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1">
                    <label class="text-xs font-bold text-slate-700">Pagu Awal Anggaran (Rp) <span class="text-rose-500">*</span></label>
                    <input type="number" 
                           name="pagu_anggaran" 
                           value="{{ old('pagu_anggaran') }}"
                           min="1" 
                           step="0.01" 
                           required 
                           placeholder="Contoh: 150000000"
                           class="w-full rounded-xl border {{ $errors->has('pagu_anggaran') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    @error('pagu_anggaran')
                        <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                    @enderror
                </div>

                <div class="space-y-1 md:col-span-2">
                    <label class="text-xs font-bold text-slate-700">Catatan Rekening (Opsional)</label>
                    <textarea name="catatan_mak" 
                              rows="2" 
                              placeholder="Keterangan alokasi anggaran atau pos penunjang..."
                              class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">{{ old('catatan_mak') }}</textarea>
                </div>
            </div>

            <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
                <button type="button" 
                        @click="$dispatch('close-modal', 'modal-tambah-mak')" 
                        class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                    Batal
                </button>
                <button type="submit" 
                        class="rounded-xl bg-[#0969da] px-5 py-2 text-xs font-bold text-white hover:bg-blue-700 shadow-md shadow-[#0969da]/20 transition-all cursor-pointer">
                    Simpan Pos Anggaran
                </button>
            </div>
        </form>
    </x-modal>

</div>
@endsection
