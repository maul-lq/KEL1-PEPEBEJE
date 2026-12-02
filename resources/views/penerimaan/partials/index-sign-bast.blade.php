{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade panel pengesahan Berita Acara Serah Terima (BAST) bagi pemegang izin penerimaan.bast_sign atas barang yang telah diperiksa fisiknya.
--}}
{{--
  Partial Antrean Pengesahan BAST (`penerimaan.partials.index-sign-bast`).

  Tujuan: memfasilitasi pemegang izin `penerimaan.bast_sign` mengesahkan hasil pemeriksaan fisik
          dari pemegang `penerimaan.bast_create` menjadi dokumen BAST resmi bertanda tangan digital.
  Parameter:
    - `$antreanPengesahanBast` (Collection<PenerimaanBarang>) : daftar hasil inspeksi berstatus `menunggu_bast`.
  Nilai kembali: Blok HTML antrean pengesahan BAST bila pengguna berizin dan antrean tidak kosong.
  Contoh pemanggilan: `@include('penerimaan.partials.index-sign-bast')`
--}}
@if(Auth::user()?->hasPermission('penerimaan.bast_sign') && isset($antreanPengesahanBast) && $antreanPengesahanBast->isNotEmpty())
    <div x-data="penerimaanBastForm" class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-teal-200/80 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 pb-4">
            <div>
                <h2 class="text-base font-bold text-[#213153]">Antrean Pengesahan Berita Acara Serah Terima</h2>
                <p class="text-xs text-slate-500 mt-0.5">Pemeriksaan fisik telah dicatat dan menunggu penerbitan BAST.</p>
            </div>
            <span class="rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800">
                {{ $antreanPengesahanBast->count() }} Menunggu Pengesahan
            </span>
        </div>

        <div class="space-y-4">
            @foreach($antreanPengesahanBast as $item)
                <div class="rounded-xl border border-slate-200 bg-slate-50/50 p-4 md:p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-sm font-bold text-[#0969da]">{{ $item->nomor_bast }}</span>
                                <x-status-badge :status="$item->status_fisik" size="sm" />
                            </div>
                            <p class="text-xs text-slate-600 mt-1">
                                Paket: <strong class="font-mono text-slate-800">{{ $item->nomor_paket }}</strong>
                                &bull; Pemeriksa: <strong>{{ $item->user?->nama ?? '-' }}</strong>
                                &bull; Tanggal Periksa: {{ $item->tanggal_penerimaan ? \Carbon\Carbon::parse($item->tanggal_penerimaan)->format('d/m/Y') : '-' }}
                            </p>
                        </div>
                        <div>
                            @if($item->kategori_belanja === 'belanja_modal')
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-blue-50 text-[#0969da] border border-blue-200">
                                    Aset Tetap (Modal)
                                </span>
                            @else
                                <span class="inline-flex items-center px-2.5 py-1 rounded-full text-xs font-bold bg-teal-50 text-teal-800 border border-teal-200">
                                    Persediaan (Barang)
                                </span>
                            @endif
                        </div>
                    </div>

                    @if($item->catatan_pemeriksaan)
                        <p class="text-xs text-slate-700 bg-white p-3 rounded-lg border border-slate-200">
                            <strong>Catatan Pemeriksaan:</strong> {{ $item->catatan_pemeriksaan }}
                        </p>
                    @endif

                    @php $signFormKey = 'sign-' . $item->id_penerimaan; @endphp
                    <form action="{{ route('penerimaan.sign', $item->id_penerimaan) }}" method="POST" enctype="multipart/form-data" @submit="onSubmitPdfCheck($event, '{{ $signFormKey }}', $refs['signBastFile_{{ $item->id_penerimaan }}'], true)" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end bg-white p-4 rounded-xl border border-slate-200">
                        @csrf
                        <div
                            class="md:col-span-5"
                            @dragover.prevent="dragging['{{ $signFormKey }}'] = true"
                            @dragleave.prevent="dragging['{{ $signFormKey }}'] = false"
                            @drop.prevent="onDropPdf($event, '{{ $signFormKey }}', $refs['signBastFile_{{ $item->id_penerimaan }}'])"
                        >
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Unggah Bukti Serah Terima Bertanda Tangan (PDF) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="file"
                                name="file_bast_signed"
                                x-ref="signBastFile_{{ $item->id_penerimaan }}"
                                accept=".pdf"
                                required
                                @change="onChangePdf($event, '{{ $signFormKey }}')"
                                :class="errors['{{ $signFormKey }}'] ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white'"
                                class="w-full rounded-lg border p-1.5 text-xs text-slate-600 file:mr-2.5 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-800 hover:file:bg-teal-100"
                            />
                            <p x-show="errors['{{ $signFormKey }}']" x-cloak x-text="errors['{{ $signFormKey }}']" role="alert" class="text-[11px] text-rose-600 mt-1 font-medium"></p>
                        </div>
                        <div class="md:col-span-4">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Catatan Pengesahan <span class="text-slate-400 font-normal">(Opsional)</span>
                            </label>
                            <input
                                type="text"
                                name="catatan_pemeriksaan"
                                value="{{ $item->catatan_pemeriksaan }}"
                                placeholder="Catatan tambahan pengesahan BAST..."
                                class="w-full h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-teal-600 focus:outline-none"
                            />
                        </div>
                        <div class="md:col-span-3 flex justify-end">
                            <button
                                type="submit"
                                class="w-full md:w-auto px-5 py-2 rounded-xl bg-[#087F79] text-xs font-bold text-white hover:bg-[#06635e] shadow-xs transition inline-flex items-center justify-center gap-1.5 cursor-pointer"
                            >
                                <span>Sahkan &amp; Terbitkan BAST</span>
                            </button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
    </div>
@endif
