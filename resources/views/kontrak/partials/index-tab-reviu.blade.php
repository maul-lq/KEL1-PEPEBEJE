{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Tab 1 Reviu Dokumen & Negosiasi Harga pada modul Kontrak SPK,
              memuat panel monitoring PP, form keputusan reviu PP/PPK, dan tabel antrean reviu.
--}}
{{--
  Partial Tab 1 Reviu Dokumen Pengadaan (`kontrak.partials.index-tab-reviu`).

  Tujuan: memisahkan antarmuka penelaahan teknis Pejabat Pengadaan & persetujuan PPK
          dari tab penerbitan SPK agar komponen tab tetap terukur.
  Parameter:
    - `$canTabReviu`, `$canMonitorPp`, `$canReviuPp`, `$canReviuPpk` (bool)
    - `$paketReviu`, `$paketReviuAksiList` (Collection<PaketPengadaan>)
  Nilai kembali: Blok HTML Tab 1 pada ruang lingkup Alpine `kontrakManager`.
  Contoh pemanggilan: `@include('kontrak.partials.index-tab-reviu')`
--}}
    @if($canTabReviu)
    <div x-show="activeTab === 'reviu'" class="space-y-6">

        @if($canMonitorPp && ! $canReviuPp && ! $canReviuPpk)
            {{-- menampilkan pintasan monitoring PP bagi peran pengawas tanpa hak aksi reviu langsung. --}}
            <div class="rounded-2xl bg-gradient-to-r from-blue-50 to-indigo-50/60 p-6 shadow-sm border border-blue-200/80">
                <div class="flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 pb-4 border-b border-blue-200/60">
                    <div class="flex items-center gap-3">
                        <div class="size-10 rounded-xl bg-[#0969da] text-white flex items-center justify-center shrink-0 shadow-sm">
                            <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </div>
                        <div>
                            <h2 class="text-base font-bold text-[#213153]">Pantau Pejabat Pengadaan</h2>
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <span class="px-3 py-1.5 rounded-xl bg-white text-xs font-bold text-slate-700 border border-slate-200 shadow-xs">
                            Paket 50&ndash;200 Juta: <strong class="text-[#0969da] font-mono">{{ $paketReviu->whereIn('jalur_routing', ['pp_50jt_sd_200jt', 'pp_50_sd_200jt'])->count() }}</strong>
                        </span>
                        <a href="{{ route('monitor-pp.index') }}" class="px-3 py-1.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-1">
                            <span>Monitor Lengkap</span> &rarr;
                        </a>
                    </div>
                </div>
            </div>
        @endif

        @if($canReviuPp || $canReviuPpk)
            {{-- Form Penelaahan Dokumen & Negosiasi --}}
            <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
                <div class="border-b border-slate-100 pb-4 mb-5">
                    <h2 class="text-base font-bold text-[#213153]">Form Reviu Dokumen</h2>
                </div>

                @if($paketReviuAksiList->isEmpty())
                    <div class="text-center py-10 px-4 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                        <p class="text-xs text-slate-500">Tidak ada paket yang menunggu reviu saat ini.</p>
                    </div>
                @else
                    <form action="{{ route('kontrak.reviu') }}" method="POST" class="space-y-4">
                        @csrf

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">

                            {{-- Pilih Paket --}}
                            <div class="md:col-span-2">
                                <label for="nomor_paket_reviu" class="block text-xs font-bold text-slate-700 mb-1">
                                    Pilih Paket Pengadaan Antrean Telaah <span class="text-rose-500">*</span>
                                </label>
                                <select
                                    id="nomor_paket_reviu"
                                    name="nomor_paket"
                                    required
                                    @change="
                                        let sel = $event.target.options[$event.target.selectedIndex];
                                        hpsVal = sel.getAttribute('data-hps') || 0;
                                        selectedPaket = {
                                            nomor: sel.value,
                                            nama: sel.getAttribute('data-nama') || '',
                                            unit: sel.getAttribute('data-unit') || '',
                                            hps: sel.getAttribute('data-hps') || 0,
                                            status: sel.getAttribute('data-status') || '',
                                            surat: sel.getAttribute('data-surat') || '',
                                            fileDokumen: sel.getAttribute('data-file-dokumen') || '',
                                            fileKak: sel.getAttribute('data-file-kak') || '',
                                            fileSpek: sel.getAttribute('data-file-spek') || ''
                                        };
                                        if (['terdaftar', 'reviu_dokumen'].includes(selectedPaket.status) && {{ $canReviuPp ? 'true' : 'false' }}) {
                                            selectedStatusReviu = 'terverifikasi_pp';
                                        } else if (selectedPaket.status === 'menunggu_approval_ppk' && {{ $canReviuPpk ? 'true' : 'false' }}) {
                                            selectedStatusReviu = 'disetujui';
                                        }
                                    "
                                    class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                                >
                                    <option value="">-- Pilih Paket Pengadaan --</option>
                                    @foreach($paketReviuAksiList as $pktR)
                                        <option
                                            value="{{ $pktR->nomor_paket }}"
                                            data-hps="{{ $pktR->nilai_hps }}"
                                            data-nama="{{ $pktR->nama_paket }}"
                                            data-unit="{{ $pktR->permohonan->unit->nama_unit ?? ($pktR->permohonan->kode_unit ?? '-') }}"
                                            data-status="{{ $pktR->status_paket }}"
                                            data-surat="{{ $pktR->nomor_surat ?? '-' }}"
                                            data-file-dokumen="{{ $pktR->file_dokumen_pengadaan ? asset('storage/' . $pktR->file_dokumen_pengadaan) : '' }}"
                                            data-file-kak="{{ $pktR->permohonan && $pktR->permohonan->file_kak ? asset('storage/' . $pktR->permohonan->file_kak) : '' }}"
                                            data-file-spek="{{ $pktR->permohonan && $pktR->permohonan->file_spesifikasi_teknis ? asset('storage/' . $pktR->permohonan->file_spesifikasi_teknis) : '' }}"
                                        >
                                            [{{ $pktR->nomor_paket }}] {{ $pktR->nama_paket }} &bull; Perkiraan: Rp {{ number_format($pktR->nilai_hps, 0, ',', '.') }} &bull; {{ strtoupper(str_replace('_', ' ', $pktR->jalur_routing)) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Keputusan Reviu Sesuai Permission --}}
                            <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80 space-y-2">
                                <span class="block text-xs font-bold text-slate-800">Keputusan Hasil Reviu <span class="text-rose-500">*</span></span>
                                @if($canReviuPp)
                                    <label
                                        @if($canReviuPpk) x-show="!selectedPaket.status || ['terdaftar', 'reviu_dokumen'].includes(selectedPaket.status)" @endif
                                        class="flex items-center text-xs text-slate-800 cursor-pointer gap-2"
                                    >
                                        <input type="radio" name="status_reviu" value="terverifikasi_pp" x-model="selectedStatusReviu" class="text-[#0969da] focus:ring-[#0969da]">
                                        <span><strong>Verifikasi Berhasil</strong> &mdash; Spesifikasi &amp; perkiraan harga sesuai. Teruskan ke PPK.</span>
                                    </label>
                                @endif
                                @if($canReviuPpk)
                                    <label
                                        @if($canReviuPp) x-show="selectedPaket.status === 'menunggu_approval_ppk'" @endif
                                        class="flex items-center text-xs text-slate-800 cursor-pointer gap-2"
                                    >
                                        <input type="radio" name="status_reviu" value="disetujui" x-model="selectedStatusReviu" class="text-[#087F79] focus:ring-[#087F79]">
                                        <span><strong>Disetujui</strong> &mdash; Dokumen disetujui, siap penerbitan kontrak oleh Unit Pengadaan.</span>
                                    </label>
                                @endif
                                <label class="flex items-center text-xs text-slate-800 cursor-pointer gap-2">
                                    <input type="radio" name="status_reviu" value="perlu_perbaikan" x-model="selectedStatusReviu" class="text-rose-600 focus:ring-rose-500">
                                    <span><strong>Perlu Perbaikan</strong> &mdash; Kembalikan berkas ke Unit Pengadaan.</span>
                                </label>
                            </div>

                            {{-- Info Box Spesifikasi Teknis & Perkiraan Harga --}}
                            @if($canReviuPp)
                                <div
                                    @if($canReviuPpk) x-show="!selectedPaket.status || ['terdaftar', 'reviu_dokumen'].includes(selectedPaket.status)" @endif
                                    class="p-4 rounded-xl bg-amber-50/60 border border-amber-200/80 space-y-3"
                                >
                                    <div class="flex items-center justify-between pb-2 border-b border-amber-200/60">
                                        <span class="text-xs font-bold text-amber-900 flex items-center gap-1.5">
                                            <svg class="size-4 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            Ringkasan Dokumen Pengadaan
                                        </span>
                                        <span class="text-[10px] font-bold px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 border border-amber-200">Jalur 50 - 200 Juta</span>
                                    </div>

                                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                                        <div>
                                            <span class="text-slate-500 block text-[11px]">Nomor Surat Usulan:</span>
                                            <span class="font-mono font-semibold text-slate-800" x-text="selectedPaket.surat || '-'">-</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-500 block text-[11px]">Unit Pengusul:</span>
                                            <span class="font-semibold text-slate-800" x-text="selectedPaket.unit || '-'">-</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-500 block text-[11px]">Perkiraan Harga:</span>
                                            <span class="font-mono font-bold text-emerald-700" x-text="selectedPaket.hps ? formatRupiah(selectedPaket.hps) : 'Rp 0'">Rp 0</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-500 block text-[11px]">Tugas Pejabat Pengadaan:</span>
                                            <span class="text-slate-700 font-medium">Reviu spesifikasi teknis &amp; kewajaran harga</span>
                                        </div>
                                    </div>

                                    {{-- Dokumen Penunjang Pengadaan --}}
                                    <div class="pt-2 border-t border-amber-200/60 flex flex-wrap gap-2 text-xs">
                                        <template x-if="selectedPaket.fileDokumen">
                                            <a :href="selectedPaket.fileDokumen" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 font-medium hover:bg-amber-100/50 shadow-xs">
                                                <svg class="size-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Dokumen Unit Pengadaan</span>
                                            </a>
                                        </template>
                                        <template x-if="selectedPaket.fileKak">
                                            <a :href="selectedPaket.fileKak" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 font-medium hover:bg-amber-100/50 shadow-xs">
                                                <svg class="size-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Kerangka Acuan Kerja</span>
                                            </a>
                                        </template>
                                        <template x-if="selectedPaket.fileSpek">
                                            <a :href="selectedPaket.fileSpek" target="_blank" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-white border border-amber-300 text-amber-900 font-medium hover:bg-amber-100/50 shadow-xs">
                                                <svg class="size-3.5 text-amber-700" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Spesifikasi Teknis</span>
                                            </a>
                                        </template>
                                        <template x-if="!selectedPaket.fileDokumen && !selectedPaket.fileKak && !selectedPaket.fileSpek">
                                            <span class="text-amber-800 text-[11px] italic">Pilih paket untuk melihat tautan berkas telaah.</span>
                                        </template>
                                    </div>
                                </div>
                            @endif
                            @if($canReviuPpk)
                                <div
                                    @if($canReviuPp) x-show="selectedPaket.status === 'menunggu_approval_ppk'" @endif
                                    class="p-4 rounded-xl bg-purple-50/60 border border-purple-200/80 space-y-1"
                                >
                                    <h4 class="text-xs font-bold text-purple-900">Persetujuan PPK</h4>
                                    <p class="text-[11px] text-purple-800 leading-relaxed">
                                        Persetujuan PPK meneruskan paket ke tahap kontrak atau belanja.
                                    </p>
                                </div>
                            @endif

                            {{-- Catatan Perbaikan --}}
                            <div class="md:col-span-2">
                                <label for="catatan_perbaikan" class="block text-xs font-bold text-slate-700 mb-1">
                                    Catatan Rekomendasi &amp; Perbaikan
                                    <span class="text-slate-400 font-normal">(Wajib jika memilih 'Perlu Perbaikan')</span>
                                </label>
                                <textarea
                                    id="catatan_perbaikan"
                                    name="catatan_perbaikan"
                                    rows="3"
                                    placeholder="Tuliskan hasil reviu atau poin yang perlu diperbaiki Unit Pengadaan..."
                                    class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                                ></textarea>
                            </div>

                        </div>

                        <div class="flex items-center justify-end pt-3 border-t border-slate-100">
                            <button
                                type="submit"
                                class="px-6 py-2.5 rounded-xl bg-[#213153] text-xs font-bold text-white hover:bg-slate-800 shadow-sm transition"
                            >
                                @if($canReviuPp && $canReviuPpk)
                                    <span x-text="selectedPaket.status === 'menunggu_approval_ppk' ? 'Kirim Persetujuan PPK' : 'Kirim Keputusan Pejabat Pengadaan'">Kirim Keputusan</span>
                                @elseif($canReviuPp)
                                    Kirim Keputusan Pejabat Pengadaan
                                @elseif($canReviuPpk)
                                    Kirim Persetujuan PPK
                                @endif
                            </button>
                        </div>
                    </form>
                @endif
            </div>
        @endif

        {{-- Tabel Antrean Paket Reviu --}}
        <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
            <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
                <div>
                    <h3 class="text-sm font-bold text-[#213153]">Antrean Reviu Dokumen</h3>
                </div>
                <span class="text-xs font-bold text-slate-400 font-mono">{{ $paketReviu->count() }} Paket</span>
            </div>

            @if($paketReviu->isEmpty())
                <div class="text-center py-8 text-xs text-slate-400">Tidak ada paket pengadaan dalam antrean reviu.</div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs border-collapse">
                        <thead>
                            <tr class="bg-slate-50 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                                <th class="px-5 py-3">Paket Pengadaan</th>
                                <th class="px-5 py-3">Perkiraan Harga</th>
                                <th class="px-5 py-3">Jalur</th>
                                <th class="px-5 py-3">Pejabat Pengadaan</th>
                                <th class="px-5 py-3">Catatan Reviu</th>
                                <th class="px-5 py-3">PPK Penanggung Jawab</th>
                                <th class="px-5 py-3">Status</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach($paketReviu as $pr)
                                <tr class="hover:bg-slate-50/50 transition">
                                    <td class="px-5 py-3.5">
                                        <a href="{{ route('paket.show', $pr->nomor_paket) }}" class="font-mono font-bold text-[#0969da] hover:underline block">
                                            {{ $pr->nomor_paket }}
                                        </a>
                                        <span class="text-xs font-semibold text-slate-800 line-clamp-1 mt-0.5">{{ $pr->nama_paket }}</span>
                                        <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-50 text-[#0969da] font-mono mt-1">
                                            Putaran #{{ $pr->putaranReviuAktif() }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 font-mono font-bold text-emerald-600">
                                        Rp {{ number_format($pr->nilai_hps, 0, ',', '.') }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-700">
                                            {{ strtoupper(str_replace('_', ' ', $pr->jalur_routing)) }}
                                        </span>
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-700">
                                        <div class="font-semibold text-slate-800">{{ $pr->ppUser->nama ?? (in_array($pr->jalur_routing, ['pp_50jt_sd_200jt', 'pp_50_sd_200jt']) ? 'PP Belum Ditugaskan' : '-') }}</div>
                                        @if(in_array($pr->jalur_routing, ['pp_50jt_sd_200jt', 'pp_50_sd_200jt']) && $pr->ppUser)
                                            <div class="text-[10px] text-slate-400 font-mono">NIP: {{ $pr->ppUser->nip ?? '-' }}</div>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5">
                                        @php
                                            $reviuPpk = $pr->reviuDokumen->where('role_reviewer', 'ppk')->sortByDesc('putaran_ke')->first();
                                        @endphp
                                        @if($pr->catatan_verifikasi_pp)
                                            <div class="text-[11px] font-semibold text-slate-800">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-amber-100 text-amber-800 mr-1">Pejabat</span>
                                                "{{ $pr->catatan_verifikasi_pp }}"
                                            </div>
                                        @endif
                                        @if($reviuPpk && $reviuPpk->catatan_perbaikan)
                                            <div class="text-[11px] font-semibold text-purple-800 mt-1" title="{{ $reviuPpk->catatan_perbaikan }}">
                                                <span class="inline-flex items-center px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800 mr-1">PPK</span>
                                                "{{ $reviuPpk->catatan_perbaikan }}"
                                            </div>
                                        @endif
                                        @if(!$pr->catatan_verifikasi_pp && (!$reviuPpk || !$reviuPpk->catatan_perbaikan))
                                            <span class="text-slate-400 italic">Belum ada catatan</span>
                                        @endif
                                    </td>
                                    <td class="px-5 py-3.5 text-slate-700">
                                        {{ $pr->ppkUser->nama ?? ($pr->jalur_routing === 'langsung_sd_50jt' ? '(Belanja Langsung)' : 'Belum Ditugaskan') }}
                                    </td>
                                    <td class="px-5 py-3.5">
                                        <x-status-badge :status="$pr->status_paket" size="sm" />
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif
        </div>

    </div>
    @endif
