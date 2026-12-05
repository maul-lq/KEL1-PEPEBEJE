{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Formulir Pemeriksaan Fisik & Serah Terima Barang (BAST)
              bagi Unit Perlengkapan & BMN mencakup pilihan paket Kontrak (>50jt) atau
              Belanja Langsung (<=50jt), klasifikasi belanja barang/modal, dan unggah multi-foto.
--}}
{{--
  Partial Formulir Pemeriksaan & Serah Terima (`penerimaan.partials.index-form-inspeksi`).

  Tujuan: memisahkan form input pemeriksaan fisik barang dan penerbitan BAST HMAC dari
          tabel daftar BAST dan lightbox dokumentasi foto.
  Parameter:
    - `$kontrakList` (Collection<KontrakSPK>) : daftar kontrak > Rp 50 Juta siap periksa.
    - `$belanjaLangsungList` (Collection<PaketPengadaan>) : daftar belanja langsung <= Rp 50 Juta siap periksa.
  Nilai kembali: Blok HTML formulir pengesahan serah terima barang.
  Contoh pemanggilan: `@include('penerimaan.partials.index-form-inspeksi')`
--}}
    {{-- 4. Formulir Pemeriksaan Barang & Serah Terima (Khusus Pemegang Izin Pemeriksaan Fisik) --}}
    @if(Auth::user()?->hasPermission('penerimaan.bast_create'))
    @php
        $canSignBastNow = Auth::user()?->hasPermission('penerimaan.bast_sign') ?? false;
    @endphp
    <div x-data="penerimaanBastForm" data-initial-status="{{ old('status_fisik', 'terima') }}" class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80">
        <div class="border-b border-slate-100 pb-4 mb-6">
            <h2 class="text-base font-bold text-[#213153]">
                {{ $canSignBastNow ? 'Formulir Pemeriksaan & Serah Terima Barang' : 'Formulir Pemeriksaan Fisik Barang' }}
            </h2>
        </div>

        <form action="{{ route('penerimaan.store') }}" method="POST" enctype="multipart/form-data" @submit="onSubmitPdfCheck($event, 'main', $refs.mainBastFile, {{ $canSignBastNow ? 'true' : 'false' }} && statusFisik === 'terima')" class="space-y-6">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                <div class="md:col-span-2 space-y-4">
                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">
                            Pilih Paket Pengadaan <span class="text-rose-500">*</span>
                        </label>
                        {{-- memisahkan dropdown paket Kontrak SPK dan Belanja Langsung agar Unit Perlengkapan tetap dapat menerima barang tanpa SPK pada nominal <= Rp 50 Juta. --}}
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            {{-- Opsi A: Kontrak (>50jt) --}}
                            <div class="p-4 rounded-xl border border-slate-200 bg-white space-y-2">
                                <span class="text-xs font-bold text-[#213153] block">Opsi A: Paket dengan Kontrak (&gt; Rp 50 Juta)</span>
                                <select id="nomor_kontrak_spk" name="nomor_kontrak_spk" class="w-full h-10 rounded-lg border border-slate-200 text-xs text-slate-800 bg-white px-2 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                                    <option value="">-- Pilih Kontrak Kerja / Pesanan --</option>
                                    @foreach($kontrakList as $k)
                                        <option value="{{ $k->nomor_kontrak_spk ?? $k->nomor_spk }}">
                                            [{{ strtoupper($k->tipe_dokumen ?? 'SPK') }}: {{ $k->nomor_spk }}] Paket: {{ $k->nomor_paket }} &bull; Rp {{ number_format($k->nilai_kontrak, 0, ',', '.') }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            {{-- Opsi B: Belanja Langsung (<=50jt) --}}
                            <div class="p-4 rounded-xl border border-teal-200 bg-teal-50/50 space-y-2">
                                <span class="text-xs font-bold text-[#087F79] block">Opsi B:  Belanja Langsung</span>
                                <select id="nomor_paket" name="nomor_paket" class="w-full h-10 rounded-lg border border-teal-200 text-xs text-slate-800 bg-white px-2 focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
                                    <option value="">-- Pilih Paket Belanja Langsung --</option>
                                    @foreach($belanjaLangsungList as $bl)
                                        <option value="{{ $bl->nomor_paket }}">
                                            [{{ $bl->nomor_paket }}] Kwitansi: {{ $bl->nomor_kwitansi_belanja ?? '-' }} &bull; Rp {{ number_format($bl->nilai_hps, 0, ',', '.') }} ({{ $bl->vendor->nama_vendor ?? '-' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1">*Pilih salah satu: Opsi A (&gt; Rp 50 Juta dengan kontrak) atau Opsi B (&le; Rp 50 Juta belanja langsung).</p>
                    </div>
                </div>

                <div>
                    <label for="nomor_bast" class="block text-xs font-bold text-slate-700 mb-1">
                        Nomor Bukti Serah Terima <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="nomor_bast"
                        name="nomor_bast"
                        value="{{ old('nomor_bast', 'BAST/PNJ/' . date('Y') . '/' . rand(100, 999)) }}"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    />
                </div>

                <div>
                    <label for="tanggal_terima" class="block text-xs font-bold text-slate-700 mb-1">
                        Tanggal Pemeriksaan Barang <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="date"
                        id="tanggal_terima"
                        name="tanggal_terima"
                        value="{{ old('tanggal_terima', date('Y-m-d')) }}"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    />
                </div>

                <div>
                    <label for="status_fisik" class="block text-xs font-bold text-slate-700 mb-1">
                        Kondisi Pemeriksaan Barang <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="status_fisik"
                        name="status_fisik"
                        x-model="statusFisik"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs font-semibold text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >
                        <option value="terima" {{ old('status_fisik', 'terima') === 'terima' ? 'selected' : '' }}>
                            Terima &mdash; Barang sesuai pesanan, siap dibayar
                        </option>
                        <option value="pending" {{ old('status_fisik') === 'pending' ? 'selected' : '' }}>
                            Pending &mdash; Dalam instalasi atau uji fungsi lanjutan
                        </option>
                        <option value="tidak_sesuai" {{ old('status_fisik') === 'tidak_sesuai' ? 'selected' : '' }}>
                            Tidak Sesuai &mdash; Barang rusak, cacat, atau jumlah kurang
                        </option>
                    </select>
                </div>

                <div>
                    <label for="kategori_belanja" class="block text-xs font-bold text-slate-700 mb-1">
                        Kategori Belanja (Persediaan / Aset) <span class="text-rose-500">*</span>
                    </label>
                    <select id="kategori_belanja" name="kategori_belanja" required class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                        <option value="belanja_barang">Belanja Barang (Persediaan Kampus)</option>
                        <option value="belanja_modal">Belanja Modal (Aset Tetap Kampus)</option>
                    </select>
                </div>

                <div>
                    <label for="foto_barang" class="block text-xs font-bold text-slate-700 mb-1">
                        Unggah Foto Barang <span class="text-slate-400 font-normal">(Bisa Lebih dari Satu)</span>
                    </label>
                    <input
                        type="file"
                        id="foto_barang"
                        name="foto_barang[]"
                        accept="image/*,.pdf"
                        multiple
                        class="w-full text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                    />
                </div>

                <div>
                    <label for="keterangan_foto" class="block text-xs font-bold text-slate-700 mb-1">
                        Keterangan Foto <span class="text-slate-400 font-normal">(Opsional)</span>
                    </label>
                    <input
                        type="text"
                        id="keterangan_foto"
                        name="keterangan_foto"
                        value="{{ old('keterangan_foto') }}"
                        placeholder="Contoh: Tampak depan item, label nomor seri, &amp; segel kemasan..."
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    />
                </div>

                @if($canSignBastNow)
                {{-- hanya tampil dan wajib diunggah saat kondisi terima dipilih karena BAST bertanda tangan belum terbit pada kondisi tidak_sesuai. --}}
                <div
                    x-show="statusFisik === 'terima'"
                    x-cloak
                    @dragover.prevent="dragging['main'] = true"
                    @dragleave.prevent="dragging['main'] = false"
                    @drop.prevent="onDropPdf($event, 'main', $refs.mainBastFile)"
                    :class="dragging['main'] ? 'ring-2 ring-[#0969da]/30 rounded-xl p-2 -m-2 bg-blue-50/40' : ''"
                    class="md:col-span-2"
                >
                    <label for="file_bast_signed" class="block text-xs font-bold text-slate-700 mb-1">
                        Unggah Bukti Serah Terima Bertanda Tangan (PDF) <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="file"
                        id="file_bast_signed"
                        name="file_bast_signed"
                        x-ref="mainBastFile"
                        accept=".pdf"
                        :required="statusFisik === 'terima'"
                        :disabled="statusFisik !== 'terima'"
                        @change="onChangePdf($event, 'main')"
                        :class="errors['main'] ? 'border-rose-400 bg-rose-50/40' : '{{ $errors->has('file_bast_signed') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }}'"
                        class="w-full rounded-xl border p-2 text-xs text-slate-600 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                    />
                    <p class="text-[11px] text-slate-400 mt-1">Format wajib: PDF (maks. 10 MB).</p>
                    <p x-show="errors['main']" x-cloak x-text="errors['main']" role="alert" class="text-[11px] text-rose-600 mt-1 font-medium"></p>
                    @error('file_bast_signed')
                        <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>
                @endif

                <div class="md:col-span-2">
                    <label for="catatan_pemeriksaan" class="block text-xs font-bold text-slate-700 mb-1">
                        Catatan Pemeriksaan Barang
                    </label>
                    <textarea
                        id="catatan_pemeriksaan"
                        name="catatan_pemeriksaan"
                        rows="2"
                        placeholder="Jumlah dan spesifikasi barang telah sesuai kontrak, atau tuliskan rincian kerusakan bila tidak sesuai..."
                        class="w-full rounded-xl border {{ $errors->has('catatan_pemeriksaan') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >{{ old('catatan_pemeriksaan') }}</textarea>
                    @error('catatan_pemeriksaan')
                        <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            <div class="rounded-xl border border-blue-100 bg-blue-50/50 p-3.5 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-2 text-xs text-slate-700">
                <div class="flex items-center gap-2">
                    <svg class="size-4 text-[#0969da] shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <span><strong>Waktu Pemeriksaan:</strong> Dicatat otomatis saat formulir disimpan.</span>
                </div>
                @if($canSignBastNow)
                    <div class="flex items-center gap-1.5 font-mono text-[11px] text-[#0969da] font-semibold">
                        <svg class="size-3.5 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                        <span>Tanda Tangan Digital Aktif</span>
                    </div>
                @else
                    <div class="text-[11px] text-amber-800 font-semibold">
                        Pengesahan BAST dilakukan setelah pemeriksaan oleh pemegang hak penerbitan BAST.
                    </div>
                @endif
            </div>

            <div class="flex items-center justify-end gap-3 pt-6 border-t border-slate-100">
                <button
                    type="submit"
                    class="px-6 py-2.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-2"
                >
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 19l9 2-9-18-9 18 9-2zm0 0v-8"/></svg>
                    <span>{{ $canSignBastNow ? 'Sahkan Serah Terima Barang' : 'Simpan Hasil Pemeriksaan Barang' }}</span>
                </button>
            </div>
        </form>
    </div>
    @endif
