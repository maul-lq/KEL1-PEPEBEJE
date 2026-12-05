{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan tabel daftar dokumen serah terima barang (BAST),
              galeri thumbnail dokumentasi foto fisik, dan dialog lightbox pratinjau foto barang.
--}}
{{--
  Partial Tabel BAST & Lightbox Foto (`penerimaan.partials.index-bast-table-and-lightbox`).

  Tujuan: memisahkan riwayat BAST terbit beserta tombol unduh PDF dan pratinjau lightbox
          yang terikat ke `lightboxViewer` di kontainer induk `penerimaan.index`.
  Parameter:
    - `$bastList` (LengthAwarePaginator<PenerimaanBarang>) : daftar dokumen BAST hasil paginasi.
  Nilai kembali: Blok HTML tabel BAST beserta overlay lightbox gambar barang.
  Contoh pemanggilan: `@include('penerimaan.partials.index-bast-table-and-lightbox')`
--}}
    {{-- 5. Tabel Daftar Dokumen Serah Terima --}}
    <div x-data="bastSignaturePopover" @keydown.escape.window="dismiss()" class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-[#213153]">Daftar Dokumen Serah Terima Barang</h3>
                <p class="text-xs text-slate-400 mt-0.5">Menampilkan {{ $bastList->count() }} dari {{ $bastList->total() }} total serah terima</p>
            </div>
        </div>

        @if($bastList->isEmpty())
            <div class="text-center py-12 px-4 text-xs text-slate-400">
                Belum ada dokumen serah terima barang.
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-5 py-3.5">Nomor Serah Terima</th>
                            <th class="px-5 py-3.5">Paket Pengadaan</th>
                            <th class="px-5 py-3.5">Tanggal Terima</th>
                            <th class="px-5 py-3.5">Kondisi Fisik</th>
                            <th class="px-5 py-3.5">Kategori Belanja</th>
                            <th class="px-5 py-3.5">Dokumentasi Foto</th>
                            <th class="px-5 py-3.5">Kode Verifikasi</th>
                            <th class="px-5 py-3.5 text-center">Salinan PDF</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($bastList as $b)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="px-5 py-4 font-mono font-bold text-[#0969da]">
                                    {{ $b->nomor_bast }}
                                </td>

                                <td class="px-5 py-4">
                                    <span class="font-mono font-semibold text-slate-800 block"><a href="{{ route('paket.show', $b->nomor_paket) }}" class="hover:underline">{{ $b->nomor_paket }}</a></span>
                                    <span class="text-[11px] text-slate-400 font-mono mt-0.5 block">{{ $b->nomor_kontrak_spk ?: ($b->paket && $b->paket->nomor_kwitansi_belanja ? 'Kwitansi: ' . $b->paket->nomor_kwitansi_belanja : 'Belanja Langsung') }}</span>
                                </td>

                                <td class="px-5 py-4 text-slate-600">
                                    <div class="font-medium text-slate-800">{{ $b->tanggal_penerimaan ? \Carbon\Carbon::parse($b->tanggal_penerimaan)->format('d/m/Y') : '-' }}</div>
                                    @if($b->waktu_selesai_inspeksi)
                                        <div class="text-[10px] text-slate-400 font-mono mt-0.5" title="Waktu Selesai Pemeriksaan Fisik">
                                            Selesai: {{ \Carbon\Carbon::parse($b->waktu_selesai_inspeksi)->format('H:i:s') }} WIB
                                        </div>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    {{-- memetakan status_fisik pending ke lencana penerimaan_pending (Pemeriksaan Lanjutan) agar tidak tertukar dengan status persetujuan permohonan. --}}
                                    <x-status-badge :status="$b->status_fisik === 'pending' ? 'penerimaan_pending' : $b->status_fisik" size="sm" />
                                </td>

                                <td class="px-5 py-4">
                                    @if($b->kategori_belanja === 'belanja_modal')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-blue-50 text-[#0969da] border border-blue-200">
                                            Aset Tetap (Modal)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                            Persediaan (Barang)
                                        </span>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    @if($b->fotoDokumentasi && $b->fotoDokumentasi->isNotEmpty())
                                        <div class="flex items-center gap-1.5 flex-wrap">
                                            @foreach($b->fotoDokumentasi->take(3) as $foto)
                                                @php $fotoPath = $foto->foto_dokumentasi ?? $foto->file_foto; @endphp
                                                <button
                                                    type="button"
                                                    @click="lightboxImg = '{{ asset('storage/' . $fotoPath) }}'"
                                                    class="size-8 rounded-lg border border-slate-200 overflow-hidden hover:opacity-80 transition shrink-0"
                                                    title="{{ $foto->keterangan_foto ?: 'Pratinjau Foto' }}"
                                                >
                                                    <img src="{{ asset('storage/' . $fotoPath) }}" alt="{{ $foto->keterangan_foto ?: 'Foto Barang' }}" class="size-full object-cover">
                                                </button>
                                            @endforeach
                                            @if($b->fotoDokumentasi->count() > 3)
                                                <span class="text-[10px] text-slate-400 font-bold">+{{ $b->fotoDokumentasi->count() - 3 }}</span>
                                            @endif
                                        </div>
                                    @else
                                        <span class="text-slate-400 italic text-[11px]">Tanpa Foto</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    @if(!empty($b->ttd_digital_bast))
                                        @php
                                            $sigPayload = [
                                                'id' => $b->id_penerimaan,
                                                'nomor_bast' => $b->nomor_bast,
                                                'pemeriksa' => $b->user?->nama ?? '-',
                                                'waktu_pemeriksaan' => $b->waktu_selesai_inspeksi
                                                    ? \Carbon\Carbon::parse($b->waktu_selesai_inspeksi)->format('d/m/Y H:i:s') . ' WIB'
                                                    : '-',
                                                'kode_verifikasi' => $b->ttd_digital_bast,
                                            ];
                                        @endphp
                                        {{-- menampilkan 16 karakter awal agar tabel tetap ringkas; arahkan kursor untuk pratinjau atau klik agar popover rincian BAST tetap terbuka. --}}
                                        <button
                                            type="button"
                                            @mouseenter="onHover({{ \Illuminate\Support\Js::from($sigPayload) }}, $el)"
                                            @mouseleave="onLeave()"
                                            @click.stop="onPin({{ \Illuminate\Support\Js::from($sigPayload) }}, $el)"
                                            class="inline-flex items-center text-[10px] bg-slate-100 hover:bg-slate-200/80 text-slate-700 px-1.5 py-0.5 rounded font-mono transition cursor-pointer border border-transparent hover:border-slate-300"
                                            title="Arahkan kursor atau klik untuk melihat rincian tanda tangan digital BAST"
                                        >
                                            {{ substr($b->ttd_digital_bast, 0, 16) }}...
                                        </button>
                                    @elseif($b->status_fisik === 'tidak_sesuai')
                                        <span class="text-[11px] text-rose-700 font-semibold">Klaim Garansi / Tindak Lanjut</span>
                                    @elseif($b->status_fisik === 'pending')
                                        <span class="text-[11px] text-amber-700 font-semibold">Pemeriksaan Lanjutan</span>
                                    @else
                                        <span class="text-[11px] text-amber-700 font-semibold">Menunggu Pengesahan</span>
                                    @endif
                                </td>

                                <td class="px-5 py-4 text-center">
                                    @if(Auth::user()?->hasPermission('dokumen.unduh_pdf') && !empty($b->ttd_digital_bast))
                                        <a
                                            href="{{ route('dokumen.pdf', ['jenis' => 'bast', 'id' => $b->nomor_bast]) }}"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition shadow-xs"
                                        >
                                            <svg class="size-3.5 text-rose-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/></svg>
                                            Unduh PDF
                                        </a>
                                    @elseif(Auth::user()?->hasPermission('penerimaan.bast_create') && in_array($b->status_fisik, ['tidak_sesuai', 'pending'], true))
                                        <a
                                            href="#tindak-lanjut-{{ $b->id_penerimaan }}"
                                            class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border text-xs font-semibold transition shadow-xs {{ $b->status_fisik === 'pending' ? 'border-amber-200 bg-amber-50 text-amber-800 hover:bg-amber-100' : 'border-rose-200 bg-rose-50 text-rose-700 hover:bg-rose-100' }}"
                                        >
                                            Tindak Lanjuti &uarr;
                                        </a>
                                    @else
                                        <span class="text-[11px] text-slate-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4 border-t border-slate-100">
                {{ $bastList->links() }}
            </div>
        @endif

        {{-- Popover Tanda Tangan Digital BAST (muncul saat hover, menetap saat diklik, tutup lewat tombol x atau klik luar) --}}
        <div
            x-show="active !== null"
            x-cloak
            x-transition.opacity.duration.150ms
            @mouseenter="cancelClose()"
            @mouseleave="onLeave()"
            @click.outside="dismiss()"
            :style="{ top: posTop + 'px', left: posLeft + 'px' }"
            class="fixed z-50 w-[340px] max-w-[calc(100vw-2rem)] rounded-xl bg-white p-4 shadow-xl border border-slate-200 text-left"
            role="dialog"
            aria-label="Tanda Tangan Digital BAST"
        >
            <div class="flex items-center justify-between gap-2 pb-2.5 mb-2.5 border-b border-slate-100">
                <h4 class="text-xs font-bold text-[#213153]">Tanda Tangan Digital BAST</h4>
                <button
                    type="button"
                    @click="dismiss()"
                    aria-label="Tutup"
                    class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 transition"
                >
                    <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <dl class="space-y-2 text-[11px]">
                <div>
                    <dt class="text-slate-500">Nomor Serah Terima</dt>
                    <dd class="font-mono font-semibold text-slate-800 mt-0.5" x-text="active?.nomor_bast"></dd>
                </div>
                <div>
                    <dt class="text-slate-500">Pemeriksa</dt>
                    <dd class="font-medium text-slate-800 mt-0.5" x-text="active?.pemeriksa"></dd>
                </div>
                <div>
                    <dt class="text-slate-500">Waktu Pemeriksaan</dt>
                    <dd class="font-mono text-slate-800 mt-0.5" x-text="active?.waktu_pemeriksaan"></dd>
                </div>
                <div>
                    <dt class="text-slate-500">Kode Verifikasi</dt>
                    <dd class="mt-1">
                        <code class="block rounded-lg bg-slate-50 border border-slate-200 px-2.5 py-2 font-mono text-[10px] text-slate-700 break-all select-all" x-text="active?.kode_verifikasi"></code>
                    </dd>
                </div>
            </dl>
        </div>
    </div>

    {{-- Lightbox Modal untuk Thumbnail Foto Barang --}}
    <div
        x-show="lightboxImg !== null"
        x-cloak
        x-transition.opacity
        @click="lightboxImg = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
    >
        <div @click.stop class="relative max-w-3xl rounded-2xl bg-white p-2 shadow-2xl overflow-hidden">
            <button
                type="button"
                @click="lightboxImg = null"
                class="absolute right-4 top-4 rounded-full bg-slate-900/60 p-1 text-white hover:bg-slate-900"
            >
                <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
            <img :src="lightboxImg" alt="Dokumentasi Fisik Barang" class="max-h-[80vh] w-auto rounded-xl object-contain">
        </div>
    </div>
