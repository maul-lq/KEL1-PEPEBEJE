{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : View Blade ini kami susun untuk menampilkan detail menyeluruh satu permohonan pengadaan,
              progres 8 siklus vertikal/horizontal, kartu ringkasan unit & pagu, jejak verifikasi
              paralel, lampiran berkas, dan aksi tindak lanjut berbasis peran.
--}}
@extends('layouts.app')

@section('title', 'Detail Permohonan - ' . $permohonan->nomor_surat)

{{--
   Seksi Konten Halaman Detail Permohonan Pengadaan (`permohonan.show`).

  Tujuan: Kami menerjemahkan status permohonan berjalan ke nomor tahap 1..8 lalu menyusun rincian
          riwayat keputusan paralel, paket turunan, kontrak, BAST, dan pembayaran terkait.
  Parameter (Data dari PermohonanPengadaanController::show):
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

            <!-- Catatan Penolakan Permanen atau Formulir Revisi -->
            @if($st === 'ditolak')
                <div class="rounded-2xl bg-rose-50/80 border border-rose-200 p-6 shadow-xs space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="size-8 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-rose-900">Usulan Permohonan Ditolak</h3>
                            <p class="text-xs text-rose-700 mt-0.5">Usulan ini telah ditolak secara permanen sehingga tidak dapat diajukan revisi.</p>
                        </div>
                    </div>

                    @php
                        $vpWadir = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
                        $vpPpk = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
                    @endphp
                    <div class="rounded-xl bg-white/90 p-4 border border-rose-200 shadow-xs space-y-3">
                        <div class="font-bold text-xs text-rose-950 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="size-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            Alasan Penolakan dari Penelaah (Wadir II &amp; PPK)
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-lg bg-purple-50/70 border border-purple-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-purple-900">1. Disposisi Wakil Direktur II:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpWadir?->status_keputusan, ['ditolak', 'revisi', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpWadir ? ucwords(str_replace('_', ' ', $vpWadir->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-purple-100">
                                    "{{ $vpWadir?->catatan_alasan ?: ($vpWadir?->catatan ?: 'Tidak ada catatan khusus dari Wadir II.') }}"
                                </p>
                            </div>

                            <div class="p-3 rounded-lg bg-blue-50/70 border border-blue-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-blue-900">2. Telaah PPK Penanggung Jawab:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpPpk?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpPpk ? ucwords(str_replace('_', ' ', $vpPpk->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-blue-100">
                                    "{{ $vpPpk?->catatan_alasan ?: ($vpPpk?->catatan ?: 'Tidak ada catatan khusus dari PPK.') }}"
                                </p>
                            </div>
                        </div>

                        @if($permohonan->alasan_revisi)
                            <div class="pt-2 border-t border-rose-200/60 text-[11px] text-rose-900">
                                <strong>Alasan Penolakan:</strong> {{ $permohonan->alasan_revisi }}
                            </div>
                        @endif
                    </div>
                </div>
            @elseif(in_array($st, ['revisi', 'perlu_revisi']) && Auth::user()->hasPermission('permohonan.revisi') && (Auth::user()->id_user === $permohonan->id_user || Auth::user()->hasPermission('permohonan.view_all')))
                <div class="rounded-2xl bg-amber-50/80 border border-amber-200 p-6 shadow-xs space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="size-8 rounded-xl bg-amber-600 text-white flex items-center justify-center shrink-0">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-amber-900">Ajukan Revisi Usulan Permohonan</h3>
                        </div>
                    </div>

                    {{-- Detail Alasan Penolakan / Catatan Telaah dari KEDUA Pihak (Wadir II & PPK) --}}
                    @php
                        $vpWadir = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
                        $vpPpk = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
                    @endphp
                    <div class="rounded-xl bg-white/90 p-4 border border-amber-300 shadow-xs space-y-3">
                        <div class="font-bold text-xs text-amber-950 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="size-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            Alasan Penolakan / Catatan Perbaikan dari Penelaah (Wadir II &amp; PPK)
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            {{-- Catatan Wadir 2 --}}
                            <div class="p-3 rounded-lg bg-purple-50/70 border border-purple-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-purple-900">1. Disposisi Wakil Direktur II:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpWadir?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpWadir ? ucwords(str_replace('_', ' ', $vpWadir->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-purple-100">
                                    "{{ $vpWadir?->catatan_alasan ?: ($vpWadir?->catatan ?: 'Tidak ada catatan khusus dari Wadir II.') }}"
                                </p>
                            </div>

                            {{-- Catatan PPK --}}
                            <div class="p-3 rounded-lg bg-blue-50/70 border border-blue-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-blue-900">2. Telaah PPK Penanggung Jawab:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpPpk?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpPpk ? ucwords(str_replace('_', ' ', $vpPpk->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-blue-100">
                                    "{{ $vpPpk?->catatan_alasan ?: ($vpPpk?->catatan ?: 'Tidak ada catatan khusus dari PPK.') }}"
                                </p>
                            </div>
                        </div>

                        @if($permohonan->alasan_revisi)
                            <div class="pt-2 border-t border-amber-200/60 text-[11px] text-amber-900">
                                <strong>Catatan Revisi Sistem:</strong> {{ $permohonan->alasan_revisi }}
                            </div>
                        @endif
                    </div>

                    <form action="{{ route('permohonan.revisi') }}" method="POST" enctype="multipart/form-data" class="space-y-4 pt-2">
                        @csrf
                        <input type="hidden" name="nomor_surat_lama" value="{{ $permohonan->nomor_surat }}">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700">Nomor Surat Usulan Srikandi <span class="text-slate-400 font-normal text-[11px]">(Tetap atau sesuaikan)</span></label>
                                <input type="text" 
                                       name="nomor_surat_baru" 
                                       value="{{ old('nomor_surat_baru', $permohonan->nomor_surat) }}" 
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700">Penyesuaian Anggaran Pagu (Rp) <span class="text-rose-500">*</span></label>
                                <input type="number" 
                                       name="anggaran_diajukan" 
                                       value="{{ old('anggaran_diajukan', $permohonan->estimasi_total_pagu ?? $permohonan->anggaran_diajukan) }}" 
                                       step="0.01" 
                                       min="1" 
                                       required
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <label class="text-xs font-bold text-slate-700">Perihal Kegiatan Baru <span class="text-rose-500">*</span></label>
                                <input type="text" 
                                       name="perihal" 
                                       value="{{ old('perihal', $permohonan->perihal ?? $permohonan->judul_pengadaan) }}" 
                                       required
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <label class="text-xs font-bold text-slate-700">Keterangan Perbaikan Berkas <span class="text-rose-500">*</span></label>
                                <textarea name="keterangan_revisi" 
                                          rows="3" 
                                          required 
                                          placeholder="Jelaskan poin perbaikan pada kerangka acuan atau spesifikasi..."
                                          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">{{ old('keterangan_revisi') }}</textarea>
                            </div>

                            <div class="space-y-1.5 md:col-span-2" x-data="{ revisiFiles: [] }">
                                <label class="text-xs font-bold text-slate-700">
                                    Unggah Dokumen Lampiran Revisi (Maks. 5 Berkas, 15 MB/berkas)
                                </label>
                                <input type="file"
                                       name="dokumen_lampiran[]"
                                       multiple
                                       accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                                       @change="revisiFiles = Array.from($event.target.files || []).map(f => ({ name: f.name, size: (f.size / 1024).toFixed(0) + ' KB' }))"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 focus:outline-none">
                                <p class="text-[11px] text-slate-500">
                                    Format: PDF, DOC/DOCX, XLS/XLSX, atau PNG/JPG. Jika Anda mengunggah berkas baru, seluruh lampiran sebelum revisi akan digantikan oleh berkas baru ini. Kosongkan jika tidak ingin mengganti lampiran.
                                </p>
                                <template x-if="revisiFiles.length > 0">
                                    <ul class="mt-2 space-y-1 rounded-lg border border-amber-200 bg-white p-2.5 text-[11px] text-slate-700">
                                        <template x-for="(rf, idx) in revisiFiles" :key="idx">
                                            <li class="flex items-center justify-between gap-2">
                                                <span class="truncate font-medium" x-text="(idx + 1) + '. ' + rf.name"></span>
                                                <span class="shrink-0 font-mono text-[10px] text-slate-500" x-text="rf.size"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit" 
                                    class="rounded-xl bg-amber-600 hover:bg-amber-700 text-white px-6 py-2.5 text-xs font-bold shadow-md shadow-amber-600/20 transition-all cursor-pointer">
                                Kirimkan Dokumen Revisi
                            </button>
                        </div>
                    </form>
                </div>
            @endif

        </div>

        <!-- KOLOM KANAN (1 COL): CATATAN VERIFIKASI & SILSILAH BERKAS -->
        <div class="space-y-6">

            <!-- DOKUMEN LAMPIRAN PENGADAAN (1 s.d. 5 DOKUMEN) -->
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-4">
                <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                    <div class="flex items-center gap-2">
                        <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                        <h3 class="text-base font-bold text-[#213153]">Dokumen Lampiran Pengadaan</h3>
                    </div>
                    @php
                        $dokList = $permohonan->dokumen_lampiran_list;
                        $fotoList = $permohonan->foto_dokumentasi_barang_list;
                        $buktiBayarList = $permohonan->bukti_pembayaran_list;
                    @endphp
                    <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-bold text-[#0969da]">
                        {{ count($dokList) }} Dokumen
                    </span>
                </div>

                @if(count($dokList) > 0)
                    <div class="space-y-2.5">
                        @foreach($dokList as $doc)
                            <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 transition-colors">
                                <div class="{{ $doc['colorClass'] ?? 'bg-rose-600' }} size-10 rounded-lg text-white flex items-center justify-center shrink-0 font-bold text-[10px] shadow-xs">
                                    {{ $doc['type'] ?? 'PDF' }}
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-xs text-[#213153] truncate">{{ $doc['name'] }}</div>
                                    <div class="text-[11px] text-slate-500 truncate">{{ $doc['type'] ?? 'Berkas' }} &bull; {{ $doc['size'] ?? 'Lampiran' }}</div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if(strtoupper($doc['type'] ?? '') === 'PDF')
                                        <button type="button"
                                                @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '' }}' })"
                                                class="h-8 px-3.5 text-xs font-bold text-[#0969da] border border-[#0969da] bg-white rounded-lg hover:bg-blue-50 transition-colors inline-flex items-center justify-center cursor-pointer">
                                            Lihat
                                        </button>
                                    @else
                                        <a href="{{ $doc['url'] }}" download
                                           class="h-8 px-3.5 text-xs font-bold text-slate-700 border border-slate-300 bg-white rounded-lg hover:bg-slate-50 transition-colors inline-flex items-center justify-center">
                                            Unduh
                                        </a>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                @else
                    <p class="text-xs text-slate-400 italic">Tidak ada dokumen lampiran yang diunggah.</p>
                @endif
            </div>

            <!-- FOTO DOKUMENTASI FISIK BARANG (UNIT PERLENGKAPAN) -->
            @if(count($fotoList) > 0)
                <div class="rounded-2xl border border-emerald-200 bg-white p-6 shadow-xs space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-emerald-100">
                        <div class="flex items-center gap-2">
                            <svg class="size-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                            </svg>
                            <h3 class="text-base font-bold text-emerald-950">Foto Dokumentasi Barang (Perlengkapan)</h3>
                        </div>
                        <span class="rounded-full bg-emerald-100 text-emerald-800 font-bold text-xs px-2.5 py-1">
                            {{ count($fotoList) }} Foto
                        </span>
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        @foreach($fotoList as $idx => $foto)
                            <a href="{{ $foto['url'] }}" target="_blank" class="group relative block rounded-xl overflow-hidden border border-emerald-200 hover:border-emerald-500 shadow-xs transition-all">
                                <img src="{{ $foto['url'] }}" alt="{{ $foto['keterangan'] ?? 'Foto Barang' }}" class="w-full h-28 object-cover group-hover:scale-105 transition-transform duration-200">
                                <div class="p-2 bg-white/95 border-t border-slate-100">
                                    <p class="text-[11px] text-slate-800 font-bold truncate">{{ $foto['keterangan'] ?? ('Foto Dokumentasi ' . ($idx + 1)) }}</p>
                                    @if(!empty($foto['nomor_bast']))
                                        <p class="text-[10px] text-slate-400 font-mono truncate">{{ $foto['nomor_bast'] }}</p>
                                    @endif
                                </div>
                            </a>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- BUKTI PEMBAYARAN & REALISASI KAS (SP2D / KWITANSI) -->
            @if(count($buktiBayarList) > 0)
                <div class="rounded-2xl border border-teal-200 bg-white p-6 shadow-xs space-y-4">
                    <div class="flex items-center justify-between pb-3 border-b border-teal-100">
                        <div class="flex items-center gap-2">
                            <svg class="size-5 text-teal-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/>
                            </svg>
                            <h3 class="text-base font-bold text-teal-950">Bukti Bayar &amp; Pencairan</h3>
                        </div>
                        <span class="rounded-full bg-teal-100 text-teal-800 font-bold text-xs px-2.5 py-1">
                            {{ count($buktiBayarList) }} Berkas
                        </span>
                    </div>

                    <div class="space-y-2.5">
                        @foreach($buktiBayarList as $bukti)
                            <div class="flex items-center justify-between p-3 rounded-xl border border-teal-100 bg-teal-50/40 hover:bg-teal-50/80 transition-colors">
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center gap-2">
                                        <span class="px-2 py-0.5 rounded text-[10px] font-bold uppercase tracking-wider {{ $bukti['tipe'] === 'sp2d' ? 'bg-emerald-600 text-white' : 'bg-teal-700 text-white' }}">
                                            {{ $bukti['tipe'] === 'sp2d' ? 'SP2D' : strtoupper($bukti['tipe']) }}
                                        </span>
                                        <p class="text-xs font-bold text-slate-800 truncate">{{ $bukti['label'] }}</p>
                                    </div>
                                    <div class="mt-1 flex items-center gap-3 text-[11px] text-slate-500">
                                        @if(!empty($bukti['nomor']))
                                            <span class="font-mono">{{ $bukti['nomor'] }}</span>
                                        @endif
                                        @if(!empty($bukti['nominal']))
                                            <span class="font-bold text-teal-700">Rp {{ number_format($bukti['nominal'], 0, ',', '.') }}</span>
                                        @endif
                                        @if(!empty($bukti['tanggal']))
                                            <span>&bull; {{ $bukti['tanggal'] }}</span>
                                        @endif
                                    </div>
                                </div>
                                <a href="{{ $bukti['url'] }}" target="_blank" rel="noopener"
                                   class="h-8 px-3 text-xs font-bold text-teal-700 border border-teal-300 bg-white rounded-lg hover:bg-teal-50 transition-colors inline-flex items-center justify-center shrink-0 ml-3">
                                    Lihat
                                </a>
                            </div>
                        @endforeach
                    </div>
                </div>
            @endif

            <!-- CATATAN VERIFIKASI TIGA PIHAK -->
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-4">
                <div class="flex items-center gap-2 pb-3 border-b border-slate-100">
                    <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                    <h3 class="text-base font-bold text-[#213153]">Catatan Verifikasi Tiga Pihak</h3>
                </div>

                @if($permohonan->verifikasiParalel->isEmpty())
                    <p class="text-xs text-slate-400 italic">Belum ada catatan verifikasi paralel pada berkas ini.</p>
                @else
                    <div class="space-y-3">
                        @foreach($permohonan->verifikasiParalel as $vp)
                            <div class="rounded-xl border border-slate-100 p-4 bg-slate-50/50 space-y-2">
                                <div class="flex items-center justify-between">
                                    <span class="text-xs font-bold text-slate-700 uppercase">
                                        {{ str_replace('_', ' ', $vp->role_verifikator ?? $vp->peran_verifikator) }}
                                    </span>
                                    <x-status-badge :status="$vp->status_keputusan ?? $vp->status_verifikasi" size="sm" />
                                </div>
                                <div class="text-[11px] text-slate-500">{{ $vp->user->nama ?? '-' }}</div>
                                <p class="text-xs text-slate-700 bg-white p-2.5 rounded-lg border border-slate-100 leading-relaxed">
                                    {{ $vp->catatan_alasan ?? $vp->catatan ?? 'Tidak ada catatan tertulis.' }}
                                </p>
                                @if(!empty($vp->nomor_memo) || !empty($vp->file_memo))
                                    <div class="text-xs text-slate-600 bg-blue-50/60 p-2 rounded-lg border border-blue-100 flex items-center justify-between">
                                        <span>Memo: <strong class="font-mono text-[#0969da]">{{ $vp->nomor_memo ?: 'Tercatat' }}</strong></span>
                                        @if(!empty($vp->file_memo))
                                            <a href="{{ asset('storage/' . $vp->file_memo) }}" target="_blank" class="inline-flex items-center gap-1 font-bold text-[#0969da] hover:underline text-[11px]">
                                                <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                Dokumen Fisik
                                            </a>
                                        @endif
                                    </div>
                                @endif
                                <div class="text-[10px] text-slate-400 text-right">
                                    {{ $vp->tanggal_keputusan ? date('d/m/Y H:i', strtotime($vp->tanggal_keputusan)) : ($vp->tanggal_verifikasi ? $vp->tanggal_verifikasi->format('d/m/Y H:i') : '-') }}
                                </div>
                            </div>
                        @endforeach
                    </div>
                @endif
            </div>

            <!-- SILSILAH USULAN (REVISI & SPLIT) -->
            <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-4">
                <div class="flex items-center gap-2 pb-3 border-b border-slate-100">
                    <svg class="size-5 text-amber-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 7h.01M7 3h5c.512 0 1.024.195 1.414.586l7 7a2 2 0 010 2.828l-7 7a2 2 0 01-2.828 0l-7-7A1.994 1.994 0 013 12V7a4 4 0 014-4z"/></svg>
                    <h3 class="text-base font-bold text-[#213153]">Silsilah Berkas (Revisi &amp; Split)</h3>
                </div>

                <div class="text-xs space-y-3">
                    <div>
                        <span class="font-bold text-slate-700">Pohon Revisi:</span>
                        @if($permohonan->isRevisi())
                            <p class="text-slate-600 mt-1">
                                Revisi ke-{{ $permohonan->revisi_ke }} dari: 
                                <a href="{{ route('permohonan.show', $permohonan->nomor_surat_revisi) }}" class="font-mono text-[#0969da] hover:underline font-bold">
                                    {{ $permohonan->nomor_surat_revisi }}
                                </a>
                            </p>
                        @else
                            <p class="text-slate-400 italic mt-0.5">Surat usulan awal.</p>
                        @endif
                    </div>

                    <div class="pt-3 border-t border-slate-100">
                        <span class="font-bold text-slate-700">Pemecahan Anggaran:</span>
                        @if($permohonan->isSplit())
                            <p class="text-slate-600 mt-1">
                                Hasil pemecahan dari: 
                                <a href="{{ route('permohonan.show', $permohonan->nomor_surat_induk_split) }}" class="font-mono text-[#0969da] hover:underline font-bold">
                                    {{ $permohonan->nomor_surat_induk_split }}
                                </a>
                            </p>
                        @else
                            <p class="text-slate-400 italic mt-0.5">Usulan mandiri (tidak dipecah).</p>
                        @endif

                        @if($permohonan->anakSplit && $permohonan->anakSplit->isNotEmpty())
                            <div class="mt-2.5 font-bold text-slate-700">Berkas Pecahan:</div>
                            <ul class="list-disc pl-4 space-y-1 text-slate-600 mt-1">
                                @foreach($permohonan->anakSplit as $anak)
                                    <li>
                                        <a href="{{ route('permohonan.show', $anak->nomor_surat) }}" class="font-mono text-[#0969da] hover:underline font-bold">
                                            {{ $anak->nomor_surat }}
                                        </a>
                                        ({{ $anak->perihal ?? $anak->judul_pengadaan }})
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>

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
