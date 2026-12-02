{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial kolom samping halaman detail permohonan berisi daftar dokumen lampiran,
              galeri foto dokumentasi barang, bukti pembayaran/SP2D, catatan verifikasi tiga pihak,
              serta silsilah revisi dan pemecahan anggaran.
--}}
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
                            <ul class="space-y-1.5 text-slate-600 mt-1.5">
                                @foreach($permohonan->anakSplit as $anak)
                                    <li class="flex flex-wrap items-center justify-between gap-1.5 rounded-lg bg-slate-50 border border-slate-200/70 px-2.5 py-1.5">
                                        <div>
                                            <a href="{{ route('permohonan.show', $anak->nomor_surat) }}" class="font-mono text-[#0969da] hover:underline font-bold">
                                                {{ $anak->nomor_surat }}
                                            </a>
                                            <span class="block text-[11px] text-slate-600">{{ $anak->perihal ?? $anak->judul_pengadaan }}</span>
                                        </div>
                                        <x-status-badge :status="$anak->status_permohonan" size="xs" />
                                    </li>
                                @endforeach
                            </ul>
                        @endif
                    </div>
                </div>
            </div>
