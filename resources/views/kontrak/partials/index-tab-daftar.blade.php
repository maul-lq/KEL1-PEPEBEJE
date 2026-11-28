{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Tab 3 Daftar Kontrak Diterbitkan pada modul Kontrak SPK,
              memuat bilah filter status SPK, tabel direktori kontrak sah, dan tautan PDF kontrak.
--}}
{{--
  Partial Tab 3 Daftar Kontrak Diterbitkan (`kontrak.partials.index-tab-daftar`).

  Tujuan: memisahkan tabel direktori kontrak kerja beserta filter pencariannya dari tab reviu
          dan penerbitan SPK agar masing-masing tab dapat dibaca mandiri.
  Parameter:
    - `$canTabDaftar` (bool), `$canUnduhPdf` (bool)
    - `$kontrakList` (LengthAwarePaginator<KontrakSPK>) : daftar kontrak hasil filter & paginasi.
  Nilai kembali: Blok HTML Tab 3 di dalam komponen Alpine `kontrakManager`.
  Contoh pemanggilan: `@include('kontrak.partials.index-tab-daftar')`
--}}
    @if($canTabDaftar)
    <div x-show="activeTab === 'daftar'" class="space-y-6">

        <x-filter-bar
            :action="route('kontrak.index')"
            searchPlaceholder="Cari nomor kontrak, paket, atau rekanan..."
        >
            <x-slot:filters>
                {{-- menyertakan tab=daftar agar filter status SPK mempertahankan user di tab direktori setelah reload. --}}
                <input type="hidden" name="tab" value="daftar">
                <select
                    name="status_spk"
                    data-auto-submit
                    class="h-10 rounded-xl border border-slate-200 bg-slate-50/60 px-3 text-xs text-slate-700 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20 transition-all"
                >
                    <option value="">Semua Status</option>
                    <option value="aktif" {{ request('status_spk') === 'aktif' ? 'selected' : '' }}>Aktif Berjalan</option>
                    <option value="terbit" {{ request('status_spk') === 'terbit' ? 'selected' : '' }}>Terbit</option>
                    <option value="selesai" {{ request('status_spk') === 'selesai' ? 'selected' : '' }}>Selesai</option>
                </select>
            </x-slot:filters>
        </x-filter-bar>

        <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[#213153]">Daftar Kontrak Diterbitkan</h3>
                    <p class="text-xs text-slate-400 mt-0.5">Menampilkan {{ $kontrakList->count() }} dari {{ $kontrakList->total() }} total kontrak diterbitkan</p>
                </div>
            </div>

            @if($kontrakList->isEmpty())
                <div class="text-center py-12 px-4">
                    <p class="text-xs text-slate-500">Belum ada kontrak yang diterbitkan.</p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="px-5 py-3.5">Nomor Kontrak &amp; Tanggal</th>
                                <th class="px-5 py-3.5">Paket Pengadaan</th>
                                <th class="px-5 py-3.5">Rekanan Vendor</th>
                                <th class="px-5 py-3.5">Nilai Kontrak</th>
                                <th class="px-5 py-3.5">Tipe &amp; Jadwal Kirim</th>
                                <th class="px-5 py-3.5">Tembusan Otomatis</th>
                                <th class="px-5 py-3.5">Status</th>
                                <th class="px-5 py-3.5 text-center">Dokumen PDF</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($kontrakList as $k)
                                <tr class="hover:bg-slate-50/50 transition">
                                    <td class="px-5 py-4">
                                        <span class="font-mono font-bold text-[#0969da] block">
                                            {{ $k->nomor_spk }}
                                        </span>
                                        <span class="text-[11px] text-slate-400 mt-0.5 block">
                                            {{ $k->tanggal_spk ? \Carbon\Carbon::parse($k->tanggal_spk)->format('d/m/Y') : '-' }}
                                        </span>
                                    </td>

                                    <td class="px-5 py-4">
                                        <a href="{{ route('paket.show', $k->nomor_paket) }}" class="font-semibold text-slate-800 hover:underline block line-clamp-1">
                                            {{ $k->paket->nama_paket ?? $k->nomor_paket }}
                                        </a>
                                        <span class="text-[11px] text-slate-400 font-mono block mt-0.5">
                                            PPK: {{ $k->paket->ppkUser->nama ?? '-' }}
                                        </span>
                                    </td>

                                    <td class="px-5 py-4 text-slate-700">
                                        <span class="font-semibold block">{{ $k->paket->vendor->nama_vendor ?? '-' }}</span>
                                        @if($k->paket->vendor?->file_dokumen_legalitas)
                                            <a href="{{ asset('storage/' . $k->paket->vendor->file_dokumen_legalitas) }}" target="_blank" class="text-[10px] text-[#0969da] hover:underline font-medium block mt-0.5">
                                                Lihat Dokumen Legalitas &rarr;
                                            </a>
                                        @endif
                                    </td>

                                    <td class="px-5 py-4 font-mono font-bold text-emerald-600">
                                        Rp {{ number_format($k->nilai_kontrak, 0, ',', '.') }}
                                    </td>

                                    <td class="px-5 py-4 text-slate-600">
                                        <span class="font-medium capitalize block">{{ str_replace('_', ' ', $k->tipe_dokumen ?? 'SPK') }}</span>
                                        <span class="text-[11px] text-slate-400 mt-0.5 block">
                                            Kirim: {{ $k->jadwal_pengiriman ? \Carbon\Carbon::parse($k->jadwal_pengiriman)->format('d/m/Y') : '-' }}
                                        </span>
                                    </td>

                                    <td class="px-5 py-4">
                                        <div class="flex flex-col gap-1">
                                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-blue-700">
                                                <svg class="size-3 text-blue-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                Unit Perlengkapan
                                            </span>
                                            <span class="inline-flex items-center gap-1 text-[10px] font-bold text-emerald-700">
                                                <svg class="size-3 text-emerald-600" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M16.707 5.293a1 1 0 010 1.414l-8 8a1 1 0 01-1.414 0l-4-4a1 1 0 011.414-1.414L8 12.586l7.293-7.293a1 1 0 011.414 0z" clip-rule="evenodd"/></svg>
                                                Bagian Keuangan
                                            </span>
                                        </div>
                                    </td>

                                    <td class="px-5 py-4">
                                        <x-status-badge :status="$k->status_spk" size="sm" />
                                    </td>

                                    <td class="px-5 py-4 text-center">
                                        @if($canUnduhPdf)
                                            <a
                                                href="{{ route('dokumen.pdf', ['jenis' => 'spk', 'id' => $k->nomor_spk]) }}"
                                                target="_blank"
                                                class="inline-flex items-center gap-1 px-3 py-1.5 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition shadow-xs"
                                                title="Unduh Berkas Kontrak (PDF)"
                                            >
                                                <svg class="size-3.5 text-rose-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/></svg>
                                                PDF
                                            </a>
                                        @else
                                            <span class="text-[11px] text-slate-400 italic">-</span>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="px-6 py-4 border-t border-slate-100">
                    {{ $kontrakList->withQueryString()->links() }}
                </div>
            @endif
        </div>

    </div>
    @endif
