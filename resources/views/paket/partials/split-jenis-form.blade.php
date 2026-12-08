{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade formulir pemecahan (Split) berkas permohonan multi-baris berdasarkan
              jenis pengadaan yang dipakai bersama oleh halaman mandiri dan modal daftar paket.
--}}
{{--
  Partial Formulir Multi-Baris Pemecahan Jenis Pengadaan (`paket.partials.split-jenis-form`).

  Tujuan: menyatukan antarmuka input minimal 2 sub-berkas pecahan, kalkulasi pagu induk reaktif,
          serta pesan validasi per kolom agar halaman `/paket-pengadaan/split-jenis` dan modal di
          `/paket-pengadaan` konsisten tanpa duplikasi markup.
  Parameter:
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>) : daftar surat induk siap dipecah.
    - `$isModal` (bool, default false) : penanda apakah dirender di dalam dialog modal.
    - `$idPrefix` (string, default 'split') : prefiks atribut `id` elemen input agar unik di DOM.
  Nilai kembali: Blok HTML `<form>` terikat komponen Alpine `paketSplitJenis`.
  Contoh pemanggilan: `@include('paket.partials.split-jenis-form', ['isModal' => false, 'idPrefix' => 'page_split'])`
--}}
@php
    $isModal = $isModal ?? false;
    $idPrefix = $idPrefix ?? 'split';
    $splitConfig = [
        'permohonanList' => collect($permohonanDisetujui)->map(fn ($p) => [
            'nomor_surat' => $p->nomor_surat,
            'judul' => $p->perihal ?? $p->judul_pengadaan ?? 'Usulan Pengadaan',
            'pagu' => (float) ($p->estimasi_total_pagu ?? $p->anggaran_diajukan ?? 0),
        ])->values()->all(),
        'selectedIndukNomor' => (string) old('nomor_surat_induk', ''),
        'alasanPemecahan' => (string) old('alasan_pemecahan', ''),
        'oldItems' => is_array(old('items')) ? array_values(old('items')) : [],
    ];
@endphp

