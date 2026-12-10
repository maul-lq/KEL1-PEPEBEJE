{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Panel 1 Pengajuan Berkas Tagihan Pembayaran & Memo Internal
              oleh Unit Pengadaan (PPBJ) lengkap dengan pratinjau BAST, foto barang, dan kwitansi.
--}}
{{--
  Partial Panel Pengajuan Berkas Tagihan Pembayaran (`pembayaran.partials.index-pengajuan-panel`).

  Tujuan: membungkus penyusunan JSON `bastMap` untuk `pembayaranPengajuan` serta formulir
          pengajuan tagihan termin ke Wadir II dan PPK agar terpisah dari proses persetujuan memo.
  Parameter:
    - `$bastSiapBayar` (Collection<PenerimaanBarang>) : paket dengan BAST selesai siap ditagih.
  Nilai kembali: Blok HTML Panel 1 pengajuan pembayaran bila pengguna memiliki izin `pembayaran.pengajuan`.
  Contoh pemanggilan: `@include('pembayaran.partials.index-pengajuan-panel')`
--}}
    @if(Auth::user()->hasPermission('pembayaran.pengajuan'))
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="border-b border-slate-100 pb-4 mb-5">
            <h2 class="text-base font-bold text-[#213153] flex items-center gap-2">
                <span>1. Pengajuan Berkas Tagihan Pembayaran &amp; Memo Internal</span>
                <span class="text-xs font-normal text-slate-400 font-mono">(Unit Pengadaan)</span>
            </h2>
        </div>

        @if($bastSiapBayar->isEmpty())
            <div class="text-center py-8 text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                Belum ada paket barang diterima yang siap diajukan pembayaran saat ini.
            </div>
        @else
            @php
                // menyusun ringkasan BAST, sisa plafon termin, dan kwitansi ke JSON agar Alpine langsung mengisi sisa tagihan dan pratinjau dokumen.
                $bastJsonData = $bastSiapBayar->mapWithKeys(function($b) {
                    $pkt = $b->paket;
                    $vendorName = $pkt?->vendor?->nama_vendor ?? ($pkt?->kontrakSpk?->vendor?->nama_vendor ?? '-');
                    $batasTotal = (float) ($b->getAttribute('batas_total_paket') ?? ($pkt?->kontrakSpk?->nilai_kontrak ?: ($pkt?->nominal_harga_akhir ?: ($pkt?->nilai_hps ?: 0))));
                    $sudahDiajukan = (float) ($b->getAttribute('sudah_diajukan_nominal') ?? 0);
                    $sisaBatas = (float) ($b->getAttribute('sisa_batas_nominal') ?? max(0.0, round($batasTotal - $sudahDiajukan, 2)));
                    $nextTermin = (int) ($b->getAttribute('tahap_termin_berikutnya') ?? 1);
                    return [$b->nomor_paket => [
                        'nomor_bast' => $b->nomor_bast,
                        'tanggal_penerimaan' => $b->tanggal_penerimaan ? \Carbon\Carbon::parse($b->tanggal_penerimaan)->format('d/m/Y') : '-',
                        'file_bast_signed' => $b->file_bast_signed ? asset('storage/' . $b->file_bast_signed) : null,
                        'foto_dokumentasi' => $b->fotoDokumentasi->map(fn($f) => asset('storage/' . $f->foto_dokumentasi))->all(),
                        'nominal' => $sisaBatas,
                        'batas_total' => $batasTotal,
                        'sudah_diajukan' => $sudahDiajukan,
                        'next_termin' => $nextTermin,
                        'nomor_kwitansi' => $pkt?->nomor_kwitansi_belanja ?: '',
                        'file_kwitansi' => $pkt?->file_kwitansi_belanja ? asset('storage/' . $pkt->file_kwitansi_belanja) : null,
                        'vendor_nama' => $vendorName,
                    ]];
                })->all();

                $pembayaranPengajuanConfig = [
                    'selectedPaket' => old('nomor_paket', request('nomor_paket', '')),
                    'bastMap' => (object) $bastJsonData,
                    'nominal' => old('nominal_pengajuan', ''),
                    'tahapTermin' => old('tahap_termin', '1'),
                    'nomorKwitansi' => old('nomor_kwitansi', ''),
                ];
            @endphp

            <div x-data="pembayaranPengajuan" data-config="{{ json_encode($pembayaranPengajuanConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
                <form action="{{ route('pembayaran.pengajuan') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                        <div>
                            <label for="nomor_paket_fe" class="block text-xs font-bold text-slate-700 mb-1">Pilih Paket Pengadaan (Barang Diterima) <span class="text-rose-500">*</span></label>
                            <select id="nomor_paket_fe" name="nomor_paket" x-model="selectedPaket" @change="onPaketChange()" required class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                                <option value="">-- Pilih Paket Hasil Penerimaan Barang --</option>
                                @foreach($bastSiapBayar as $b)
                                    @php
                                        $sisaOpt = (float) ($b->getAttribute('sisa_batas_nominal') ?? ($b->paket?->kontrakSpk?->nilai_kontrak ?: ($b->paket?->nominal_harga_akhir ?: ($b->paket?->nilai_hps ?: 0))));
                                        $sudahOpt = (float) ($b->getAttribute('sudah_diajukan_nominal') ?? 0);
                                        $terminOpt = (int) ($b->getAttribute('tahap_termin_berikutnya') ?? 1);
                                    @endphp
                                    <option value="{{ $b->nomor_paket }}">
                                        [{{ $b->nomor_bast }}] {{ $b->paket?->nama_paket ?? $b->nomor_paket }} &bull; {{ $sudahOpt > 0 ? 'Sisa Termin ' . $terminOpt . ': ' : '' }}Rp {{ number_format($sisaOpt, 0, ',', '.') }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="nomor_pembayaran_fe" class="block text-xs font-bold text-slate-700 mb-1">Nomor Perintah Bayar <span class="text-rose-500">*</span></label>
                            <input type="text" id="nomor_pembayaran_fe" name="nomor_pembayaran" value="{{ old('nomor_pembayaran', 'SPP/PNJ/' . date('Y') . '/' . rand(100, 999)) }}" required class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                        </div>
                    </div>

                    {{-- Pratinjau Dokumen BAST & Dokumentasi Barang dari Perlengkapan (BPMN N51 & N52) --}}
                    <div x-show="selectedPaket && bastMap[selectedPaket]" x-cloak class="p-4 rounded-xl border border-emerald-200 bg-emerald-50/50 space-y-2.5">
                        <div class="flex items-center justify-between text-xs font-bold text-emerald-950">
                            <span class="flex items-center gap-1.5">
                                <svg class="size-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <span>Penerimaan Barang Terverifikasi</span>
                            </span>
                            <template x-if="hasExistingBast">
                                <a :href="existingBastUrl" target="_blank" class="text-[#0969da] hover:underline font-bold inline-flex items-center gap-1">
                                    <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    <span>Lihat Bukti Serah Terima &rarr;</span>
                                </a>
                            </template>
                        </div>
                        <div class="text-[11px] text-emerald-900 grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <div>No. Serah Terima: <span class="font-mono font-bold" x-text="bastMap[selectedPaket]?.nomor_bast"></span></div>
                            <div>Tanggal Terima: <span class="font-medium" x-text="bastMap[selectedPaket]?.tanggal_penerimaan"></span></div>
                            <div>Penyedia: <span class="font-bold" x-text="bastMap[selectedPaket]?.vendor_nama"></span></div>
                        </div>
                        <template x-if="fotoList.length > 0">
                            <div class="pt-2 border-t border-emerald-100">
                                <span class="text-[10px] font-bold text-emerald-900 block mb-1">Dokumentasi Foto Fisik Barang (Unit Perlengkapan):</span>
                                <div class="flex items-center gap-2 flex-wrap">
                                    <template x-for="(foto, idx) in fotoList" :key="idx">
                                        <a :href="foto" target="_blank" class="size-10 rounded-lg border border-emerald-200 overflow-hidden hover:opacity-80 transition inline-block shadow-xs">
                                            <img :src="foto" alt="Dokumentasi Barang" class="size-full object-cover">
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </template>
                        <template x-if="hasExistingKwitansi">
                            <div class="pt-2 border-t border-emerald-100 text-[11px] text-emerald-900 flex items-center justify-between">
                                <span>Kwitansi Belanja Langsung Tersimpan: <strong class="font-mono" x-text="bastMap[selectedPaket]?.nomor_kwitansi"></strong></span>
                                <a :href="existingKwitansiUrl" target="_blank" class="text-[#0969da] hover:underline font-bold inline-flex items-center gap-1">
                                    <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                                    <span>Lihat File Kwitansi Belanja</span>
                                </a>
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="tahap_termin_fe" class="block text-xs font-bold text-slate-700 mb-1">Tahap Pembayaran / Termin <span class="text-rose-500">*</span></label>
                            <input type="number" id="tahap_termin_fe" name="tahap_termin" x-model="tahapTermin" min="1" max="12" required class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                        </div>

                        <div>
                            <label for="nominal_pengajuan_fe" class="block text-xs font-bold text-slate-700 mb-1">Nominal Tagihan (Rp) <span class="text-rose-500">*</span></label>
                            <x-rupiah-input
                                id="nominal_pengajuan_fe"
                                name="nominal_pengajuan"
                                model="nominal"
                                min="1"
                                bind-max="maxNominal > 0 ? maxNominal : null"
                                required
                                placeholder="Contoh: 150.000.000"
                                prefix-class="left-3 text-xs"
                                input-class="w-full h-11 rounded-xl border border-slate-200 bg-white pl-9 pr-3 text-xs font-mono font-bold text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            />
                            <p x-show="maxNominal > 0" x-cloak class="text-[11px] text-slate-500 mt-1">
                                Maksimal sisa tagihan: <span class="font-mono font-semibold text-slate-700" x-text="'Rp ' + Number(maxNominal).toLocaleString('id-ID')"></span>
                                <template x-if="sudahDiajukan > 0">
                                    <span> (sudah diajukan Rp <span class="font-mono" x-text="Number(sudahDiajukan).toLocaleString('id-ID')"></span>)</span>
                                </template>
                            </p>
                        </div>

                        <div>
                            <label for="jatuh_tempo_fe" class="block text-xs font-bold text-slate-700 mb-1">Batas Jatuh Tempo Termin <span class="text-rose-500">*</span></label>
                            <input type="date" id="jatuh_tempo_fe" name="jatuh_tempo" value="{{ date('Y-m-d', strtotime('+30 days')) }}" required class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                        </div>
                    </div>

                    {{-- Kelengkapan Berkas Tagihan Resmi (Kwitansi & Invoice) --}}
                    <div class="rounded-xl border border-blue-100 bg-blue-50/40 p-4 space-y-4">
                        <div>
                            <h4 class="text-xs font-bold text-[#213153] uppercase tracking-wider flex items-center gap-1.5">
                                <svg class="size-4 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                Informasi Dokumen Pembayaran (Kwitansi &amp; Invoice Tagihan Rekanan)
                            </h4>
                        </div>
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div>
                                <label for="nomor_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">Nomor Kwitansi Pembayaran <span class="text-rose-500">*</span></label>
                                <input type="text" id="nomor_kwitansi" name="nomor_kwitansi" x-model="nomorKwitansi" required placeholder="Contoh: KWT/2026/001" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs font-mono text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20" />
                            </div>
                            <div>
                                <label for="file_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">
                                    Berkas Kwitansi (PDF/Gambar) <span x-show="!hasExistingKwitansi" class="text-rose-500">*</span>
                                    <span x-show="hasExistingKwitansi" class="text-emerald-600 font-normal text-[11px] ml-1">
                                        (Tersimpan dari belanja langsung)
                                        <a x-show="existingKwitansiUrl" :href="existingKwitansiUrl" target="_blank" class="text-[#0969da] hover:underline ml-0.5">Lihat</a>
                                    </span>
                                </label>
                                <input type="file" id="file_kwitansi" name="file_kwitansi" accept=".pdf,image/*" :required="!hasExistingKwitansi" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da]" />
                            </div>
                            <div>
                                <label for="nomor_invoice" class="block text-xs font-bold text-slate-700 mb-1">Nomor Invoice Tagihan Rekanan <span class="text-rose-500">*</span></label>
                                <input type="text" id="nomor_invoice" name="nomor_invoice" value="{{ old('nomor_invoice') }}" required placeholder="Contoh: INV/REKANAN/2026/001" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs font-mono text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20" />
                            </div>
                            <div>
                                <label for="file_invoice" class="block text-xs font-bold text-slate-700 mb-1">Unggah Berkas Invoice Tagihan (PDF/Gambar) <span class="text-rose-500">*</span></label>
                                <input type="file" id="file_invoice" name="file_invoice" accept=".pdf,image/*" required class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da]" />
                            </div>
                        </div>
                    </div>

                    <div>
                        <label class="block text-xs font-bold text-slate-700 mb-1">Dokumen Penunjang Pembayaran (Opsional — PDF/Gambar)</label>
                        <input type="file" name="file_dokumen_penunjang" accept=".pdf,image/*" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da]">
                        <p class="text-[11px] text-slate-500 mt-1">Opsional (faktur pajak atau lampiran pendukung).</p>
                    </div>

                    <div class="flex items-center justify-end pt-3 border-t border-slate-100">
                        <button type="submit" class="px-5 py-2.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-1.5">
                            <span>Kirim Dokumen Pembayaran ke Wadir II &amp; PPK &rarr;</span>
                        </button>
                    </div>
                </form>
            </div>
        @endif
    </div>
    @endif
