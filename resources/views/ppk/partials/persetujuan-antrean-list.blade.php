{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan daftar kartu antrean dokumen pengadaan tahap 4
              khusus akun PPK penanggung jawab paket beserta form persetujuan/pengembalian.
--}}
{{--
  Partial Daftar Antrean Dokumen Pengadaan PPK (`ppk.partials.persetujuan-antrean-list`).

  Tujuan: memisahkan kartu detail antrean dokumen pengadaan dan form keputusan `ppkPersetujuanDokumen`
          dari dua tabel riwayat putusan PPK agar panjang berkas tetap nyaman dipelihara.
  Parameter:
    - `$paketAntrean` (Collection<PaketPengadaan>) : daftar paket milik PPK login menunggu putusan.
  Nilai kembali: Blok HTML seksi antrean dokumen pengadaan PPK.
  Contoh pemanggilan: `@include('ppk.partials.persetujuan-antrean-list')`
--}}
    <!-- 4. DAFTAR ANTREAN PAKET MENUNGGU PERSETUJUAN PPK -->
    <div class="space-y-4">
        <div class="flex items-center justify-between">
            <div class="flex items-center gap-2">
                <span class="size-2 rounded-full bg-amber-500 animate-pulse"></span>
                <h2 class="text-lg font-bold text-[#213153]">Antrean Dokumen Pengadaan</h2>
            </div>
            <span class="text-xs font-bold text-slate-400 font-mono">{{ $paketAntrean->count() }} Paket Siap Keputusan</span>
        </div>

        @if($paketAntrean->isEmpty())
            <div class="rounded-2xl bg-white p-12 text-center shadow-xs border border-slate-200/80">
                <div class="size-16 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center mx-auto mb-3">
                    <svg class="size-8" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <h3 class="text-base font-bold text-[#213153]">Tidak Ada Antrean Dokumen Pengadaan</h3>
                <p class="mt-1 text-xs text-slate-400 max-w-md mx-auto">
                    Semua dokumen pengadaan sudah diproses.
                </p>
            </div>
        @else
            <div class="space-y-6">
                @foreach($paketAntrean as $pkt)
                    @php
                        $lastPpReviu = $pkt->reviuDokumen->where('role_reviewer', 'pp')->last();
                    @endphp

                    <div class="rounded-2xl bg-white p-6 md:p-7 shadow-xs border border-slate-200/80 space-y-6">

                        <!-- Card Header -->
                        <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-slate-100">
                            <div>
                                <div class="flex items-center gap-2.5">
                                    <span class="font-mono text-sm font-bold text-[#087F79]">{{ $pkt->nomor_paket }}</span>
                                    <x-status-badge :status="$pkt->status_paket" size="sm" />
                                    <span class="px-2.5 py-0.5 rounded-full text-[10px] font-bold {{ $pkt->jalur_routing === 'langsung_sd_50jt' ? 'bg-teal-100 text-teal-800' : ($pkt->jalur_routing === 'ppk_diatas_200jt' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800') }}">
                                        {{ strtoupper(str_replace('_', ' ', $pkt->jalur_routing)) }}
                                    </span>
                                </div>
                                <div class="text-xs text-slate-500 mt-1">
                                    No. Surat Usulan: <strong class="text-slate-800 font-mono">{{ $pkt->nomor_surat }}</strong> &bull;
                                    Unit: <strong class="text-slate-800">{{ $pkt->permohonan->unit->nama_unit ?? ($pkt->permohonan->kode_unit ?? '-') }}</strong> &bull;
                                    Pemohon: {{ $pkt->permohonan->user->nama ?? '-' }}
                                </div>
                            </div>

                            <div class="text-right">
                                <span class="text-[11px] text-slate-400 block">Perkiraan Harga</span>
                                <div class="text-lg font-extrabold text-[#087F79] font-mono">
                                    Rp {{ number_format($pkt->nilai_hps, 0, ',', '.') }}
                                </div>
                            </div>
                        </div>

                        <!-- Detail Paket & Spesifikasi -->
                        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6 items-start">

                            <!-- Kolom Kiri: Informasi Paket & Berkas Penunjang -->
                            <div class="lg:col-span-2 space-y-4">
                                @php
                                    $lastPerbaikan = $pkt->reviuDokumen->where('status_reviu', 'perlu_perbaikan')->last();
                                @endphp
                                @if($lastPerbaikan)
                                    <div class="rounded-xl border border-rose-200 bg-rose-50/80 p-4 space-y-1.5">
                                        <div class="flex items-center justify-between text-xs font-bold text-rose-900">
                                            <span class="flex items-center gap-1.5">
                                                <svg class="size-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                                Dokumen Diperbaiki Unit Pengadaan (Putaran ke-{{ $lastPerbaikan->putaran_ke }})
                                            </span>
                                            <span class="text-[10px] bg-rose-100 text-rose-800 px-2.5 py-0.5 rounded-full font-mono">
                                                Ditolak: {{ $lastPerbaikan->tanggal_reviu ? date('d/m/Y H:i', strtotime($lastPerbaikan->tanggal_reviu)) : '-' }}
                                            </span>
                                        </div>
                                        <div class="text-xs text-rose-800">
                                            <span class="font-semibold">Catatan Pengembalian Sebelumnya:</span>
                                            <p class="italic bg-white/90 p-2.5 rounded-lg border border-rose-200 mt-1">
                                                "{{ $lastPerbaikan->catatan_perbaikan }}"
                                            </p>
                                        </div>
                                    </div>
                                @endif

                                <div>
                                    <h3 class="text-base font-bold text-[#213153] leading-snug">{{ $pkt->nama_paket }}</h3>
                                    <p class="text-xs text-slate-600 mt-1 leading-relaxed bg-slate-50/80 p-3 rounded-xl border border-slate-100">
                                        {{ $pkt->permohonan->tujuan_pengadaan_ringkas ?? 'Pengadaan barang/jasa institusi sesuai Kerangka Acuan dan persetujuan anggaran kampus.' }}
                                    </p>
                                </div>

                                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs bg-slate-50/60 p-4 rounded-xl border border-slate-200/60">
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Jenis Pengadaan:</span>
                                        <span class="font-bold text-slate-800 uppercase">{{ str_replace('_', ' ', $pkt->jenis_pengadaan ?? 'Barang') }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Mekanisme / Platform:</span>
                                        <span class="font-bold text-slate-800">{{ $pkt->mekanisme_pengadaan ?? $pkt->metode_pengadaan }} ({{ $pkt->platform_pengadaan ?? 'Sistem Pengadaan' }})</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Pejabat Pembuat Komitmen:</span>
                                        <span class="font-bold text-[#087F79]">{{ $pkt->ppkUser->nama ?? Auth::user()->nama }}</span>
                                    </div>
                                    <div>
                                        <span class="text-slate-400 block text-[11px]">Disusun Oleh:</span>
                                        <span class="font-bold text-slate-800">{{ $pkt->ppbjUser->nama ?? 'Unit Pengadaan PNJ' }}</span>
                                    </div>
                                </div>

                                <!-- Dokumen Penunjang Pengadaan -->
                                <div class="space-y-2">
                                    <span class="text-xs font-bold text-slate-700 block">Berkas &amp; Dokumen Pengadaan:</span>
                                    @php
                                        $lampiranList = collect($pkt->permohonan?->dokumen_lampiran_list ?? [])
                                            ->filter(fn ($doc) => ! empty($doc['path']) && $doc['path'] !== 'permohonan/dummy.pdf')
                                            ->values()
                                            ->all();
                                    @endphp
                                    <div class="flex flex-wrap items-center gap-2.5">
                                        @if($pkt->file_dokumen_pengadaan)
                                            <button type="button"
                                                @click="$dispatch('open-preview-doc', { title: 'Dokumen Pengadaan', url: '{{ asset('storage/' . $pkt->file_dokumen_pengadaan) }}', size: '-' })"
                                                class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-blue-50 border border-blue-200 text-[#0969da] text-xs font-bold hover:bg-blue-100 transition shadow-xs">
                                                <svg class="size-4 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                Dokumen Unit Pengadaan
                                            </button>
                                        @endif

                                        @foreach($lampiranList as $doc)
                                            @php
                                                $isPdf = strtolower(pathinfo($doc['name'] ?? $doc['url'], PATHINFO_EXTENSION)) === 'pdf';
                                            @endphp
                                            @if($isPdf)
                                                <button type="button"
                                                    @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '-' }}' })"
                                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-purple-50 border border-purple-200 text-purple-700 text-xs font-bold hover:bg-purple-100 transition shadow-xs">
                                                    <svg class="size-4 text-purple-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                    <span class="max-w-[150px] truncate" title="{{ $doc['name'] }}">{{ $doc['name'] }}</span>
                                                    <span class="text-[10px] text-blue-600 font-bold ml-0.5">Lihat</span>
                                                </button>
                                            @else
                                                <a href="{{ $doc['url'] }}"
                                                    download="{{ $doc['name'] }}"
                                                    target="_blank"
                                                    class="inline-flex items-center gap-1.5 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-700 text-xs font-bold hover:bg-slate-100 transition shadow-xs">
                                                    <svg class="size-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                    <span class="max-w-[150px] truncate" title="{{ $doc['name'] }}">{{ $doc['name'] }}</span>
                                                    <span class="text-[10px] text-slate-500 font-semibold ml-0.5">Unduh</span>
                                                </a>
                                            @endif
                                        @endforeach

                                        @if(!$pkt->file_dokumen_pengadaan && count($lampiranList) === 0)
                                            <span class="text-xs text-slate-400">Belum ada berkas yang diunggah.</span>
                                        @endif

                                        <a href="{{ route('paket.show', $pkt->nomor_paket) }}"
                                           class="inline-flex items-center gap-1 px-3 py-2 rounded-xl bg-slate-50 border border-slate-200 text-slate-600 text-xs font-semibold hover:bg-slate-100 transition">
                                            <span>Detail Paket Lengkap &rarr;</span>
                                        </a>
                                    </div>
                                </div>

                                <!-- Box Telaah Khusus Jalur Pejabat Pengadaan (50-200 Juta) -->
                                @if(in_array($pkt->jalur_routing, ['pp_50jt_sd_200jt', 'pp_50_sd_200jt']))
                                    <div class="rounded-xl border border-blue-200 bg-blue-50/60 p-4 space-y-2">
                                        <div class="flex items-center justify-between">
                                            <span class="text-xs font-bold text-blue-900 flex items-center gap-1.5">
                                                <svg class="size-4 text-blue-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                                Hasil Verifikasi Pejabat Pengadaan
                                            </span>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-100 text-blue-800">Verifikasi Berhasil</span>
                                        </div>
                                        <div class="text-xs text-slate-700 space-y-1">
                                            <div>Pejabat Pengadaan: <strong>{{ $pkt->ppUser->nama ?? ($lastPpReviu->user->nama ?? 'Pejabat Pengadaan') }}</strong></div>
                                            <p class="italic bg-white p-2.5 rounded-lg border border-blue-100 text-slate-700 mt-1">
                                                "{{ $lastPpReviu?->catatan_perbaikan ?: ($pkt->catatan_verifikasi_pp ?: 'Spesifikasi teknis dan perkiraan harga telah diperiksa. Berkas diteruskan ke PPK.') }}"
                                            </p>
                                        </div>
                                    </div>
                                @elseif($pkt->jalur_routing === 'langsung_sd_50jt')
                                    <div class="rounded-xl border border-teal-200 bg-teal-50/50 p-3 text-xs text-teal-900 flex items-center gap-2">
                                        <svg class="size-4 text-teal-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span> Belanja Langsung: Setelah disetujui, Unit Pengadaan langsung membeli dengan bukti kwitansi.</span>
                                    </div>
                                @else
                                    <div class="rounded-xl border border-purple-200 bg-purple-50/50 p-3 text-xs text-purple-900 flex items-center gap-2">
                                        <svg class="size-4 text-purple-700 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        <span>Paket &gt; Rp 200 Juta (PPK Mandiri): Pengadaan ditangani langsung oleh PPK.</span>
                                    </div>
                                @endif
                            </div>

                            <!-- Kolom Kanan: Form Keputusan Persetujuan PPK -->
                            <div class="rounded-xl bg-slate-50 p-5 border border-slate-200 space-y-4"
                                 x-data="ppkPersetujuanDokumen">
                                <div class="border-b border-slate-200 pb-3">
                                    <h4 class="text-xs font-bold uppercase tracking-wider text-slate-800 flex items-center gap-1.5">
                                        <svg class="size-4 text-[#087F79]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                        Keputusan Persetujuan PPK
                                    </h4>
                                </div>

                                <form action="{{ route('ppk.persetujuan-dokumen.keputusan') }}" method="POST" class="space-y-4">
                                    @csrf
                                    <input type="hidden" name="nomor_paket" value="{{ $pkt->nomor_paket }}">

                                    <!-- Pilihan Radio Keputusan -->
                                    <div class="space-y-2">
                                        <label class="flex items-start gap-2.5 p-3 rounded-xl border-2 cursor-pointer transition-all"
                                               :class="keputusan === 'disetujui' ? 'border-[#087F79] bg-teal-50/80 shadow-xs' : 'border-slate-200 bg-white hover:border-teal-300'">
                                            <input type="radio"
                                                   name="keputusan"
                                                   value="disetujui"
                                                   x-model="keputusan"
                                                   class="size-4 text-[#087F79] focus:ring-[#087F79] mt-0.5">
                                            <div>
                                                <span class="text-xs font-extrabold text-[#087F79] block">SETUJUI DOKUMEN</span>
                                                <span class="text-[11px] text-slate-500 leading-tight block mt-0.5">
                                                    Dokumen disetujui; lanjut ke tahap kontrak atau belanja.
                                                </span>
                                            </div>
                                        </label>

                                        <label class="flex items-start gap-2.5 p-3 rounded-xl border-2 cursor-pointer transition-all"
                                               :class="keputusan === 'ditolak' ? 'border-rose-500 bg-rose-50/80 shadow-xs' : 'border-slate-200 bg-white hover:border-rose-300'">
                                            <input type="radio"
                                                   name="keputusan"
                                                   value="ditolak"
                                                   x-model="keputusan"
                                                   class="size-4 text-rose-600 focus:ring-rose-500 mt-0.5">
                                            <div>
                                                <span class="text-xs font-extrabold text-rose-800 block">KEMBALIKAN</span>
                                                <span class="text-[11px] text-slate-500 leading-tight block mt-0.5">
                                                    Dokumen perlu diperbaiki oleh Unit Pengadaan.
                                                </span>
                                            </div>
                                        </label>
                                    </div>

                                    <!-- Catatan / Pertimbangan Keputusan PPK -->
                                    <div class="space-y-1">
                                        <label for="catatan_{{ $pkt->nomor_paket }}" class="block text-xs font-bold text-slate-700">
                                            Catatan / Pertimbangan PPK
                                            <span x-show="keputusan === 'ditolak'" class="text-rose-600 font-bold">* (Wajib diisi saat menolak)</span>
                                            <span x-show="keputusan === 'disetujui'" class="text-slate-400 font-normal">(Opsional)</span>
                                        </label>
                                        {{-- mewajibkan alasan perbaikan saat PPK mengembalikan dokumen agar PPBJ mengetahui titik revisinya. --}}
                                        <textarea id="catatan_{{ $pkt->nomor_paket }}"
                                                  name="catatan_alasan"
                                                  rows="3"
                                                  :required="keputusan === 'ditolak'"
                                                  placeholder="Tuliskan catatan teknis atau alasan perbaikan dokumen pengadaan..."
                                                  class="w-full rounded-xl border border-slate-300 bg-white p-2.5 text-xs text-slate-800 focus:border-[#087F79] focus:ring-2 focus:ring-[#087F79]/20 outline-none"></textarea>
                                    </div>

                                    <div class="pt-1">
                                        <button type="submit"
                                                class="w-full inline-flex items-center justify-center gap-2 rounded-xl px-4 py-2.5 text-xs font-bold text-white shadow-md transition-all cursor-pointer"
                                                :class="keputusan === 'disetujui' ? 'bg-[#087F79] hover:bg-[#06635e] shadow-[#087F79]/20' : 'bg-rose-600 hover:bg-rose-700 shadow-rose-600/20'">
                                            <span x-text="keputusan === 'disetujui' ? 'Simpan & Setujui Dokumen' : 'Kembalikan ke Unit Pengadaan'"></span>
                                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                        </button>
                                    </div>
                                </form>
                            </div>

                        </div>

                    </div>
                @endforeach
            </div>
        @endif
    </div>
