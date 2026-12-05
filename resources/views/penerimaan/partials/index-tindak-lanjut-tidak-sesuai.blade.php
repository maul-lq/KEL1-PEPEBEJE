{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade panel antrean tindak lanjut barang berstatus tidak sesuai agar petugas
              pemegang izin penerimaan.bast_create dapat langsung mengubah statusnya menjadi terima
              pada baris yang sama setelah barang pengganti dinyatakan sesuai.
--}}
{{--
  Partial Antrean Tindak Lanjut Barang Tidak Sesuai (`penerimaan.partials.index-tindak-lanjut-tidak-sesuai`).

  Tujuan: menyediakan pola hold-and-resolve pada tahap penerimaan fisik sehingga paket tidak mundur
          ke tahap kontrak dan tidak tercipta nomor BAST ganda saat barang pengganti sudah bagus.
  Parameter:
    - `$antreanTidakSesuai` (Collection<PenerimaanBarang>) : daftar catatan berstatus `tidak_sesuai`.
  Nilai kembali: Blok HTML antrean tindak lanjut bila pengguna memegang izin `penerimaan.bast_create`.
  Contoh pemanggilan: `@include('penerimaan.partials.index-tindak-lanjut-tidak-sesuai')`
--}}
@if(Auth::user()?->hasPermission('penerimaan.bast_create') && isset($antreanTidakSesuai) && $antreanTidakSesuai->isNotEmpty())
    @php
        $canSignResolvedBast = Auth::user()?->hasPermission('penerimaan.bast_sign') ?? false;
    @endphp
    <div x-data="penerimaanBastForm" class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80 space-y-5">
        <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 border-b border-slate-100 pb-4">
            <div>
                <h2 class="text-base font-bold text-[#213153]">Antrean Tindak Lanjut Pemeriksaan Barang</h2>
                <p class="text-xs text-slate-500 mt-0.5">Barang dalam pemeriksaan lanjutan (pending) atau menunggu penggantian rekanan (tidak sesuai).</p>
            </div>
            <span class="rounded-full bg-amber-50 border border-amber-200 px-3 py-1 text-xs font-bold text-amber-800">
                {{ $antreanTidakSesuai->count() }} Dalam Tindak Lanjut
            </span>
        </div>

        <div class="space-y-4">
            @foreach($antreanTidakSesuai as $item)
                @php
                    $isPendingItem = $item->status_fisik === 'pending';
                    $resolveFormKey = 'resolve-' . $item->id_penerimaan;
                @endphp
                <div id="tindak-lanjut-{{ $item->id_penerimaan }}" class="rounded-xl border {{ $isPendingItem ? 'border-amber-200/80 bg-amber-50/20' : 'border-rose-200/80 bg-rose-50/20' }} p-4 md:p-5 space-y-4">
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div>
                            <div class="flex items-center gap-2">
                                <span class="font-mono text-sm font-bold text-[#0969da]">{{ $item->nomor_bast }}</span>
                                <x-status-badge :status="$isPendingItem ? 'penerimaan_pending' : $item->status_fisik" size="sm" />
                            </div>
                            <p class="text-xs text-slate-600 mt-1">
                                Paket: <strong class="font-mono text-slate-800">{{ $item->nomor_paket }}</strong>
                                &bull; Penyedia: <strong>{{ $item->paket?->vendor?->nama_vendor ?? '-' }}</strong>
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
                        <p class="text-xs text-slate-700 bg-white p-3 rounded-lg border {{ $isPendingItem ? 'border-amber-100' : 'border-rose-100' }}">
                            <strong>{{ $isPendingItem ? 'Catatan Pemeriksaan Lanjutan:' : 'Catatan Ketidaksesuaian:' }}</strong> {{ $item->catatan_pemeriksaan }}
                        </p>
                    @endif

                    <form action="{{ route('penerimaan.resolve-tidak-sesuai', $item->id_penerimaan) }}" method="POST" enctype="multipart/form-data" @submit="onSubmitPdfCheck($event, '{{ $resolveFormKey }}', $refs['resolveBastFile_{{ $item->id_penerimaan }}'], {{ $canSignResolvedBast ? 'true' : 'false' }} && getResolveChoice('{{ $resolveFormKey }}') === 'terima')" class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end bg-white p-4 rounded-xl border border-slate-200">
                        @csrf
                        @if($isPendingItem)
                        <div class="md:col-span-3">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Hasil Tindak Lanjut <span class="text-rose-500">*</span>
                            </label>
                            <select
                                name="hasil_tindak_lanjut"
                                @change="setResolveChoice('{{ $resolveFormKey }}', $event.target.value)"
                                class="w-full h-9 rounded-lg border border-slate-200 bg-white px-2.5 text-xs font-semibold text-slate-800 focus:border-teal-600 focus:outline-none"
                            >
                                <option value="terima">Terima &mdash; Barang sesuai</option>
                                <option value="tidak_sesuai">Tidak Sesuai &mdash; Klaim garansi</option>
                            </select>
                        </div>
                        @endif

                        <div class="{{ $isPendingItem ? 'md:col-span-3' : ($canSignResolvedBast ? 'md:col-span-3' : 'md:col-span-4') }}">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                {{ $isPendingItem ? 'Foto Dokumentasi' : 'Foto Barang Pengganti' }} <span class="text-slate-400 font-normal">(Opsional)</span>
                            </label>
                            <input
                                type="file"
                                name="foto_barang[]"
                                accept="image/*,.pdf"
                                multiple
                                class="w-full text-xs text-slate-600 file:mr-2.5 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                            />
                        </div>
                        @if($canSignResolvedBast)
                        <div
                            x-show="getResolveChoice('{{ $resolveFormKey }}') === 'terima'"
                            x-cloak
                            class="{{ $isPendingItem ? 'md:col-span-3' : 'md:col-span-4' }}"
                            @dragover.prevent="dragging['{{ $resolveFormKey }}'] = true"
                            @dragleave.prevent="dragging['{{ $resolveFormKey }}'] = false"
                            @drop.prevent="onDropPdf($event, '{{ $resolveFormKey }}', $refs['resolveBastFile_{{ $item->id_penerimaan }}'])"
                        >
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Unggah BAST Bertanda Tangan (PDF) <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="file"
                                name="file_bast_signed"
                                x-ref="resolveBastFile_{{ $item->id_penerimaan }}"
                                accept=".pdf"
                                :required="getResolveChoice('{{ $resolveFormKey }}') === 'terima'"
                                :disabled="getResolveChoice('{{ $resolveFormKey }}') !== 'terima'"
                                @change="onChangePdf($event, '{{ $resolveFormKey }}')"
                                :class="errors['{{ $resolveFormKey }}'] ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white'"
                                class="w-full rounded-lg border p-1.5 text-xs text-slate-600 file:mr-2.5 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-800 hover:file:bg-teal-100"
                            />
                            <p x-show="errors['{{ $resolveFormKey }}']" x-cloak x-text="errors['{{ $resolveFormKey }}']" role="alert" class="text-[11px] text-rose-600 mt-1 font-medium"></p>
                        </div>
                        @endif
                        <div class="{{ $isPendingItem ? 'md:col-span-3' : ($canSignResolvedBast ? 'md:col-span-3' : 'md:col-span-5') }}">
                            <label class="block text-xs font-bold text-slate-700 mb-1">
                                Catatan Hasil Pemeriksaan
                                <span x-show="getResolveChoice('{{ $resolveFormKey }}') === 'terima'" class="text-slate-400 font-normal">(Opsional)</span>
                                <span x-show="getResolveChoice('{{ $resolveFormKey }}') !== 'terima'" x-cloak class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                name="catatan_pemeriksaan"
                                :required="getResolveChoice('{{ $resolveFormKey }}') !== 'terima'"
                                placeholder="Contoh: Uji fungsi selesai / barang pengganti sesuai, atau rincian kerusakan..."
                                class="w-full h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-teal-600 focus:outline-none"
                            />
                        </div>
                        <div class="{{ $isPendingItem ? 'md:col-span-12' : ($canSignResolvedBast ? 'md:col-span-2' : 'md:col-span-3') }} flex justify-end">
                            <button
                                type="submit"
                                :class="getResolveChoice('{{ $resolveFormKey }}') === 'tidak_sesuai' ? 'bg-rose-600 hover:bg-rose-700' : 'bg-[#087F79] hover:bg-[#06635e]'"
                                class="w-full md:w-auto px-5 py-2 rounded-xl text-xs font-bold text-white shadow-xs transition inline-flex items-center justify-center gap-1.5 cursor-pointer"
                            >
                                <span x-text="getResolveChoice('{{ $resolveFormKey }}') === 'tidak_sesuai' ? 'Tandai Tidak Sesuai' : '{{ $canSignResolvedBast ? 'Terima & Sahkan BAST' : 'Tandai Barang Sesuai' }}'"></span>
                            </button>
                        </div>
                    </form>
                </div>
            @endforeach
        </div>
    </div>
@endif
