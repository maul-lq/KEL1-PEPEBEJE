{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan antrean usulan permohonan yang telah disetujui
              Wadir II & PPK dan siap didaftarkan menjadi paket pengadaan baru.
--}}
{{--
  Partial Tabel Antrean Usulan Siap Pemaketan.

  Tujuan: memisahkan tabel antrean permohonan masuk dari berkas induk `paket/index.blade.php`
          agar setiap tahap siklus pemaketan terisolasi dalam komponen yang mudah dirawat.
  Parameter:
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>) : daftar permohonan siap dibuat paket.
  Nilai kembali: Blok HTML kartu antrean usulan siap pemaketan bila pengguna berizin.
  Contoh pemanggilan: `@include('paket.partials.index-ready-permohonan')`
--}}
    {{-- membuka daftar usulan siap pemaketan bagi pembuat paket, pemantau, maupun pemegang hak pecah jenis pengadaan. --}}
    @if(Auth::user() && Auth::user()->hasAnyPermission(['paket.create', 'paket.view_all', 'permohonan.split_jenis']))
        <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-gradient-to-r from-blue-50/50 via-white to-slate-50/50">
                <div>
                    <div class="flex items-center gap-2">
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-extrabold bg-[#0969da] text-white">
                            Siklus Pemaketan
                        </span>
                        <h3 class="text-sm font-bold text-[#213153]">Antrean Usulan Masuk dari Wadir 2 &amp; PPK</h3>
                    </div>
                </div>

                <div class="flex items-center gap-2">
                    <span class="px-3 py-1 rounded-full text-xs font-bold {{ $permohonanDisetujui->isNotEmpty() ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : 'bg-slate-100 text-slate-500' }}">
                        {{ $permohonanDisetujui->count() }} Usulan Siap Dibuat Paket
                    </span>
                </div>
            </div>

            @if($permohonanDisetujui->isEmpty())
                <div class="p-6 text-center text-xs text-slate-500 bg-slate-50/30">
                    <div class="inline-flex items-center justify-center size-10 rounded-full bg-slate-100 text-slate-400 mb-2">
                        <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    </div>
                    <p class="font-semibold text-slate-700">Semua usulan yang disetujui pimpinan telah didaftarkan ke paket pengadaan.</p>
                    <p class="text-[11px] text-slate-400 mt-0.5">Usulan baru muncul setelah pos anggaran ditetapkan serta disetujui Wadir 2 dan PPK.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-blue-50/40 border-b border-blue-100/70 text-[11px] font-bold text-slate-600 uppercase tracking-wider">
                                <th class="px-5 py-3.5">Nomor &amp; Unit Usulan</th>
                                <th class="px-5 py-3.5">Judul Pengadaan</th>
                                <th class="px-5 py-3.5">Pos &amp; Pagu Anggaran</th>
                                <th class="px-5 py-3.5">Memo &amp; PPK Awal</th>
                                <th class="px-5 py-3.5">Kelengkapan Dokumen Usulan</th>
                                <th class="px-5 py-3.5 text-center">Tindakan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($permohonanDisetujui as $p)
                                <tr class="hover:bg-blue-50/30 transition-colors">
                                    <td class="px-5 py-4">
                                        <span class="font-mono font-bold text-[#0969da] block">
                                            {{ $p->nomor_surat }}
                                        </span>
                                        <span class="text-[11px] font-semibold text-slate-600 block mt-0.5">
                                            {{ $p->unit->nama_unit ?? $p->kode_unit }}
                                        </span>
                                        <span class="text-[10px] text-slate-400 block font-mono">
                                            {{ $p->tanggal_pengajuan ? date('d M Y', strtotime($p->tanggal_pengajuan)) : '-' }}
                                        </span>
                                    </td>

                                    <td class="px-5 py-4 max-w-xs">
                                        <span class="font-bold text-slate-800 block text-xs line-clamp-2">
                                            {{ $p->perihal ?? $p->judul_pengadaan }}
                                        </span>
                                        @if($p->isSplit() || !empty($p->jenis_pengadaan_split))
                                            <div class="flex flex-wrap items-center gap-1 mt-1">
                                                @if($p->isSplit())
                                                    <span class="rounded bg-indigo-50 text-indigo-800 border border-indigo-200 px-1.5 py-0.5 text-[10px] font-bold">
                                                        Pecahan {{ $p->nomor_surat_induk_split }}
                                                    </span>
                                                @endif
                                                @if(!empty($p->jenis_pengadaan_split))
                                                    <span class="rounded bg-sky-50 text-sky-800 border border-sky-200 px-1.5 py-0.5 text-[10px] font-bold">
                                                        {{ ucwords(str_replace('_', ' ', $p->jenis_pengadaan_split)) }}
                                                    </span>
                                                @endif
                                            </div>
                                        @endif
                                        @if($p->tujuan_pengadaan_ringkas)
                                            <span class="text-[11px] text-slate-400 block mt-0.5 line-clamp-1">
                                                {{ $p->tujuan_pengadaan_ringkas }}
                                            </span>
                                        @endif
                                    </td>

                                    <td class="px-5 py-4">
                                        <span class="font-mono font-extrabold text-emerald-600 block text-sm">
                                            Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }}
                                        </span>
                                        <div class="mt-1 flex items-center gap-1.5">
                                            <span class="font-mono text-[10px] font-bold text-indigo-700 bg-indigo-50 border border-indigo-200 px-1.5 py-0.5 rounded">
                                                {{ $p->kode_mak ?? 'Pos Anggaran' }}
                                            </span>
                                            <span class="text-[10px] text-slate-500 truncate max-w-[140px]" title="{{ $p->anggaranMak->uraian_mak ?? '' }}">
                                                {{ $p->anggaranMak->uraian_mak ?? 'Pagu PNJ' }}
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-5 py-4">
                                        @php
                                            $vpWadir = $p->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
                                            $vpPpk = $p->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
                                            $fileWadir = $vpWadir?->file_memo ?? $p->file_memo_ketersediaan_mak;
                                            $filePpk = $vpPpk?->file_memo ?? $p->file_memo_cek_mak;
                                        @endphp
                                        <div class="space-y-1.5">
                                            {{-- Memo Wadir 2 --}}
                                            <div class="text-[11px] text-slate-700">
                                                <span class="text-slate-400 font-bold text-[10px]">Wadir II:</span>
                                                <strong class="font-mono text-purple-800">{{ $vpWadir?->nomor_memo ?? $p->nomor_memo_ketersediaan_mak ?? 'Terbit Resmi' }}</strong>
                                                @if($fileWadir)
                                                    <a href="{{ asset('storage/' . $fileWadir) }}" target="_blank" class="inline-flex items-center gap-0.5 text-[10px] font-bold text-[#0969da] hover:underline ml-1">
                                                        <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                        <span>Fisik</span>
                                                    </a>
                                                @endif
                                            </div>

                                            {{-- Memo PPK --}}
                                            <div class="text-[11px] text-slate-700">
                                                <span class="text-slate-400 font-bold text-[10px]">PPK:</span>
                                                <strong class="font-mono text-blue-800">{{ $vpPpk?->nomor_memo ?? $p->nomor_memo_cek_mak ?? 'Terbit Resmi' }}</strong>
                                                @if($filePpk)
                                                    <a href="{{ asset('storage/' . $filePpk) }}" target="_blank" class="inline-flex items-center gap-0.5 text-[10px] font-bold text-[#0969da] hover:underline ml-1">
                                                        <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                        <span>Fisik</span>
                                                    </a>
                                                @endif
                                            </div>

                                            <div class="text-[10px] text-slate-500">
                                                PPK Ditunjuk: <strong class="text-slate-800">{{ $p->ppkAwal->nama ?? $vpPpk?->user?->nama ?? 'Sesuai Memo' }}</strong>
                                            </div>

                                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700 bg-emerald-50 border border-emerald-200 px-1.5 py-0.5 rounded-full">
                                                <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                                Disetujui Wadir 2 &amp; PPK
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-5 py-4">
                                        <div class="flex flex-wrap items-center gap-1.5">
                                            @foreach($p->dokumen_lampiran_list as $doc)
                                                @if(strtoupper($doc['type'] ?? '') === 'PDF')
                                                    <button type="button"
                                                            @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '' }}' })"
                                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-semibold border border-slate-200 transition cursor-pointer"
                                                            title="{{ $doc['name'] }}">
                                                        <svg class="size-3 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                                        <span class="truncate max-w-[110px]">{{ $doc['name'] }}</span>
                                                    </button>
                                                @else
                                                    <a href="{{ $doc['url'] }}" download
                                                       class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-slate-100 hover:bg-slate-200 text-slate-700 text-[10px] font-semibold border border-slate-200 transition"
                                                       title="{{ $doc['name'] }}">
                                                        <span class="truncate max-w-[110px]">{{ $doc['name'] }}</span>
                                                        <span class="text-[9px] text-slate-400">Unduh</span>
                                                    </a>
                                                @endif
                                            @endforeach
                                        </div>
                                    </td>

                                    <td class="px-5 py-4 text-center">
                                        @if(Auth::user()->hasPermission('paket.create'))
                                            <a
                                                href="{{ route('paket.create', ['selected' => $p->nomor_surat]) }}"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition whitespace-nowrap"
                                            >
                                                <span>Buat Paket Pengadaan</span>
                                                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                            </a>
                                        @elseif(Auth::user()->hasPermission('permohonan.split_jenis'))
                                            <a
                                                href="{{ route('paket.split-jenis.create') }}"
                                                class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl border border-slate-200 bg-white text-xs font-bold text-[#213153] hover:bg-slate-50 transition whitespace-nowrap"
                                            >
                                                <span>Pecah Jenis</span>
                                            </a>
                                        @else
                                            <span class="text-[11px] text-slate-400">Hanya Baca</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>
    @endif
