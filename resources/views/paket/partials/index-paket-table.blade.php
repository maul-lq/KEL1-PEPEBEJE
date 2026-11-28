{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan tabel utama daftar paket pengadaan beserta
              badge jalur pengadaan, status siklus, dan tombol aksi lanjutan tiap baris paket.
--}}
{{--
  Partial Tabel Daftar Paket Pengadaan Terdaftar.

  Tujuan: merangkum informasi jalur pengadaan, penugasan PP/PPK, serta tautan aksi kontekstual
          berdasarkan status terakhir paket dan izin RBAC pengguna.
  Parameter:
    - `$paketList` (LengthAwarePaginator<PaketPengadaan>) : daftar paket hasil paginasi.
  Nilai kembali: Blok HTML tabel daftar paket lengkap dengan navigasi paginasi query-string.
  Contoh pemanggilan: `@include('paket.partials.index-paket-table')`
--}}
    <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-[#213153]">Daftar Paket Pengadaan Terdaftar</h3>
                <p class="text-xs text-slate-400 mt-0.5">Menampilkan {{ $paketList->count() }} dari {{ $paketList->total() }} total berkas paket</p>
            </div>
        </div>

        @if($paketList->isEmpty())
            <div class="text-center py-12 px-4">
                <div class="mx-auto size-12 rounded-full bg-slate-100 flex items-center justify-center text-slate-400 mb-3">
                    <svg class="size-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <h4 class="text-sm font-bold text-slate-700">Tidak Ada Paket Pengadaan</h4>
                <p class="text-xs text-slate-500 mt-1 max-w-sm mx-auto">Belum ada paket pengadaan yang terdaftar atau sesuai dengan kriteria filter saat ini.</p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/75 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-5 py-3.5">Kode &amp; Nama Paket</th>
                            <th class="px-5 py-3.5">Usulan &amp; Unit</th>
                            <th class="px-5 py-3.5">Jenis &amp; Metode</th>
                            <th class="px-5 py-3.5">Perkiraan Harga</th>
                            <th class="px-5 py-3.5">Jalur</th>
                            <th class="px-5 py-3.5">Pejabat &amp; PPK</th>
                            <th class="px-5 py-3.5">Status</th>
                            <th class="px-5 py-3.5 text-center">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($paketList as $pkt)
                            <tr class="hover:bg-slate-50/60 transition-colors" :class="selectedPaket === {{ \Illuminate\Support\Js::from($pkt->nomor_paket) }} ? 'bg-blue-50/70' : ''">
                                <td class="px-5 py-4">
                                    <a href="{{ route('paket.show', $pkt->nomor_paket) }}" class="font-mono font-bold text-[#0969da] hover:underline block">
                                        {{ $pkt->kode_paket ?? $pkt->nomor_paket }}
                                    </a>
                                    <span class="text-xs font-semibold text-slate-800 line-clamp-1 mt-0.5">
                                        {{ $pkt->nama_paket }}
                                    </span>
                                </td>

                                <td class="px-5 py-4">
                                    <span class="text-xs font-medium text-slate-800 block">
                                        {{ $pkt->permohonan->perihal ?? $pkt->nomor_surat }}
                                    </span>
                                    <span class="text-[11px] text-slate-400 block mt-0.5 font-mono">
                                        {{ $pkt->nomor_surat }} &bull; {{ $pkt->permohonan->unit->nama_unit ?? 'Unit PNJ' }}
                                    </span>
                                </td>

                                <td class="px-5 py-4 text-slate-600">
                                    <span class="font-medium text-slate-800 block capitalize">{{ str_replace('_', ' ', $pkt->jenis_pengadaan) }}</span>
                                    <span class="text-[11px] text-slate-400 block mt-0.5">{{ $pkt->metode_pengadaan }}</span>
                                </td>

                                <td class="px-5 py-4 font-mono font-bold text-emerald-600">
                                    Rp {{ number_format($pkt->nilai_hps, 0, ',', '.') }}
                                </td>

                                <td class="px-5 py-4">
                                    @if($pkt->jalur_routing === 'ppk_diatas_200jt')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-purple-50 text-purple-700 border border-purple-200">
                                            &ge; 200 Jt (PPK Mandiri)
                                        </span>
                                    @elseif($pkt->jalur_routing === 'pp_50jt_sd_200jt')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 text-amber-700 border border-amber-200">
                                            50 - 200 Jt (PP &amp; PPK)
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-teal-50 text-teal-700 border border-teal-200">
                                            &le; 50 Jt (Langsung)
                                        </span>
                                    @endif
                                    <div class="text-[10px] text-slate-400 mt-1 font-mono">
                                        @if($pkt->jalur_routing === 'ppk_diatas_200jt')
                                            <em>Tanpa Memo Unit Pengadaan</em>
                                        @else
                                            {{ $pkt->nomor_memo_ppbj ?? '-' }}
                                        @endif
                                    </div>
                                </td>

                                <td class="px-5 py-4 text-slate-700">
                                    <div class="text-xs font-semibold text-slate-900">
                                        PPK: {{ $pkt->ppkUser->nama ?? ($pkt->jalur_routing === 'langsung_sd_50jt' ? '(Pengadaan Langsung)' : 'Belum Ditugaskan') }}
                                    </div>
                                    @if($pkt->ppUser)
                                        <div class="text-[11px] text-slate-500 mt-0.5">
                                            Pejabat Pengadaan: {{ $pkt->ppUser->nama }}
                                        </div>
                                    @endif
                                </td>

                                <td class="px-5 py-4">
                                    <x-status-badge :status="$pkt->status_paket" size="sm" />
                                </td>

                                <td class="px-5 py-4 text-center">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a
                                            href="{{ route('paket.show', $pkt->nomor_paket) }}"
                                            class="px-2.5 py-1 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition shadow-xs"
                                            title="Lihat Detail Paket"
                                        >
                                            Detail
                                        </a>

                                        @if($pkt->status_paket === 'perlu_perbaikan' && Auth::user()->hasPermission('paket.create'))
                                            <a
                                                href="{{ route('paket.edit', $pkt->nomor_paket) }}"
                                                class="px-2.5 py-1 rounded-lg bg-amber-500 text-xs font-semibold text-white hover:bg-amber-600 transition shadow-xs"
                                                title="Perbaiki Dokumen Pengadaan"
                                            >
                                                Perbaiki
                                            </a>
                                        @endif

                                        @if(Auth::user() && Auth::user()->hasPermission('paket.reassign_ppk'))
                                            <button
                                                type="button"
                                                @click="selectedPaket = '{{ $pkt->nomor_paket }}'; $dispatch('open-modal', 'modal-reassign-ppk')"
                                                class="px-2.5 py-1 rounded-lg border border-amber-200 bg-amber-50 text-xs font-semibold text-amber-700 hover:bg-amber-100 transition shadow-xs"
                                                title="Alih Tugas PPK"
                                            >
                                                Alih Tugas
                                            </button>
                                        @endif

                                        {{-- membedakan tombol eksekusi belanja langsung <=50jt (kwitansi) dari jalur kontrak >50jt agar tidak memicu form SPK pada belanja langsung. --}}
                                        @if($pkt->jalur_routing === 'langsung_sd_50jt' || (float)($pkt->nilai_hps ?: $pkt->alokasi_pagu_paket) <= 50000000)
                                            @if(Auth::user() && Auth::user()->hasPermission('paket.create'))
                                                @if(in_array($pkt->status_paket, [\App\Models\PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ, 'disetujui']))
                                                    <button
                                                        type="button"
                                                        @click="selectedPaket = '{{ $pkt->nomor_paket }}'; $dispatch('open-modal', 'modal-belanja-langsung')"
                                                        class="px-2.5 py-1 rounded-lg bg-teal-600 text-xs font-semibold text-white hover:bg-teal-700 transition shadow-xs"
                                                        title="Dokumen Disetujui PPK. Eksekusi Belanja Langsung (Kwitansi)"
                                                    >
                                                        Belanja &rarr;
                                                    </button>
                                                @elseif($pkt->status_paket === \App\Models\PaketPengadaan::STATUS_BELANJA_LANGSUNG_SELESAI)
                                                    <span class="px-2 py-1 rounded-lg bg-teal-50 border border-teal-200 text-[11px] font-bold text-teal-800" title="Kwitansi sah. Menunggu pemeriksaan barang oleh Perlengkapan">
                                                        Kwitansi Sah
                                                    </span>
                                                @elseif($pkt->status_paket === \App\Models\PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                                                    <span class="px-2 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800" title="Menunggu persetujuan dokumen pengadaan oleh PPK">
                                                        Menunggu PPK
                                                    </span>
                                                @elseif($pkt->status_paket === 'penerimaan_selesai')
                                                    <a
                                                        href="{{ route('pembayaran.index', ['nomor_paket' => $pkt->nomor_paket]) }}"
                                                        class="px-2.5 py-1 rounded-lg bg-[#0969da] text-xs font-semibold text-white hover:bg-blue-700 transition shadow-xs inline-flex items-center gap-1"
                                                        title="Serah terima terbit. Buat dokumen pembayaran"
                                                    >
                                                        Dokumen Bayar &rarr;
                                                    </a>
                                                @elseif(in_array($pkt->status_paket, ['pengajuan_pembayaran', 'reviu_memo']))
                                                    <a
                                                        href="{{ route('pembayaran.index') }}"
                                                        class="px-2 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 transition"
                                                        title="Dokumen pembayaran dalam reviu memo Wadir 2 &amp; PPK"
                                                    >
                                                        Reviu Memo &rarr;
                                                    </a>
                                                @elseif($pkt->status_paket === 'perintah_bayar')
                                                    <a
                                                        href="{{ route('pembayaran.index') }}"
                                                        class="px-2 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-700 hover:bg-amber-100 transition"
                                                        title="Perintah bayar terbit. Menunggu pencairan dana oleh Keuangan"
                                                    >
                                                        Siap Cair &rarr;
                                                    </a>
                                                @elseif(in_array($pkt->status_paket, ['lunas', 'selesai']))
                                                    <span class="px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-800">
                                                        Selesai 100%
                                                    </span>
                                                @endif
                                            @endif
                                        @else
                                            @if($pkt->status_paket === \App\Models\PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                                                <span class="px-2 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-800" title="Menunggu persetujuan dokumen pengadaan oleh PPK">
                                                    Menunggu PPK
                                                </span>
                                            @elseif(in_array($pkt->status_paket, ['terdaftar', 'reviu_dokumen']))
                                                <span class="px-2 py-1 rounded-lg bg-blue-50 border border-blue-200 text-[11px] font-bold text-blue-800" title="Menunggu reviu teknis &amp; perkiraan harga oleh Pejabat Pengadaan">
                                                    Reviu Pejabat
                                                </span>
                                            @elseif(in_array($pkt->status_paket, [\App\Models\PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ, \App\Models\PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP, 'disetujui']))
                                                <a
                                                    href="{{ route('kontrak.index') }}"
                                                    class="px-2.5 py-1 rounded-lg bg-[#087F79] text-xs font-semibold text-white hover:bg-[#06635e] transition shadow-xs"
                                                    title="Dokumen Disetujui PPK. Terbitkan Dokumen Kontrak"
                                                >
                                                    Terbitkan Kontrak &rarr;
                                                </a>
                                            @elseif($pkt->status_paket === 'penerimaan_selesai')
                                                <a
                                                    href="{{ route('pembayaran.index', ['nomor_paket' => $pkt->nomor_paket]) }}"
                                                    class="px-2.5 py-1 rounded-lg bg-[#0969da] text-xs font-semibold text-white hover:bg-blue-700 transition shadow-xs inline-flex items-center gap-1"
                                                    title="Serah terima terbit. Buat dokumen pembayaran"
                                                >
                                                    Dokumen Bayar &rarr;
                                                </a>
                                            @elseif(in_array($pkt->status_paket, ['pengajuan_pembayaran', 'reviu_memo']))
                                                <a
                                                    href="{{ route('pembayaran.index') }}"
                                                    class="px-2 py-1 rounded-lg bg-indigo-50 border border-indigo-200 text-[11px] font-bold text-indigo-700 hover:bg-indigo-100 transition"
                                                    title="Dokumen pembayaran dalam reviu memo Wadir 2 &amp; PPK"
                                                >
                                                    Reviu Memo &rarr;
                                                </a>
                                            @elseif($pkt->status_paket === 'perintah_bayar')
                                                <a
                                                    href="{{ route('pembayaran.index') }}"
                                                    class="px-2 py-1 rounded-lg bg-amber-50 border border-amber-200 text-[11px] font-bold text-amber-700 hover:bg-amber-100 transition"
                                                    title="Perintah bayar terbit. Menunggu pencairan dana oleh Keuangan"
                                                >
                                                    Siap Cair &rarr;
                                                </a>
                                            @elseif(in_array($pkt->status_paket, ['lunas', 'selesai']))
                                                <span class="px-2 py-1 rounded-lg bg-emerald-50 border border-emerald-200 text-[11px] font-bold text-emerald-800">
                                                    Selesai 100%
                                                </span>
                                            @else
                                                <a
                                                    href="{{ route('kontrak.index') }}"
                                                    class="px-2.5 py-1 rounded-lg bg-[#213153] text-xs font-semibold text-white hover:bg-slate-800 transition shadow-xs"
                                                    title="Ke Halaman Kontrak Kerja"
                                                >
                                                    Kontrak &rarr;
                                                </a>
                                            @endif
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4 border-t border-slate-100">
                {{ $paketList->withQueryString()->links() }}
            </div>
        @endif
    </div>
