{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan rincian berkas usulan permohonan induk, pos
              anggaran MAK, dan dokumen memo disposisi Wadir II serta PPK pada detail paket.
--}}
{{--
  Partial Dossier Berkas Usulan Awal (`paket.partials.show-permohonan-dossier`).

  Tujuan: memisahkan seksi berkas permohonan induk dan memo verifikasi paralel dari dokumen
          turunan siklus lanjutan di halaman `paket.show`.
  Parameter:
    - `$paket` (PaketPengadaan) : entitas paket beserta relasi permohonan dan verifikasiParalel.
  Nilai kembali: Blok HTML kartu berkas usulan awal bila relasi `$paket->permohonan` tersedia.
  Contoh pemanggilan: `@include('paket.partials.show-permohonan-dossier')`
--}}
    @if($paket->permohonan)
        <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div>
                    <h3 class="text-sm font-bold text-[#213153]">Berkas Usulan Awal</h3>
                </div>
                @if(Auth::user()?->hasPermission('permohonan.view_all') || (Auth::user()?->hasPermission('permohonan.view_own') && (int) $paket->permohonan->id_user === (int) Auth::id()))
                    <a
                        href="{{ route('permohonan.show', $paket->permohonan->nomor_surat) }}"
                        class="px-3 py-1.5 rounded-lg border border-slate-200 bg-white font-semibold text-slate-700 hover:bg-slate-50 transition shadow-xs text-xs inline-flex items-center gap-1"
                    >
                        Lihat Detail Usulan &rarr;
                    </a>
                @endif
            </div>

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
                {{-- 1. Form Pengadaan & Dokumen Teknis --}}
                <div class="p-4 rounded-xl bg-slate-50/70 border border-slate-200/80 space-y-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">1. Form Pengadaan &amp; Teknis</span>
                    <div>
                        <span class="font-mono font-bold text-[#0969da] block">{{ $paket->permohonan->nomor_surat }}</span>
                        <h4 class="font-bold text-slate-800 text-xs mt-0.5">{{ $paket->permohonan->perihal ?? $paket->permohonan->judul_pengadaan }}</h4>
                        <p class="text-slate-500 text-[11px] mt-0.5">Unit: {{ $paket->permohonan->unit->nama_unit ?? $paket->permohonan->kode_unit }}</p>
                    </div>
                    <div class="pt-2 border-t border-slate-200/60 flex flex-wrap gap-2">
                        @php
                            // menyaring dummy placeholder lama agar hanya file lampiran nyata yang tampil di detail paket.
                            $rawLampiran = collect($paket->permohonan->dokumen_lampiran_list ?? [])
                                ->filter(fn ($doc) => ! empty($doc['path']) && $doc['path'] !== 'permohonan/dummy.pdf')
                                ->values();
                            $listedPaths = $rawLampiran->pluck('path')->all();
                            $hasRealUpload = $rawLampiran->isNotEmpty()
                                || (! empty($paket->permohonan->file_kak) && ! in_array($paket->permohonan->file_kak, $listedPaths, true))
                                || (! empty($paket->permohonan->file_spesifikasi_teknis) && ! in_array($paket->permohonan->file_spesifikasi_teknis, $listedPaths, true));
                        @endphp
                        @foreach($rawLampiran as $doc)
                            <a href="{{ $doc['url'] }}" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-semibold text-[#0969da] hover:underline">
                                <svg class="size-3 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                <span class="max-w-[180px] truncate">{{ $doc['name'] }}</span>
                            </a>
                        @endforeach
                        @if($paket->permohonan->file_kak && ! in_array($paket->permohonan->file_kak, $listedPaths, true))
                            <a href="{{ asset('storage/' . $paket->permohonan->file_kak) }}" target="_blank" class="text-[11px] font-semibold text-[#0969da] hover:underline">
                                Kerangka Acuan
                            </a>
                        @endif
                        @if($paket->permohonan->file_spesifikasi_teknis && ! in_array($paket->permohonan->file_spesifikasi_teknis, $listedPaths, true))
                            <a href="{{ asset('storage/' . $paket->permohonan->file_spesifikasi_teknis) }}" target="_blank" class="text-[11px] font-semibold text-[#0969da] hover:underline">
                                Spek Teknis
                            </a>
                        @endif
                        @if(!$hasRealUpload)
                            <span class="text-[11px] text-slate-400">Belum ada berkas yang diunggah.</span>
                        @endif
                    </div>
                </div>

                {{-- 2. Pos Anggaran --}}
                <div class="p-4 rounded-xl bg-slate-50/70 border border-slate-200/80 space-y-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">2. Pos Anggaran</span>
                    <div>
                        <span class="font-mono font-bold text-emerald-700 block">{{ $paket->permohonan->kode_mak ?? '(Pos Anggaran Belum Terhubung)' }}</span>
                        <p class="text-xs text-slate-800 font-medium mt-0.5">{{ $paket->permohonan->anggaranMak->uraian_mak ?? 'Anggaran Kampus' }}</p>
                        <p class="text-slate-500 text-[11px] mt-0.5">Pagu Usulan: <strong class="font-mono text-slate-800">Rp {{ number_format($paket->permohonan->anggaran_diajukan ?? $paket->permohonan->estimasi_total_pagu, 0, ',', '.') }}</strong></p>
                    </div>
                    <div class="pt-2 border-t border-slate-200/60">
                        <span class="text-[11px] text-emerald-700 font-bold inline-flex items-center gap-1">
                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                            Mata Anggaran Telah Terkunci
                        </span>
                    </div>
                </div>

                @php
                    $vpWadir = $paket->permohonan?->verifikasiParalel?->firstWhere('role_verifikator', 'wadir_2');
                    $vpPpk = $paket->permohonan?->verifikasiParalel?->firstWhere('role_verifikator', 'ppk');
                    $fileWadir = $vpWadir?->file_memo ?? $paket->permohonan?->file_memo_ketersediaan_mak;
                    $filePpk = $vpPpk?->file_memo ?? $paket->permohonan?->file_memo_cek_mak;
                @endphp

                {{-- 3. Memo Ketersediaan MAK & Persetujuan Paralel --}}
                <div class="p-4 rounded-xl bg-slate-50/70 border border-slate-200/80 space-y-2">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400 block">3. Memo Masuk (Wadir II &amp; PPK)</span>
                    <div class="space-y-2">
                        {{-- Memo Wadir 2 --}}
                        <div class="text-[11px] space-y-0.5">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-purple-900">1. Disposisi Wadir II:</span>
                                <span class="font-bold text-emerald-700">{{ $vpWadir ? ucwords($vpWadir->status_keputusan) : 'Disetujui' }}</span>
                            </div>
                            <p class="font-mono text-slate-700 text-[10px]">No: {{ $vpWadir?->nomor_memo ?? $paket->permohonan->nomor_memo_ketersediaan_mak ?? 'Terbit Resmi' }}</p>
                            @if($fileWadir)
                                <a href="{{ asset('storage/' . $fileWadir) }}" target="_blank" class="inline-flex items-center gap-1 text-[10px] font-bold text-[#0969da] hover:underline">
                                    <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <span>Unduh Berkas Fisik Memo Wadir</span>
                                </a>
                            @endif
                        </div>

                        {{-- Memo PPK --}}
                        <div class="text-[11px] space-y-0.5 pt-1.5 border-t border-slate-200/60">
                            <div class="flex items-center justify-between">
                                <span class="font-bold text-blue-900">2. Persetujuan PPK:</span>
                                <span class="font-bold text-emerald-700">{{ $vpPpk ? ucwords($vpPpk->status_keputusan) : 'Disetujui' }}</span>
                            </div>
                            <p class="text-slate-800 text-[10px]">Pejabat: <strong>{{ $paket->permohonan->ppkAwal->nama ?? ($vpPpk?->user?->nama ?? 'PPK Penanggung Jawab') }}</strong></p>
                            <p class="font-mono text-slate-700 text-[10px]">No: {{ $vpPpk?->nomor_memo ?? $paket->permohonan->nomor_memo_cek_mak ?? 'Terbit Resmi' }}</p>
                            @if($filePpk)
                                <a href="{{ asset('storage/' . $filePpk) }}" target="_blank" class="inline-flex items-center gap-1 text-[10px] font-bold text-[#0969da] hover:underline">
                                    <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <span>Unduh Berkas Fisik Memo PPK</span>
                                </a>
                            @endif
                        </div>
                    </div>
                    <div class="pt-2 border-t border-slate-200/60">
                        <span class="text-[10px] text-slate-400 italic">Disetujui penuh sebelum registrasi paket</span>
                    </div>
                </div>
            </div>
        </div>
    @endif
