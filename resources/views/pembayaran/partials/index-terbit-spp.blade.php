{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Panel 3 Penerbitan Perintah Bayar (SPP) oleh Unit Pengadaan
              setelah memo persetujuan Wadir II dan PPK lengkap beserta unggah legalitas penyedia.
--}}
{{--
  Partial Panel Penerbitan Perintah Bayar (`pembayaran.partials.index-terbit-spp`).

  Tujuan: menampilkan pratinjau dua memo persetujuan paralel Wadir II & PPK dan formulir
          penerbitan Perintah Bayar (`pembayaran.terbitkan-spp`) untuk diteruskan ke Keuangan.
  Parameter:
    - `$siapTerbitkanSpp` (Collection<Pembayaran>) : daftar pengajuan siap terbit perintah bayar.
  Nilai kembali: Blok HTML Panel 3 penerbitan perintah bayar bagi pemegang izin `pembayaran.spp_terbitkan`.
  Contoh pemanggilan: `@include('pembayaran.partials.index-terbit-spp')`
--}}
    @if(Auth::user()->hasPermission('pembayaran.spp_terbitkan'))
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="border-b border-slate-100 pb-4 mb-5">
            <h2 class="text-base font-bold text-[#213153] flex items-center gap-2">
                <span>3. Penerbitan Perintah Bayar</span>
                <span class="text-xs font-normal text-slate-400 font-mono">(Unit Pengadaan)</span>
            </h2>
        </div>

        @if($siapTerbitkanSpp->isEmpty())
            <div class="text-center py-8 text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                Belum ada berkas yang disetujui untuk penerbitan perintah bayar.
            </div>
        @else
            <div class="space-y-6">
                @foreach($siapTerbitkanSpp as $s)
                    @php
                        $memoWadir = $s->memoBayar->firstWhere('role_approver', 'wadir_2');
                        $memoPpk = $s->memoBayar->firstWhere('role_approver', 'ppk');
                        $sVendor = $s->paket->kontrakSpk->vendor ?? ($s->paket->kontrak->vendor ?? ($s->paket->vendor ?? null));
                        $bastS = $s->paket->penerimaanBarang->first();
                    @endphp
                    <div class="rounded-xl border border-indigo-200 bg-indigo-50/20 p-5 shadow-xs space-y-5">
                        {{-- Ringkasan Paket & Verifikasi Memo --}}
                        <div class="flex flex-col md:flex-row md:items-start md:justify-between gap-4 border-b border-indigo-100 pb-4">
                            <div>
                                <div class="flex items-center gap-2">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-indigo-100 text-indigo-800 border border-indigo-200 font-mono">
                                        {{ $s->nomor_pembayaran }}
                                    </span>
                                    <span class="text-xs font-mono text-slate-600">{{ $s->nomor_paket }}</span>
                                </div>
                                <h3 class="text-sm font-bold text-[#213153] mt-1">{{ $s->paket->nama_paket ?? '-' }}</h3>
                                <div class="flex flex-wrap items-center gap-x-4 gap-y-1 text-xs text-slate-500 mt-1">
                                    <span>Penyedia: <strong class="text-slate-700">{{ $sVendor->nama_vendor ?? 'Penyedia Rekanan' }}</strong></span>
                                    @if($bastS)
                                        <span>Serah Terima: <strong class="text-emerald-700 font-mono">{{ $bastS->nomor_bast }}</strong></span>
                                    @endif
                                </div>
                            </div>
                            <div class="text-left md:text-right">
                                <span class="text-[11px] text-slate-400 block">Nominal Tagihan</span>
                                <span class="text-lg font-mono font-bold text-emerald-600">Rp {{ number_format($s->nominal_pengajuan, 0, ',', '.') }}</span>
                            </div>
                        </div>

                        {{-- Tinjauan 2 Berkas Memo Fisik yang Telah Disetujui --}}
                        <div class="bg-white rounded-xl p-4 border border-slate-200/80 space-y-2">
                            <h4 class="text-xs font-bold text-[#213153] flex items-center gap-1.5 uppercase tracking-wider">
                                <svg class="size-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                <span>Memo Persetujuan (Wadir II &amp; PPK)</span>
                            </h4>
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                                {{-- Memo Wadir 2 --}}
                                <div class="p-3 rounded-lg bg-purple-50/60 border border-purple-100 flex items-center justify-between gap-2">
                                    <div>
                                        <div class="text-xs font-bold text-purple-900 flex items-center gap-1">
                                            <span>1. Memo Wadir II:</span>
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">Telah Disetujui</span>
                                        </div>
                                        <div class="text-[11px] font-mono text-purple-700 mt-0.5">{{ $memoWadir?->nomor_memo ?: 'Memo/Wadir2/Disetujui' }}</div>
                                        @if(!empty($memoWadir?->catatan_reviu))
                                            <div class="text-[10px] text-slate-500 italic mt-0.5">"{{ $memoWadir->catatan_reviu }}"</div>
                                        @endif
                                    </div>
                                    @if(!empty($memoWadir?->file_memo))
                                        <a href="{{ asset('storage/' . $memoWadir->file_memo) }}" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-purple-600 hover:bg-purple-700 text-white text-[11px] font-bold inline-flex items-center gap-1 shrink-0 transition">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Unduh Memo Wadir</span>
                                        </a>
                                    @else
                                        <span class="text-[10px] text-slate-400 italic">Disetujui digital</span>
                                    @endif
                                </div>

                                {{-- Memo PPK --}}
                                <div class="p-3 rounded-lg bg-blue-50/60 border border-blue-100 flex items-center justify-between gap-2">
                                    <div>
                                        <div class="text-xs font-bold text-blue-900 flex items-center gap-1">
                                            <span>2. Memo PPK:</span>
                                            <span class="text-[10px] px-1.5 py-0.5 rounded bg-emerald-100 text-emerald-800 font-semibold">Telah Disetujui</span>
                                        </div>
                                        <div class="text-[11px] font-mono text-blue-700 mt-0.5">{{ $memoPpk?->nomor_memo ?: 'Memo/PPK/Disetujui' }}</div>
                                        @if(!empty($memoPpk?->catatan_reviu))
                                            <div class="text-[10px] text-slate-500 italic mt-0.5">"{{ $memoPpk->catatan_reviu }}"</div>
                                        @endif
                                    </div>
                                    @if(!empty($memoPpk?->file_memo))
                                        <a href="{{ asset('storage/' . $memoPpk->file_memo) }}" target="_blank" class="px-2.5 py-1.5 rounded-lg bg-blue-600 hover:bg-blue-700 text-white text-[11px] font-bold inline-flex items-center gap-1 shrink-0 transition">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Unduh Memo PPK</span>
                                        </a>
                                    @else
                                        <span class="text-[10px] text-slate-400 italic">Disetujui digital</span>
                                    @endif
                                </div>
                            </div>
                        </div>

                        {{-- Form Input Legalitas Vendor & Penerbitan Perintah Bayar --}}
                        <form action="{{ route('pembayaran.terbitkan-spp') }}" method="POST" enctype="multipart/form-data" class="bg-white rounded-xl p-5 border border-slate-200/80 space-y-4">
                            @csrf
                            <input type="hidden" name="nomor_pembayaran" value="{{ $s->nomor_pembayaran }}">

                            <div class="border-b border-slate-100 pb-2">
                                <h4 class="text-xs font-bold text-[#213153] flex items-center gap-1.5 uppercase tracking-wider">
                                    <svg class="size-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/></svg>
                                    <span>Kelengkapan Legalitas Penyedia &amp; Perintah Bayar</span>
                                </h4>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                        Unggah Berkas Legalitas Penyedia
                                    </label>
                                    <div class="space-y-1">
                                        <input type="file" name="file_legalitas_vendor" accept=".pdf,image/*" class="w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                        @if(!empty($sVendor?->file_dokumen_legalitas))
                                            <div class="text-[10px] text-slate-500">
                                                Berkas saat ini: <a href="{{ asset('storage/' . $sVendor->file_dokumen_legalitas) }}" target="_blank" class="text-indigo-600 font-bold hover:underline">Lihat Dokumen Legalitas Tersimpan</a>
                                            </div>
                                        @endif
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                        Unggah Berkas Perintah Bayar (.pdf) <span class="text-slate-400 font-normal">(Opsional)</span>
                                    </label>
                                    <input type="file" name="file_spp" accept=".pdf" class="w-full text-xs text-slate-600 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-indigo-50 file:text-indigo-700 hover:file:bg-indigo-100">
                                </div>
                            </div>

                            <div>
                                <label class="block text-[11px] font-bold text-slate-700 mb-1">Catatan Unit Pengadaan (Opsional)</label>
                                <input type="text" name="catatan_reviu_akhir" placeholder="Catatan kelengkapan berkas untuk Bagian Keuangan..." class="w-full h-10 rounded-lg border border-slate-200 bg-white px-3 text-xs focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500">
                            </div>

                            <div class="flex items-center justify-end pt-2 border-t border-slate-100">
                                <button type="submit" class="px-5 py-2.5 rounded-xl bg-indigo-600 text-xs font-bold text-white hover:bg-indigo-700 shadow-sm transition inline-flex items-center gap-2 cursor-pointer">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                                    <span>Terbitkan Perintah Bayar &amp; Kirim ke Keuangan &rarr;</span>
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    @endif
