{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Tab 2 Penerbitan Kontrak / SPK pada modul Kontrak SPK,
              memuat banner tembusan otomatis ke Perlengkapan/Keuangan dan form input SPK.
--}}
{{--
  Partial Tab 2 Penerbitan Kontrak Kerja (`kontrak.partials.index-tab-spk`).

  Tujuan: memisahkan formulir penerbitan kontrak SPK beserta datalist rekanan dari tab daftar
          agar validasi dan prefill Alpine pada `kontrak.store` mudah dipelihara.
  Parameter:
    - `$canTabSpk` (bool) : izin `spk.create`.
    - `$paketSiapSpkList` (Collection<PaketPengadaan>) : daftar paket > Rp 50 juta siap kontrak.
    - `$vendors` (Collection<Vendor>) : saran nama penyedia tersimpan.
  Nilai kembali: Blok HTML Tab 2 di dalam lingkup `kontrakManager`.
  Contoh pemanggilan: `@include('kontrak.partials.index-tab-spk')`
--}}
    @if($canTabSpk)
    <div x-show="activeTab === 'spk'" class="space-y-6">

        {{-- Notice Banner: Tembusan Otomatis ke Perlengkapan & Keuangan --}}
        <div class="rounded-2xl p-4 bg-blue-50/70 border border-blue-200/80 text-blue-900">
            <div class="flex items-start gap-3">
                <div class="size-9 rounded-xl bg-[#0969da] text-white flex items-center justify-center shrink-0">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>
                <div class="text-xs leading-relaxed">
                    <h4 class="font-bold text-sm text-[#213153]">Pemberitahuan Otomatis</h4>
                    <p class="mt-0.5">
                        Setelah kontrak diterbitkan, salinan otomatis dikirim ke Unit Perlengkapan untuk pemeriksaan barang dan Bagian Keuangan untuk pembayaran.
                    </p>
                </div>
            </div>
        </div>

        {{-- Form Penerbitan Kontrak --}}
        <div class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80">
            <div class="border-b border-slate-100 pb-4 mb-6">
                <h2 class="text-base font-bold text-[#213153]">Terbitkan Dokumen Kontrak Kerja</h2>
            </div>

            <form action="{{ route('kontrak.store') }}" method="POST" enctype="multipart/form-data" @submit="onSubmitSpkForm($event)" class="space-y-6">
                @csrf
                <input type="hidden" name="from_tab_spk" value="1">

                <div
                    x-show="spkFileError"
                    x-cloak
                    role="alert"
                    class="p-3.5 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium"
                    x-text="spkFileError"
                ></div>

                <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                    {{-- Paket Pengadaan Siap SPK --}}
                    <div>
                        <label for="kode_paket" class="block text-xs font-bold text-slate-700 mb-1">
                            Pilih Paket Pengadaan Siap Kontrak <span class="text-rose-500">*</span>
                        </label>
                        {{-- memanggil onSelectSpkPaket(true) saat pilihan berubah agar nilai kontrak dan vendor otomatis terisi dari paket terkait. --}}
                        <select
                            id="kode_paket"
                            name="kode_paket"
                            x-model="spkSelectedPaket"
                            @change="onSelectSpkPaket(true)"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >
                            <option value="">-- Pilih Paket Pengadaan (&gt; Rp 50 Juta) --</option>
                            @foreach($paketSiapSpkList as $pkt)
                                <option value="{{ $pkt->nomor_paket }}" {{ old('kode_paket') == $pkt->nomor_paket ? 'selected' : '' }}>
                                    [{{ $pkt->kode_paket ?? $pkt->nomor_paket }}] {{ $pkt->nama_paket }} &bull; Perkiraan: Rp {{ number_format($pkt->nilai_hps, 0, ',', '.') }}
                                </option>
                            @endforeach
                        </select>
                    </div>

                    {{-- Rekanan Vendor (Inline Input & Dokumen Legalitas) --}}
                    <div class="space-y-4 rounded-xl p-4 bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center gap-2">
                            <span class="size-6 rounded-lg bg-blue-100 text-[#0969da] flex items-center justify-center font-bold text-xs">V</span>
                            <span class="text-xs font-bold text-slate-800">Rekanan &amp; Dokumen Legalitas</span>
                        </div>

                        <div>
                            <label for="modal_nama_vendor" class="block text-xs font-bold text-slate-700 mb-1">
                                Nama Rekanan / Vendor <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                id="modal_nama_vendor"
                                name="nama_vendor"
                                x-model="spkNamaVendor"
                                list="vendor-datalist"
                                required
                                placeholder="Ketik nama rekanan atau pilih dari saran tersimpan"
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            />
                            <datalist id="vendor-datalist">
                                @foreach($vendors as $v)
                                    <option value="{{ $v->nama_vendor }}">{{ $v->nama_vendor }}</option>
                                @endforeach
                            </datalist>
                        </div>

                        <div>
                            <label for="file_dokumen_legalitas" class="block text-xs font-bold text-slate-700 mb-1">
                                Unggah Legalitas Rekanan (PDF/Gambar)
                            </label>
                            <input
                                type="file"
                                id="file_dokumen_legalitas"
                                name="file_dokumen_legalitas"
                                accept=".pdf,image/*"
                                class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da]"
                            />
                            <p class="text-[11px] text-slate-400 mt-1">
                                Maksimal 10 MB.
                            </p>
                        </div>
                    </div>

                    {{-- Nomor Resmi Kontrak --}}
                    <div>
                        <label for="nomor_kontrak_spk" class="block text-xs font-bold text-slate-700 mb-1">
                            Nomor Kontrak Kerja <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="nomor_kontrak_spk"
                            name="nomor_kontrak_spk"
                            value="{{ old('nomor_kontrak_spk', 'SPK-PNJ/' . date('Ymd') . '/' . rand(100, 999)) }}"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                    </div>

                    {{-- Nilai Kontrak --}}
                    <div>
                        <label for="nilai_kontrak" class="block text-xs font-bold text-slate-700 mb-1">
                            Nilai Kontrak (Rupiah) <span class="text-rose-500">*</span>
                        </label>
                        <div class="relative">
                            <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center text-xs font-bold text-slate-400 pointer-events-none">Rp</span>
                            <input
                                type="number"
                                id="nilai_kontrak"
                                name="nilai_kontrak"
                                x-model="spkNilaiKontrak"
                                :max="spkHpsMax > 0 ? spkHpsMax : null"
                                value="{{ old('nilai_kontrak') }}"
                                step="0.01"
                                min="1"
                                required
                                placeholder="Contoh: 140000000"
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-xs font-mono font-bold text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            />
                        </div>
                        <p x-show="spkHpsMax > 0" x-cloak class="text-[11px] text-slate-400 mt-1">
                            Maksimal sesuai perkiraan harga: <span class="font-mono font-semibold text-slate-600" x-text="formatRupiah(spkHpsMax)"></span>.
                        </p>
                    </div>

                    {{-- Jenis Dokumen Kontrak --}}
                    <div>
                        <label for="tipe_dokumen" class="block text-xs font-bold text-slate-700 mb-1">
                            Jenis Dokumen Kontrak <span class="text-rose-500">*</span>
                        </label>
                        <select
                            id="tipe_dokumen"
                            name="tipe_dokumen"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >
                            <option value="spk" {{ old('tipe_dokumen', 'spk') === 'spk' ? 'selected' : '' }}>Kontrak Kerja (SPK)</option>
                            <option value="surat_pesanan" {{ old('tipe_dokumen') === 'surat_pesanan' ? 'selected' : '' }}>Surat Pesanan (E-Katalog)</option>
                            <option value="surat_kontrak" {{ old('tipe_dokumen') === 'surat_kontrak' ? 'selected' : '' }}>Surat Perjanjian Kontrak</option>
                        </select>
                    </div>

                    {{-- Sifat Kontrak --}}
                    <div>
                        <label for="sifat_kontrak" class="block text-xs font-bold text-slate-700 mb-1">
                            Sifat / Bentuk Pembayaran Kontrak
                        </label>
                        <select
                            id="sifat_kontrak"
                            name="sifat_kontrak"
                            x-model="spkSifatKontrak"
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >
                            <option value="lump_sum" {{ old('sifat_kontrak', 'lump_sum') === 'lump_sum' ? 'selected' : '' }}>Lump Sum (Sekali Selesai)</option>
                            <option value="harga_satuan" {{ old('sifat_kontrak') === 'harga_satuan' ? 'selected' : '' }}>Harga Satuan</option>
                            <option value="sekali_selesai" {{ old('sifat_kontrak') === 'sekali_selesai' ? 'selected' : '' }}>Sekali Selesai</option>
                            <option value="termin_bulanan" {{ old('sifat_kontrak') === 'termin_bulanan' ? 'selected' : '' }}>Termin Bulanan</option>
                            <option value="kontrak_tahunan" {{ old('sifat_kontrak') === 'kontrak_tahunan' ? 'selected' : '' }}>Kontrak Tahunan</option>
                        </select>
                        <p
                            x-show="spkSifatKontrak === 'termin_bulanan' || spkSifatKontrak === 'kontrak_tahunan'"
                            x-cloak
                            class="text-[11px] text-slate-500 mt-1"
                        >
                            Pengingat berkala dikirim setiap bulan hingga tanggal selesai pekerjaan.
                        </p>
                    </div>

                    {{-- Tanggal Pelaksanaan --}}
                    <div>
                        <label for="tanggal_mulai" class="block text-xs font-bold text-slate-700 mb-1">
                            Tanggal Mulai Pekerjaan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="tanggal_mulai"
                            name="tanggal_mulai"
                            value="{{ old('tanggal_mulai', date('Y-m-d')) }}"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                    </div>

                    <div>
                        <label for="tanggal_selesai" class="block text-xs font-bold text-slate-700 mb-1">
                            Tanggal Selesai Pekerjaan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="date"
                            id="tanggal_selesai"
                            name="tanggal_selesai"
                            value="{{ old('tanggal_selesai', date('Y-m-d', strtotime('+30 days'))) }}"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                    </div>

                    {{-- Jadwal Pengiriman Rekanan --}}
                    <div>
                        <label for="jadwal_pengiriman" class="block text-xs font-bold text-slate-700 mb-1">
                            Target Pengiriman Barang
                        </label>
                        <input
                            type="date"
                            id="jadwal_pengiriman"
                            name="jadwal_pengiriman"
                            value="{{ old('jadwal_pengiriman', date('Y-m-d', strtotime('+28 days'))) }}"
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                    </div>

                    {{-- Berkas Pindaian PDF --}}
                    <div
                        @dragover.prevent="isDraggingSpkFile = true"
                        @dragleave.prevent="isDraggingSpkFile = false"
                        @drop.prevent="onDropSpkFile($event)"
                    >
                        <label for="file_spk" class="block text-xs font-bold text-slate-700 mb-1">
                            Unggah Berkas Kontrak (PDF, Maks. 10 MB) <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="file"
                            id="file_spk"
                            name="file_spk"
                            :required="!spkFileError"
                            accept=".pdf,application/pdf"
                            @change="onChangeSpkFile($event)"
                            :class="(spkFileError || (!spkFileTouched && {{ $errors->has('file_spk') ? 'true' : 'false' }}))
                                ? 'border-rose-400 bg-rose-50/40'
                                : (isDraggingSpkFile ? 'border-[#0969da] bg-blue-50/40' : 'border-slate-200 bg-white')"
                            class="w-full h-11 rounded-xl border p-2 text-xs text-slate-800 transition file:mr-3 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                        />
                        @error('file_spk')
                            <p x-show="!spkFileTouched" class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                        @enderror
                        <p x-show="spkFileError" x-cloak class="text-[11px] text-rose-600 mt-1 font-medium" x-text="spkFileError"></p>
                    </div>

                    {{-- Penerima Pengingat Jadwal --}}
                    @php
                        $defaultReminderTargets = \App\Services\Notifikasi\ManageReminderScheduleService::DEFAULT_KONTRAK_TARGET_KEYS;
                        $selectedReminderTargets = old('reminder_targets_configured')
                            ? (array) old('reminder_targets', [])
                            : $defaultReminderTargets;
                    @endphp
                    <div class="md:col-span-2 rounded-xl p-4 bg-slate-50 border border-slate-200/80 space-y-3">
                        <input type="hidden" name="reminder_targets_configured" value="1">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800">Penerima Pengingat Jadwal</span>
                            <span class="text-[11px] text-slate-500">Pilih minimal satu penerima</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                            @foreach(\App\Services\Notifikasi\ManageReminderScheduleService::TARGET_OPTIONS as $targetKey => $targetMeta)
                                <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs text-slate-700 cursor-pointer hover:border-[#0969da]/50">
                                    <input
                                        type="checkbox"
                                        name="reminder_targets[]"
                                        value="{{ $targetKey }}"
                                        {{ in_array($targetKey, $selectedReminderTargets, true) ? 'checked' : '' }}
                                        class="rounded border-slate-300 text-[#0969da] focus:ring-[#0969da]/30"
                                    />
                                    <span class="font-medium">{{ $targetMeta['label'] }}</span>
                                </label>
                            @endforeach
                        </div>
                        @error('reminder_targets')
                            <p class="text-[11px] text-rose-600 font-medium">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Catatan / Ketentuan Khusus --}}
                    <div class="md:col-span-2">
                        <label for="catatan_spk" class="block text-xs font-bold text-slate-700 mb-1">
                            Catatan / Ketentuan Khusus Pekerjaan
                        </label>
                        <textarea
                            id="catatan_spk"
                            name="catatan_spk"
                            rows="3"
                            placeholder="Tuliskan spesifikasi jaminan garansi, ketentuan denda keterlambatan, atau instruksi serah terima khusus..."
                            class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        ></textarea>
                    </div>

                </div>

                <div class="flex items-center justify-end gap-3 pt-6 border-t border-slate-100">
                    <button
                        type="submit"
                        class="px-6 py-2.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-1.5"
                    >
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        Terbitkan Dokumen Kontrak
                    </button>
                </div>
            </form>
        </div>

    </div>
    @endif
