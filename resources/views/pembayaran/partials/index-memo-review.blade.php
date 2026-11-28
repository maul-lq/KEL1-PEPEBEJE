{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Panel 2 Persetujuan Memo Pembayaran Paralel oleh Wadir II
              dan PPK beserta tautan berkas kontrak, BAST, kwitansi, dan invoice tagihan.
--}}
{{--
  Partial Panel Persetujuan Memo Pembayaran (`pembayaran.partials.index-memo-review`).

  Tujuan: merangkum antrean persetujuan memo bayar bagi pemegang izin `pembayaran.memo_ppk`
          atau `pembayaran.memo_wadir2` lengkap dengan unggah file memo fisik dan penolakan.
  Parameter:
    - `$memoMenungguReview` (Collection<MemoPembayaran>) : daftar memo bayar berstatus pending.
  Nilai kembali: Blok HTML Panel 2 persetujuan memo pembayaran paralel.
  Contoh pemanggilan: `@include('pembayaran.partials.index-memo-review')`
--}}
    @if(Auth::user()->hasAnyPermission(['pembayaran.memo_ppk', 'pembayaran.memo_wadir2']))
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="border-b border-slate-100 pb-4 mb-5">
            <h2 class="text-base font-bold text-[#213153] flex items-center gap-2">
                <span>2. Persetujuan Memo Pembayaran</span>
                <span class="text-xs font-normal text-slate-400 font-mono">(Wadir II &amp; PPK)</span>
            </h2>
            <p class="text-xs text-slate-500 mt-0.5">Persetujuan paralel oleh Wakil Direktur II dan PPK penanggung jawab.</p>
        </div>

        @if($memoMenungguReview->isEmpty())
            <div class="text-center py-8 text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                Belum ada memo pembayaran menunggu persetujuan.
            </div>
        @else
            <div class="space-y-4">
                @foreach($memoMenungguReview as $memo)
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col md:flex-row md:items-center justify-between gap-4">
                        @php
                            $memoPay = $memo->pembayaran;
                            $memoPkt = $memoPay?->paket;
                            $perikatanFile = $memoPkt?->kontrakSpk?->file_spk ?: $memoPay?->file_dokumen_perikatan;
                            $bastFile = $memoPkt?->penerimaanBarang?->sortByDesc('id_penerimaan')?->first()?->file_bast_signed;
                        @endphp
                        <div class="space-y-1">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-xs text-[#0969da]">{{ $memo->nomor_memo ?: 'Belum Ada No. Memo' }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $memo->role_approver === 'wadir_2' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800' }}">
                                    {{ $memo->role_approver === 'wadir_2' ? 'WADIR II' : 'PPK' }}
                                </span>
                            </div>
                            <h4 class="text-xs font-bold text-slate-800">Paket: {{ $memoPay?->nomor_paket ?? '-' }}</h4>
                            <p class="text-[11px] text-slate-500">
                                Nominal: <strong>Rp {{ number_format($memoPay?->nominal_pengajuan ?? 0, 0, ',', '.') }}</strong> &bull; No. Bayar: <span class="font-mono">{{ $memo->nomor_pembayaran }}</span>
                                @if(!empty($memoPkt?->vendor?->nama_vendor))
                                    &bull; Rekanan: <span class="font-medium text-slate-700">{{ $memoPkt->vendor->nama_vendor }}</span>
                                @endif
                            </p>
                            @if(!empty($memo->file_memo) || !empty($perikatanFile) || !empty($bastFile) || !empty($memoPay?->file_kwitansi) || !empty($memoPay?->file_invoice) || !empty($memoPay?->file_dokumen_penunjang))
                                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 pt-1 text-[11px]">
                                    @if(!empty($memo->file_memo))
                                        <a href="{{ asset('storage/' . $memo->file_memo) }}" target="_blank" class="inline-flex items-center gap-1 font-bold text-[#0969da] hover:underline">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Memo Resmi</span>
                                        </a>
                                    @endif
                                    @if(!empty($perikatanFile))
                                        <a href="{{ asset('storage/' . $perikatanFile) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline">Dokumen Kontrak</a>
                                    @endif
                                    @if(!empty($bastFile))
                                        <a href="{{ asset('storage/' . $bastFile) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline">Serah Terima</a>
                                    @endif
                                    @if(!empty($memoPay?->file_kwitansi))
                                        <a href="{{ asset('storage/' . $memoPay->file_kwitansi) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline">Kwitansi{{ $memoPay->nomor_kwitansi ? ' (' . $memoPay->nomor_kwitansi . ')' : '' }}</a>
                                    @endif
                                    @if(!empty($memoPay?->file_invoice))
                                        <a href="{{ asset('storage/' . $memoPay->file_invoice) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline">Invoice{{ $memoPay->nomor_invoice ? ' (' . $memoPay->nomor_invoice . ')' : '' }}</a>
                                    @endif
                                    @if(!empty($memoPay?->file_dokumen_penunjang))
                                        <a href="{{ asset('storage/' . $memoPay->file_dokumen_penunjang) }}" target="_blank" class="font-semibold text-[#0969da] hover:underline">Penunjang</a>
                                    @endif
                                </div>
                            @endif
                        </div>

                        <form action="{{ route('pembayaran.memo.approve') }}" method="POST" enctype="multipart/form-data" class="flex flex-col sm:flex-row flex-wrap items-end sm:items-center gap-2 shrink-0">
                            @csrf
                            {{-- mempertahankan id_memo dan id_memo_bayar sekaligus demi kompatibilitas validasi backend yang sudah ada. --}}
                            <input type="hidden" name="id_memo" value="{{ $memo->id }}">
                            <input type="hidden" name="id_memo_bayar" value="{{ $memo->id }}">

                            <div class="flex flex-col gap-1">
                                <input type="text"
                                       name="nomor_memo"
                                       value="{{ $memo->nomor_memo ?? ('MEMO-BAYAR/' . date('Y') . '/' . rand(100, 999)) }}"
                                       placeholder="Nomor Memo..."
                                       class="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 w-44 font-mono">
                            </div>

                            <div class="flex flex-col gap-1">
                                <input type="file"
                                       name="file_memo"
                                       accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                       class="h-9 rounded-lg border border-slate-200 bg-white px-2 py-1 text-[11px] text-slate-600 w-48 file:mr-1 file:py-0.5 file:px-2 file:rounded file:border-0 file:text-[10px] file:bg-blue-100 file:text-[#0969da] cursor-pointer">
                            </div>

                            <input type="text" name="catatan" placeholder="Catatan persetujuan..." class="h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs text-slate-700 w-44">

                            <div class="flex items-center gap-1.5">
                                <button type="submit" name="status_memo" value="disetujui" class="h-9 px-3.5 rounded-lg bg-emerald-600 text-xs font-bold text-white hover:bg-emerald-700 transition cursor-pointer">
                                    Setujui
                                </button>

                                <button type="submit" name="status_memo" value="ditolak" class="h-9 px-3 rounded-lg bg-rose-600 text-xs font-bold text-white hover:bg-rose-700 transition cursor-pointer">
                                    Tolak
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </div>
        @endif
    </div>
    @endif
