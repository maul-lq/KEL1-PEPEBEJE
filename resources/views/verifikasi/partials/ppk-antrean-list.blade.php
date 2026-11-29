{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan daftar kartu antrean Persetujuan Awal Usulan PPK
              lengkap dengan memo ketersediaan MAK, status Wadir II, dan lampiran berkas.
--}}
{{--
  Partial Daftar Antrean Persetujuan PPK (`verifikasi.partials.ppk-antrean-list`).

  Tujuan: memisahkan iterasi kartu usulan terisolasi untuk PPK login dari blok keputusan agar
          masing-masing tanggung jawab terjaga fokusnya.
  Parameter:
    - `$permohonanAntrean` (Collection<PermohonanPengadaan>) : antrean surat ditugaskan ke PPK login.
  Nilai kembali: Blok HTML daftar kartu usulan PPK atau empty-state bila kosong.
  Contoh pemanggilan: `@include('verifikasi.partials.ppk-antrean-list')`
--}}
    @if($permohonanAntrean->isEmpty())
        <div class="rounded-2xl bg-white p-12 text-center shadow-xs border border-slate-200/80">
            <div class="size-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                <svg class="size-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <h3 class="text-base font-bold text-[#213153]">Tidak Ada Antrean Usulan</h3>
            <p class="mt-1 text-xs text-slate-400 max-w-sm mx-auto">
                Saat ini tidak ada permohonan pengadaan yang menunggu keputusan persetujuan awal pada akun PPK Anda.
            </p>
        </div>
    @else
        <div class="space-y-6">
            @foreach($permohonanAntrean as $p)
                @php
                    $vpWadir = $p->verifikasiParalel->where('role_verifikator', 'wadir_2')->first();
                    $vpPerencanaan = $p->verifikasiParalel->where('role_verifikator', 'perencanaan')->first();
                    $vpPpk = $p->verifikasiParalel->where('role_verifikator', 'ppk')->where('id_user', Auth::id())->first();
                @endphp

                <div class="rounded-2xl bg-white p-6 md:p-7 shadow-xs border border-slate-200/80 space-y-5">

                    <!-- Card Header -->
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-bold text-[#087F79]">{{ $p->nomor_surat }}</span>
                                <x-status-badge :status="$p->status_permohonan ?? $p->status" size="sm" />
                                @if($p->isSplit())
                                    <span class="rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold">
                                        Berkas Pecahan dari {{ $p->nomor_surat_induk_split }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                Unit Pengusul: <strong class="text-slate-800">{{ $p->unit->nama_unit ?? $p->kode_unit }}</strong> ({{ $p->kode_unit }})
                            </div>
                        </div>

                        <div class="text-right">
                            <span class="text-[11px] text-slate-400 block">Tanggal Usulan: {{ $p->tanggal_pengajuan ? date('d/m/Y', strtotime($p->tanggal_pengajuan)) : '-' }}</span>
                            <div class="text-base font-extrabold text-[#087F79] font-mono">
                                Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }}
                            </div>
                        </div>
                    </div>

                    <!-- Judul & Uraian -->
                    <div class="space-y-2">
                        <h2 class="text-lg font-bold text-[#213153] leading-snug">{{ $p->perihal ?? $p->judul_pengadaan }}</h2>
                        <p class="text-xs text-slate-600 leading-relaxed bg-slate-50/70 p-3 rounded-xl border border-slate-100">
                            {{ $p->tujuan_pengadaan_ringkas ?? 'Pengadaan barang/jasa untuk kebutuhan operasional dan peningkatan mutu institusi PNJ.' }}
                        </p>
                    </div>

                    <!-- Box Status Ketersediaan MAK & Status Disposisi Wadir 2 -->
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">

                        <!-- Box Ketersediaan Anggaran Perencanaan -->
                        <div class="rounded-xl bg-teal-50/70 p-3.5 border border-teal-200/70 space-y-1.5">
                            <div class="font-bold text-[#087F79] flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <svg class="size-4 text-[#087F79]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 7h6m0 10v-3m-3 3h.01M9 17h.01M9 14h.01M12 14h.01M15 11h.01M12 11h.01M9 11h.01M7 21h10a2 2 0 002-2V5a2 2 0 00-2-2H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                    Memo Ketersediaan Anggaran:
                                </span>
                                <span class="font-mono text-[11px] font-bold text-teal-800">{{ $p->nomor_memo_ketersediaan_mak ?? '-' }}</span>
                            </div>
                            <div class="text-slate-700 leading-relaxed space-y-0.5">
                                <div>Pos Anggaran: <strong class="font-mono text-[#0969da]">{{ $p->kode_mak ?? '-' }}</strong> ({{ $p->anggaranMak->uraian_mak ?? 'Anggaran PNJ' }})</div>
                                @if(!empty($p->file_memo_ketersediaan_mak))
                                    <div>
                                        <a href="{{ asset('storage/' . $p->file_memo_ketersediaan_mak) }}" target="_blank" class="text-[11px] font-bold text-[#0969da] hover:underline">Lihat Berkas Memo Anggaran</a>
                                    </div>
                                @endif
                                @if($p->catatan_memo_ketersediaan_mak)
                                    <div class="text-slate-600 italic">&ldquo;{{ $p->catatan_memo_ketersediaan_mak }}&rdquo;</div>
                                @endif
                            </div>
                        </div>

                        <!-- Box Status Persetujuan Wadir 2 -->
                        <div class="rounded-xl bg-slate-50 p-3.5 border border-slate-200/70 space-y-1.5">
                            <div class="font-bold text-slate-800 flex items-center justify-between">
                                <span class="flex items-center gap-1.5">
                                    <svg class="size-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                    Status Otoritas Wadir II:
                                </span>
                                @if($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[10px] font-bold text-emerald-800">Telah Disetujui</span>
                                @elseif($vpWadir && $vpWadir->status_keputusan === 'ditolak')
                                    <span class="rounded-full bg-rose-100 px-2 py-0.5 text-[10px] font-bold text-rose-800">Ditolak Wadir II</span>
                                @else
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-800">Menunggu Wadir II</span>
                                @endif
                            </div>
                            <p class="text-slate-600 leading-relaxed text-[11px]">
                                Berkas lanjut ke Unit Pengadaan setelah disetujui Wadir II dan PPK.
                            </p>
                        </div>
                    </div>

                    <!-- Lampiran Quick Links -->
                    <div class="space-y-2 pt-1">
                        <span class="block text-xs font-bold text-slate-700">Berkas Lampiran Pengajuan ({{ count($p->dokumen_lampiran_list) }} Berkas):</span>
                        <div class="flex flex-wrap items-center gap-2.5">
                            @forelse($p->dokumen_lampiran_list as $doc)
                                @if(strtoupper($doc['type'] ?? '') === 'PDF')
                                    <button type="button"
                                            @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '' }}' })"
                                            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors cursor-pointer">
                                        <svg class="size-4 text-rose-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        <span class="truncate max-w-[220px]" title="{{ $doc['name'] }}">{{ $doc['name'] }}</span>
                                        <span class="text-[10px] text-[#0969da] font-bold">Lihat</span>
                                    </button>
                                @else
                                    <a href="{{ $doc['url'] }}" download
                                       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 hover:border-slate-300 transition-colors">
                                        <svg class="size-4 text-emerald-500 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                        <span class="truncate max-w-[220px]" title="{{ $doc['name'] }}">{{ $doc['name'] }}</span>
                                        <span class="text-[10px] text-slate-500 font-bold">Unduh</span>
                                    </a>
                                @endif
                            @empty
                                @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                                    <a href="{{ route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $p->nomor_surat]) }}"
                                       @click.prevent="$dispatch('open-preview-doc', { title: 'Surat_Permohonan.pdf', url: '{{ route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $p->nomor_surat]) }}', size: 'PDF' })"
                                       class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-slate-50/80 px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-100 transition-colors cursor-pointer">
                                        <svg class="size-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                        <span>Lihat Naskah Dinas Srikandi (PDF)</span>
                                    </a>
                                @endif
                            @endforelse

                            @if(Auth::user()?->hasPermission('permohonan.view_all') || (Auth::user()?->hasPermission('permohonan.view_own') && (int) $p->id_user === (int) Auth::id()))
                                <a href="{{ route('permohonan.show', $p->nomor_surat) }}"
                                   class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-bold text-[#213153] hover:bg-slate-200 transition-colors">
                                    <span>Detail Penuh &amp; Silsilah &rarr;</span>
                                </a>
                            @endif
                        </div>
                    </div>

                    @include('verifikasi.partials.ppk-keputusan-form')

                </div>
            @endforeach
        </div>
    @endif