<div x-data="paketSplitJenis" data-config="{{ json_encode($splitConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">
    <form action="{{ route('paket.split-jenis') }}" method="POST" class="space-y-5">
        @csrf
        @if($isModal)
            <input type="hidden" name="from_modal_split_jenis" value="1">
            @if((old('from_modal_split_jenis') || $errors->hasAny(['nomor_surat_induk', 'estimasi_total_pagu', 'alasan_pemecahan', 'items'])) && $errors->any())
                <div role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium space-y-1">
                    @foreach($errors->all() as $splitModalErr)
                        <p>{{ $splitModalErr }}</p>
                    @endforeach
                </div>
            @endif
        @endif

        {{-- 1. Pilih Surat Permohonan Induk --}}
        <div>
            <label for="{{ $idPrefix }}_nomor_surat_induk" class="block text-xs font-bold text-slate-700 mb-1">
                Surat Permohonan Induk Disetujui <span class="text-rose-500">*</span>
            </label>
            <select
                id="{{ $idPrefix }}_nomor_surat_induk"
                name="nomor_surat_induk"
                x-model="selectedIndukNomor"
                @change="onSelectInduk()"
                required
                class="w-full h-11 rounded-xl border {{ $errors->has('nomor_surat_induk') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
            >
                <option value="">-- Pilih Berkas Permohonan Induk --</option>
                @foreach($permohonanDisetujui as $p)
                    <option value="{{ $p->nomor_surat }}">
                        [{{ $p->nomor_surat }}] {{ $p->perihal ?? $p->judul_pengadaan }} (Pagu: Rp {{ number_format($p->estimasi_total_pagu ?? $p->anggaran_diajukan, 0, ',', '.') }})
                    </option>
                @endforeach
            </select>
            @error('nomor_surat_induk')
                <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>

        {{-- 2. Ringkasan Kalkulasi Pagu Induk vs Akumulasi Sub-Paket --}}
        <div
            x-show="selectedIndukNomor !== ''"
            x-cloak
            class="p-3.5 rounded-xl border text-xs transition-colors"
            :class="isExceeding ? 'bg-rose-50 border-rose-200 text-rose-900' : 'bg-slate-50 border-slate-200 text-slate-700'"
        >
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div>
                    <span class="text-slate-500">Pagu Induk:</span>
                    <strong class="font-mono ml-1" x-text="formatRupiah(parentTotalPagu)">Rp 0</strong>
                </div>
                <div>
                    <span class="text-slate-500">Total Alokasi Pecahan:</span>
                    <strong class="font-mono ml-1" :class="isExceeding ? 'text-rose-700' : 'text-[#0969da]'" x-text="formatRupiah(totalAllocated)">Rp 0</strong>
                </div>
                <div>
                    <span x-text="isExceeding ? 'Kelebihan Alokasi:' : 'Sisa Pagu Induk:'" class="text-slate-500"></span>
                    <strong class="font-mono ml-1" :class="isExceeding ? 'text-rose-700' : 'text-emerald-700'" x-text="formatRupiah(Math.abs(remainingPagu))">Rp 0</strong>
                </div>
            </div>
            <p x-show="isExceeding" class="mt-1.5 text-[11px] font-bold text-rose-700">
                Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.
            </p>
            <p x-show="hasRemainingPagu" class="mt-1.5 text-[11px] font-bold text-amber-800">
                Bagi habis seluruh pagu berkas induk ke sub-paket (sisa pagu harus Rp 0).
            </p>
        </div>

        @if(! $isModal)
            @error('estimasi_total_pagu')
                <div role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-semibold">
                    {{ $message }}
                </div>
            @enderror
        @endif

        {{-- 3. Daftar Baris Sub-Paket Pecahan (Minimal 2) --}}
        <div class="space-y-3">
            <div class="flex items-center justify-between">
                <span class="text-xs font-bold text-[#213153]">Rincian Sub-Paket Pecahan (Minimal 2)</span>
                <button
                    type="button"
                    @click="addRow()"
                    class="px-3 py-1.5 rounded-lg border border-blue-200 bg-blue-50 text-[11px] font-bold text-[#0969da] hover:bg-blue-100 transition inline-flex items-center gap-1"
                >
                    <span>+ Tambah Sub-Paket</span>
                </button>
            </div>

            <template x-for="(row, idx) in subBerkas" :key="idx">
                <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 space-y-3">
                    <div class="flex items-center justify-between">
                        <span class="text-xs font-bold text-[#213153]" x-text="`Sub-Paket #${idx + 1}`"></span>
                        <button
                            type="button"
                            x-show="subBerkas.length > 2"
                            @click="removeRow(idx)"
                            class="text-[11px] font-semibold text-rose-600 hover:underline"
                        >
                            Hapus Baris
                        </button>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                Nomor Surat Pecahan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                :name="`items[${idx}][nomor_surat_pecahan]`"
                                x-model="row.nomor_surat_pecahan"
                                :required="!isExceeding"
                                placeholder="Contoh: 015/PL4.TIK/2026.PBJ.1"
                                class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                Jenis Pengadaan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                :name="`items[${idx}][jenis_pengadaan_split]`"
                                x-model="row.jenis_pengadaan_split"
                                :required="!isExceeding"
                                class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                                <option value="barang">Barang</option>
                                <option value="jasa_lainnya">Jasa Lainnya</option>
                                <option value="pekerjaan_konstruksi">Pekerjaan Konstruksi</option>
                                <option value="jasa_konsultansi">Jasa Konsultansi</option>
                            </select>
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                Judul Sub-Paket Pengadaan <span class="text-rose-500">*</span>
                            </label>
                            <input
                                type="text"
                                :name="`items[${idx}][judul_pengadaan]`"
                                x-model="row.judul_pengadaan"
                                :required="!isExceeding"
                                placeholder="Contoh: Pengadaan Hardware Server"
                                class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                        </div>

                        <div>
                            <label class="block text-[11px] font-bold text-slate-700 mb-1">
                                Nominal Alokasi Pagu (Rupiah) <span class="text-rose-500">*</span>
                            </label>
                            <x-rupiah-input
                                bind-name="'items[' + idx + '][estimasi_pagu_pecahan]'"
                                model="row.estimasi_pagu_pecahan"
                                min="1"
                                bind-required="!isExceeding"
                                placeholder="Contoh: 80.000.000"
                                prefix-class="left-3 text-xs"
                                input-class="w-full h-10 rounded-xl border border-slate-200 bg-white pl-9 pr-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            />
                        </div>
                    </div>
                </div>
            </template>
        </div>

        {{-- 4. Alasan Pemecahan --}}
        <div>
            <label for="{{ $idPrefix }}_alasan_pemecahan" class="block text-xs font-bold text-slate-700 mb-1">
                Alasan Pemecahan Jenis Pengadaan <span class="text-rose-500">*</span>
            </label>
            <textarea
                id="{{ $idPrefix }}_alasan_pemecahan"
                name="alasan_pemecahan"
                x-model="alasanPemecahan"
                rows="3"
                :required="!isExceeding"
                placeholder="Jelaskan kebutuhan pemisahan berdasarkan jenis pengadaan (misal: pemisahan pengadaan perangkat keras dan jasa instalasi jaringan)..."
                class="w-full rounded-xl border {{ $errors->has('alasan_pemecahan') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
            ></textarea>
            @error('alasan_pemecahan')
                <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
            @enderror
        </div>

        {{-- 5. Tombol Aksi --}}
        <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-100">
            @if($isModal)
                <button
                    type="button"
                    @click="$dispatch('close-modal', 'modal-split-jenis')"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition"
                >
                    Batal
                </button>
            @else
                <a
                    href="{{ route('paket.index') }}"
                    class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition"
                >
                    Batal
                </a>
            @endif
            <button
                type="submit"
                class="px-5 py-2.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition"
            >
                Eksekusi Split Jenis
            </button>
        </div>
    </form>
</div>
