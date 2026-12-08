{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade katalog master rekening MAK DIPA, kontrol kunci/buka MAK, serta modal tambah pos anggaran baru.
--}}
<!-- SECTION 3: KATALOG MASTER REKENING MAK DIPA & MODAL TAMBAH MAK -->
<div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-slate-100">
        <div>
            <h2 class="text-lg font-bold text-[#213153]">Daftar Pos Anggaran</h2>
        </div>

        @if(Auth::user()?->hasPermission('anggaran.mak_manage'))
            <button type="button"
                    @click="$dispatch('open-modal', 'modal-tambah-mak')"
                    class="inline-flex items-center gap-2 rounded-xl bg-[#0969da] px-4 py-2 text-xs font-bold text-white shadow-xs hover:bg-blue-700 transition-all cursor-pointer self-start sm:self-auto">
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                <span>+ Tambah Pos Anggaran</span>
            </button>
        @endif
    </div>

    <div class="overflow-x-auto rounded-xl border border-slate-100">
        <table class="w-full text-left text-xs">
            <thead class="bg-slate-50/80 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                <tr>
                    <th class="px-4 py-3">Kode Pos</th>
                    <th class="px-4 py-3">Uraian Kegiatan</th>
                    <th class="px-4 py-3">Sumber Dana</th>
                    <th class="px-4 py-3 text-center">Tahun</th>
                    <th class="px-4 py-3 text-right">Pagu Awal</th>
                    <th class="px-4 py-3 text-right">Sisa Pagu Bebas</th>
                    <th class="px-4 py-3 text-center">Status Akun</th>
                    <th class="px-4 py-3 text-center">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100">
                @foreach($makList as $mak)
                    <tr class="hover:bg-slate-50/50 transition-colors">
                        <td class="px-4 py-3 font-mono font-bold text-[#0969da]">{{ $mak->kode_mak }}</td>
                        <td class="px-4 py-3 font-semibold text-slate-800">{{ $mak->uraian_mak }}</td>
                        <td class="px-4 py-3">
                            <span class="rounded-full bg-slate-100 px-2.5 py-0.5 text-[11px] font-bold text-slate-700">
                                {{ $mak->sumber_dana }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-center font-mono text-slate-600">{{ $mak->tahun_anggaran }}</td>
                        <td class="px-4 py-3 text-right font-mono text-slate-600">
                            Rp {{ number_format($mak->pagu_anggaran, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700">
                            Rp {{ number_format($mak->sisa_pagu_mak, 0, ',', '.') }}
                        </td>
                        <td class="px-4 py-3 text-center">
                            @if($mak->is_locked)
                                <span class="rounded-full bg-rose-100 px-2.5 py-0.5 text-[10px] font-bold text-rose-800">Terkunci</span>
                            @else
                                <span class="rounded-full bg-emerald-100 px-2.5 py-0.5 text-[10px] font-bold text-emerald-800">Terbuka</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center whitespace-nowrap">
                            @if(Auth::user()?->hasPermission('anggaran.mak_lock'))
                                @if($mak->is_locked)
                                    <form action="{{ route('verifikasi.perencanaan.mak.unlock', $mak->kode_mak) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit"
                                                title="Buka Kunci Pos Anggaran"
                                                class="inline-flex items-center gap-1 rounded-lg border border-emerald-300 bg-emerald-50 px-2.5 py-1 text-[11px] font-bold text-emerald-700 hover:bg-emerald-100 hover:border-emerald-400 transition-colors cursor-pointer">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 11V7a4 4 0 118 0m-4 8v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2z"/></svg>
                                            <span>Buka Kunci</span>
                                        </button>
                                    </form>
                                @else
                                    <form action="{{ route('verifikasi.perencanaan.mak.lock', $mak->kode_mak) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit"
                                                title="Kunci Pos Anggaran"
                                                class="inline-flex items-center gap-1 rounded-lg border border-rose-300 bg-rose-50 px-2.5 py-1 text-[11px] font-bold text-rose-700 hover:bg-rose-100 hover:border-rose-400 transition-colors cursor-pointer">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 15v2m-6 4h12a2 2 0 002-2v-6a2 2 0 00-2-2H6a2 2 0 00-2 2v6a2 2 0 002 2zm10-10V7a4 4 0 00-8 0v4h8z"/></svg>
                                            <span>Kunci</span>
                                        </button>
                                    </form>
                                @endif
                            @else
                                <span class="text-slate-400">-</span>
                            @endif
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>

<!-- MODAL TAMBAH REKENING MAK DIPA BARU -->
@if(Auth::user()?->hasPermission('anggaran.mak_manage'))
<x-modal id="modal-tambah-mak"
         title="Tambah Pos Anggaran"
         subtitle="Pendaftaran pos anggaran baru Kampus PNJ"
         maxWidth="2xl"
         :show="old('from_tambah_mak_modal') === '1' || $errors->hasAny(['kode_mak', 'uraian_mak', 'pagu_anggaran', 'sumber_dana', 'tahun_anggaran', 'catatan_mak'])">
    <form action="{{ route('verifikasi.perencanaan.mak.store') }}" method="POST" class="space-y-4">
        @csrf
        <input type="hidden" name="from_tambah_mak_modal" value="1">

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Kode Pos Anggaran <span class="text-rose-500">*</span></label>
                <input type="text"
                       name="kode_mak"
                       value="{{ old('from_tambah_mak_modal') === '1' ? old('kode_mak') : '' }}"
                       required
                       placeholder="Contoh: MAK-TIK-2026-004 atau 023.17.WA.521211"
                       class="w-full rounded-xl border {{ $errors->has('kode_mak') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                @error('kode_mak')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Sumber Dana <span class="text-rose-500">*</span></label>
                <select name="sumber_dana"
                        required
                        class="w-full rounded-xl border {{ $errors->has('sumber_dana') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                    <option value="BOPTN" {{ old('sumber_dana') === 'BOPTN' ? 'selected' : '' }}>Dana BOPTN</option>
                    <option value="PNBP" {{ old('sumber_dana') === 'PNBP' ? 'selected' : '' }}>Dana Mandiri Kampus (PNBP)</option>
                    <option value="Rupiah Murni" {{ old('sumber_dana') === 'Rupiah Murni' ? 'selected' : '' }}>Rupiah Murni (APBN)</option>
                    <option value="Hibah / Kerjasama" {{ old('sumber_dana') === 'Hibah / Kerjasama' ? 'selected' : '' }}>Hibah / Kerjasama</option>
                </select>
                @error('sumber_dana')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1 md:col-span-2">
                <label class="text-xs font-bold text-slate-700">Uraian Kegiatan <span class="text-rose-500">*</span></label>
                <input type="text"
                       name="uraian_mak"
                       value="{{ old('uraian_mak') }}"
                       required
                       placeholder="Contoh: Belanja Bahan Penunjang Laboratorium Komputer dan Cloud AI"
                       class="w-full rounded-xl border {{ $errors->has('uraian_mak') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                @error('uraian_mak')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Tahun Anggaran <span class="text-rose-500">*</span></label>
                <input type="number"
                       name="tahun_anggaran"
                       value="{{ old('tahun_anggaran', date('Y')) }}"
                       min="2020"
                       max="2035"
                       required
                       class="w-full rounded-xl border {{ $errors->has('tahun_anggaran') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50' }} px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                @error('tahun_anggaran')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Pagu Awal Anggaran (Rp) <span class="text-rose-500">*</span></label>
                <x-rupiah-input
                    name="pagu_anggaran"
                    :value="old('pagu_anggaran')"
                    min="1"
                    required
                    placeholder="Contoh: 150.000.000"
                    prefix-class="left-3.5 text-xs"
                    :input-class="'w-full rounded-xl border ' . ($errors->has('pagu_anggaran') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-slate-50/50') . ' pl-10 pr-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20'"
                />
                @error('pagu_anggaran')
                    <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                @enderror
            </div>

            <div class="space-y-1 md:col-span-2">
                <label class="text-xs font-bold text-slate-700">Catatan Rekening (Opsional)</label>
                <textarea name="catatan_mak"
                          rows="2"
                          placeholder="Keterangan alokasi anggaran atau pos penunjang..."
                          class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">{{ old('catatan_mak') }}</textarea>
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
            <button type="button"
                    @click="$dispatch('close-modal', 'modal-tambah-mak')"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                Batal
            </button>
            <button type="submit"
                    class="rounded-xl bg-[#0969da] px-5 py-2 text-xs font-bold text-white hover:bg-blue-700 shadow-md shadow-[#0969da]/20 transition-all cursor-pointer">
                Simpan Pos Anggaran
            </button>
        </div>
    </form>
</x-modal>
@endif
