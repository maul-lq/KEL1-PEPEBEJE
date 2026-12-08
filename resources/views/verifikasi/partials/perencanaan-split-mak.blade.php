{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade formulir pemecahan (Split) surat permohonan berdasarkan pos rekening MAK pada halaman Perencanaan.
--}}
@if(Auth::user()?->hasPermission('permohonan.split_mak'))
<div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6"
     x-data="splitMakManager"
     data-config="{{ json_encode(['permohonanList' => $permohonanAntrean, 'makList' => $makList], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}">

    <div class="pb-4 border-b border-slate-100 flex flex-col md:flex-row md:items-center justify-between gap-2">
        <div>
            <h2 class="text-lg font-bold text-[#213153]">Pecah Pos Anggaran</h2>
            <p class="text-xs text-slate-500 mt-0.5">
                Bagi satu usulan ke beberapa pos anggaran berbeda.
            </p>
        </div>

        <button type="button"
                @click="addRow()"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-bold text-[#213153] hover:bg-slate-50 transition-colors cursor-pointer self-start md:self-auto">
            <svg class="size-3.5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
            <span>+ Tambah Baris Pecahan</span>
        </button>
    </div>

    <form action="{{ route('verifikasi.perencanaan.split') }}" method="POST" class="space-y-5">
        @csrf

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Pilih Surat Usulan Induk yang Akan Dipecah <span class="text-rose-500">*</span></label>
                <select name="nomor_surat_induk"
                        x-model="selectedIndukNomor"
                        @change="onSelectInduk()"
                        required
                        class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    <option value="">-- Pilih Surat Permohonan Induk --</option>
                    @foreach($permohonanAntrean as $p)
                        <option value="{{ $p->nomor_surat }}">
                            [{{ $p->nomor_surat }}] {{ $p->perihal ?? $p->judul_pengadaan }} (Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Alasan Pemecahan Anggaran <span class="text-rose-500">*</span></label>
                <input type="text"
                       name="alasan_pemecahan"
                       required
                       placeholder="Contoh: Pemisahan belanja modal peralatan lab dan belanja bahan habis pakai..."
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 p-4 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
            <div>
                <span class="text-slate-400 block font-medium">Pagu Usulan Induk:</span>
                <span class="font-extrabold text-[#213153] text-sm font-mono"
                      x-text="'Rp ' + Number(parentTotalPagu).toLocaleString('id-ID')"></span>
            </div>
            <div>
                <span class="text-slate-400 block font-medium">Total Teralokasi Pecahan:</span>
                <span class="font-extrabold text-sm font-mono"
                      :class="isExceeding ? 'text-rose-600' : 'text-[#0969da]'"
                      x-text="'Rp ' + Number(totalAllocated).toLocaleString('id-ID')"></span>
            </div>
            <div>
                <span class="text-slate-400 block font-medium">Sisa Pagu Usulan Induk:</span>
                <span class="font-extrabold text-sm font-mono"
                      :class="remainingPagu < 0 ? 'text-rose-600' : 'text-emerald-700'"
                      x-text="'Rp ' + Number(remainingPagu).toLocaleString('id-ID')"></span>
            </div>
        </div>

        <template x-if="isExceeding">
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-xs text-rose-800 flex items-center gap-2">
                <svg class="size-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                <span><strong>Pagu Melebihi Batas:</strong> Total pagu pecahan tidak boleh melebihi pagu usulan induk. Sesuaikan kembali rincian pecahan.</span>
            </div>
        </template>

        <template x-if="selectedIndukNomor && !isExceeding && remainingPagu > 0">
            <div class="p-3 rounded-xl bg-amber-50 border border-amber-200 text-xs text-amber-900 flex items-center gap-2">
                <svg class="size-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span><strong>Masih Ada Sisa Pagu:</strong> Bagi habis seluruh pagu usulan induk (sisa harus Rp 0) agar berkas pecahan dapat diproses.</span>
            </div>
        </template>

        <div class="space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700">Rincian Berkas Usulan Pecahan (Minimal 2 Baris)</h3>

            <div class="space-y-3">
                <template x-for="(row, idx) in subBerkas" :key="idx">
                    <div class="p-4 rounded-xl border border-slate-200 bg-white grid grid-cols-1 md:grid-cols-12 gap-3 items-end">

                        <div class="md:col-span-3 space-y-1">
                            <label class="text-[11px] font-bold text-slate-600">Nomor Surat Pecahan</label>
                            <input type="text"
                                   :name="'items[' + idx + '][nomor_surat_pecahan]'"
                                   x-model="row.nomor_surat_pecahan"
                                   required
                                   placeholder="Nomor surat pecahan..."
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                        </div>

                        <div class="md:col-span-4 space-y-1">
                            <label class="text-[11px] font-bold text-slate-600">Judul / Item Kegiatan Pecahan</label>
                            <input type="text"
                                   :name="'items[' + idx + '][judul_pengadaan]'"
                                   x-model="row.judul_pengadaan"
                                   required
                                   placeholder="Perihal pecahan..."
                                   class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                        </div>

                        <div class="md:col-span-3 space-y-1">
                            <label class="text-[11px] font-bold text-slate-600">Alokasikan ke Pos Anggaran</label>
                            <select :name="'items[' + idx + '][kode_mak]'"
                                    x-model="row.kode_mak"
                                    required
                                    class="w-full rounded-lg border border-slate-200 bg-slate-50/50 px-3 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none">
                                <option value="">-- Pilih Pos Anggaran --</option>
                                <template x-for="mak in makList" :key="mak.kode_mak">
                                    <option :value="mak.kode_mak"
                                            :disabled="mak.is_locked"
                                            x-text="'[' + mak.kode_mak + '] ' + mak.uraian_mak + ' (Sisa: Rp ' + Number(mak.sisa_pagu_mak).toLocaleString('id-ID') + ')'"></option>
                                </template>
                            </select>
                        </div>

                        <div class="md:col-span-2 space-y-1 flex items-center gap-2">
                            <div class="flex-1 space-y-1">
                                <label class="text-[11px] font-bold text-slate-600">Estimasi Pagu (Rp)</label>
                                <x-rupiah-input
                                    bind-name="'items[' + idx + '][estimasi_pagu_pecahan]'"
                                    model="row.estimasi_pagu_pecahan"
                                    min="1"
                                    required
                                    placeholder="Contoh: 80.000.000"
                                    prefix-class="left-2.5 text-xs"
                                    input-class="w-full rounded-lg border border-slate-200 bg-slate-50/50 pl-8 pr-2.5 py-1.5 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none"
                                />
                            </div>

                            <button type="button"
                                    @click="removeRow(idx)"
                                    :disabled="subBerkas.length <= 2"
                                    title="Hapus baris pecahan"
                                    class="size-8 rounded-lg border border-slate-200 flex items-center justify-center text-slate-400 hover:text-rose-600 hover:border-rose-200 disabled:opacity-30 disabled:cursor-not-allowed mt-5 transition-colors">
                                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                            </button>
                        </div>

                    </div>
                </template>
            </div>
        </div>

        <div class="flex justify-end pt-3 border-t border-slate-100">
            <button type="submit"
                    :disabled="!isValid"
                    class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-7 py-2.5 text-xs font-bold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 disabled:opacity-40 disabled:cursor-not-allowed transition-all cursor-pointer">
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7h12m0 0l-4-4m4 4l-4 4m0 6H4m0 0l4 4m-4-4l4-4"/></svg>
                <span>Proses Pemecahan (Split) Berkas Permohonan</span>
            </button>
        </div>
    </form>

</div>
@endif
