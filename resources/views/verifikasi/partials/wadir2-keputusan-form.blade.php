{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk blok keputusan eksekutif Wakil Direktur II (status disetujui
              permanen atau form 3 opsi disposisi: setujui, minta revisi, atau tolak usulan).
--}}
{{--
  Partial Form Keputusan Eksekutif Wadir II (`verifikasi.partials.wadir2-keputusan-form`).

  Tujuan: memisahkan logika kartu status persetujuan aktif dan form 3 opsi disposisi dari
          rincian berkas usulan agar setiap bagian mudah dibaca dan dipelihara.
  Parameter:
    - `$p` (PermohonanPengadaan) : entitas permohonan dalam iterasi antrean.
    - `$vpWadir` (VerifikasiParalel|null) : catatan keputusan Wadir II sebelumnya bila ada.
    - `$isWadirAcc` (bool) : penanda apakah Wadir II sudah menyetujui usulan tersebut.
  Nilai kembali: Blok HTML status persetujuan aktif, form 3 opsi disposisi, atau pesan baca-saja.
  Contoh pemanggilan: `@include('verifikasi.partials.wadir2-keputusan-form')`
--}}
                    @if($isWadirAcc)
                        <!-- STATUS PERSETUJUAN AKTIF WADIR 2 (TETAP DISETUJUI, TIDAK DI-RESET) -->
                        <div class="rounded-xl border border-emerald-300 bg-emerald-50/90 p-5 md:p-6 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-emerald-200/80 pb-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex size-8 items-center justify-center rounded-full bg-emerald-600 text-white shadow-xs">
                                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    </span>
                                    <div>
                                        <h3 class="text-sm font-bold text-emerald-950">Telah Disetujui oleh Wakil Direktur II</h3>
                                    </div>
                                </div>
                                <span class="rounded-full bg-emerald-200/90 text-emerald-900 px-3 py-1 text-xs font-bold font-mono">
                                    {{ $vpWadir->nomor_memo ?? 'MEMO-WDIR2' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-emerald-950">
                                <div>
                                    <span class="text-emerald-700 block text-[11px] font-medium">Tanggal Persetujuan:</span>
                                    <strong class="font-mono">{{ $vpWadir->tanggal_keputusan ? date('d/m/Y H:i', strtotime($vpWadir->tanggal_keputusan)) : '-' }}</strong>
                                </div>
                                <div>
                                    <span class="text-emerald-700 block text-[11px] font-medium">Dokumen Fisik Memo Disposisi:</span>
                                    @if(!empty($vpWadir->file_memo))
                                        <a href="{{ asset('storage/' . $vpWadir->file_memo) }}" target="_blank" class="inline-flex items-center gap-1 font-bold text-[#0969da] hover:underline">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Unduh Dokumen Memo Wadir II (PDF)</span>
                                        </a>
                                    @else
                                        <span class="text-slate-500 italic">Disetujui secara digital</span>
                                    @endif
                                </div>
                            </div>

                            <div class="rounded-xl bg-white/80 p-3.5 border border-emerald-200 text-xs text-slate-700 flex items-start gap-2.5">
                                <svg class="size-4 text-emerald-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div>
                                    Menunggu persetujuan PPK: <strong class="text-slate-900">{{ $p->ppkAwal->nama ?? 'PPK Terpilih' }}</strong>.
                                </div>
                            </div>
                        </div>
                    @elseif(Auth::user()?->hasPermission('verifikasi.wadir_2_decide'))
                        @php
                            // menjaga radio pilihan dan pesan error hanya terikat ke kartu nomor surat yang baru saja dikirim.
                            $isFailedCard = old('nomor_surat') === $p->nomor_surat;
                            $initialKeputusan = $isFailedCard ? old('keputusan', 'disetujui') : 'disetujui';
                            $defaultNomorMemo = 'MEMO-WDIR2/' . date('Y') . '/' . substr(md5($p->nomor_surat), 0, 6);
                        @endphp
                        <!-- Callout Catatan Revisi Sebelumnya jika ada -->
                        @if(($p->revisi_ke > 0) || !empty($p->alasan_revisi) || ($vpWadir && in_array($vpWadir->status_keputusan, ['ditolak', 'revisi'])))
                            <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-4 text-xs text-amber-900 space-y-1.5">
                                <div class="font-bold flex items-center gap-1.5 text-amber-950">
                                    <svg class="size-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span>Usulan Hasil Revisi Pengusul (Revisi ke-{{ $p->revisi_ke ?? 1 }}):</span>
                                </div>
                                @if(!empty($p->alasan_revisi))
                                    <p class="text-slate-700 italic bg-white/70 p-2.5 rounded-lg border border-amber-200/50">
                                        &ldquo;{{ $p->alasan_revisi }}&rdquo;
                                    </p>
                                @endif
                                @if($vpWadir && !empty($vpWadir->catatan_alasan))
                                    <p class="text-amber-800 text-[11px] pt-1">
                                        Catatan Penolakan/Revisi Wadir II Sebelumnya: <strong class="italic">&ldquo;{{ $vpWadir->catatan_alasan }}&rdquo;</strong>
                                    </p>
                                @endif
                            </div>
                        @endif

                        <!-- FORM KEPUTUSAN MUTLAK WADIR 2 (3 OPSI DISPOSISI - FIGMA 565:20075) -->
                        <form action="{{ route('verifikasi.wadir-2.keputusan') }}"
                              method="POST"
                              enctype="multipart/form-data"
                              x-data="verifikasiKeputusanWadir2"
                              data-initial-keputusan="{{ $initialKeputusan }}"
                              class="rounded-xl bg-slate-50/70 p-5 md:p-6 border border-slate-200/80 space-y-4">
                            @csrf
                            <input type="hidden" name="nomor_surat" value="{{ $p->nomor_surat }}">

                            <div class="flex items-center justify-between">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                    <svg class="size-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                                    Keputusan Mutlak Wakil Direktur II (3 Opsi Disposisi)
                                </h3>
                                <span class="text-[11px] text-slate-400">Pilih salah satu tindakan eksekutif</span>
                            </div>

                            <!-- 3-Way Radio Decision Cards -->
                            <div class="grid grid-cols-1 md:grid-cols-3 gap-3">

                                <!-- 1. SETUJUI (ACC) -->
                                <label class="flex flex-col p-4 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="keputusan === 'disetujui' ? 'border-emerald-500 bg-emerald-50/60 shadow-xs' : 'border-slate-200 bg-white hover:border-emerald-300'">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio"
                                               name="keputusan"
                                               value="disetujui"
                                               x-model="keputusan"
                                               class="size-4 text-emerald-600 focus:ring-emerald-500">
                                        <span class="text-xs font-extrabold text-emerald-800">SETUJUI USULAN</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-2 leading-relaxed">
                                        Disetujui untuk diproses Unit Pengadaan. Catatan bersifat opsional.
                                    </p>
                                </label>

                                <!-- 2. MINTA REVISI BERKAS -->
                                <label class="flex flex-col p-4 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="keputusan === 'revisi' ? 'border-amber-500 bg-amber-50/60 shadow-xs' : 'border-slate-200 bg-white hover:border-amber-300'">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio"
                                               name="keputusan"
                                               value="revisi"
                                               x-model="keputusan"
                                               class="size-4 text-amber-600 focus:ring-amber-500">
                                        <span class="text-xs font-extrabold text-amber-800">MINTA REVISI BERKAS</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-2 leading-relaxed">
                                        Kembalikan berkas ke unit pengusul untuk perbaikan kerangka acuan/anggaran. <strong>Catatan wajib</strong>.
                                    </p>
                                </label>

                                <!-- 3. TOLAK USULAN -->
                                <label class="flex flex-col p-4 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="keputusan === 'ditolak' ? 'border-rose-500 bg-rose-50/60 shadow-xs' : 'border-slate-200 bg-white hover:border-rose-300'">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio"
                                               name="keputusan"
                                               value="ditolak"
                                               x-model="keputusan"
                                               class="size-4 text-rose-600 focus:ring-rose-500">
                                        <span class="text-xs font-extrabold text-rose-800">TOLAK USULAN</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-2 leading-relaxed">
                                        Usulan ditolak permanen dari pengadaan. <strong>Catatan alasan wajib diisi</strong>.
                                    </p>
                                </label>

                            </div>

                            <!-- Kelengkapan Berkas Fisik Memo Permohonan/Disposisi Wadir 2 -->
                            <div x-show="keputusan === 'disetujui'" class="p-4 rounded-xl bg-indigo-50/60 border border-indigo-200/80 space-y-3">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-indigo-200/80 text-indigo-900 px-2 py-0.5 text-[10px] font-bold font-mono">Disposisi Wadir II</span>
                                    <h4 class="text-xs font-bold text-indigo-950">Memo Permohonan / Disposisi Resmi Wadir II</h4>
                                </div>
                                <p class="text-[11px] text-slate-600">
                                    Wajib isi nomor memo dan unggah berkas fisik memo.
                                </p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                            Nomor Memo Disposisi Wadir II
                                        </label>
                                        <input type="text"
                                               name="nomor_memo"
                                               value="{{ $isFailedCard ? old('nomor_memo', $defaultNomorMemo) : $defaultNomorMemo }}"
                                               placeholder="Contoh: 025/PL3.WDIR2/PG/{{ date('Y') }}"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-800 placeholder-slate-400 focus:border-indigo-500 focus:ring-1 focus:ring-indigo-500 outline-none">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                            Upload File Fisik Dokumen Memo <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="file"
                                               name="file_memo"
                                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-md file:border-0 file:text-[11px] file:font-semibold file:bg-indigo-100 file:text-indigo-800 hover:file:bg-indigo-200 cursor-pointer">
                                        @if($isFailedCard)
                                            @error('file_memo')
                                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Catatan / Alasan Keputusan Wadir 2 -->
                            <div class="space-y-1.5">
                                <label for="catatan_alasan_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Catatan / Instruksi Disposisi Wadir II
                                    <span x-show="!isMandatory" class="text-slate-400 font-normal">(Opsional untuk Persetujuan)</span>
                                    <span x-show="isMandatory" class="text-rose-600 font-bold">(Wajib Diisi)</span>
                                </label>
                                {{-- melepas atribut required bawaan HTML5 agar penolakan tanpa alasan tetap memunculkan pesan validasi resmi dari server. --}}
                                <textarea id="catatan_alasan_{{ $p->nomor_surat }}"
                                          name="catatan_alasan"
                                          rows="3"
                                          placeholder="Tuliskan arahan, catatan anggaran, atau perbaikan kerangka acuan yang diminta..."
                                          class="w-full rounded-xl border {{ $isFailedCard && $errors->has('catatan_alasan') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 text-xs text-slate-800 placeholder-slate-400 focus:border-indigo-500 focus:outline-none focus:ring-2 focus:ring-indigo-500/20">{{ $isFailedCard ? old('catatan_alasan') : '' }}</textarea>
                                @if($isFailedCard)
                                    @error('catatan_alasan')
                                        <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                    @enderror
                                @endif
                            </div>

                            <!-- Submit Button -->
                            <div class="flex justify-end pt-2">
                                <button type="submit"
                                        class="inline-flex items-center gap-2 rounded-xl bg-indigo-600 px-6 py-2.5 text-xs font-bold text-white shadow-md shadow-indigo-600/20 hover:bg-indigo-700 transition-all cursor-pointer">
                                    <span>Simpan Keputusan Eksekutif Wadir II</span>
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </div>
                        </form>
                    @else
                        {{-- menyembunyikan form putusan bila peran hanya memegang izin lihat antrean (verifikasi.wadir_2_view). --}}
                        <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-4 text-xs text-blue-900 flex items-start gap-2.5">
                            <svg class="size-4 text-[#0969da] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                            <span>Anda melihat antrean ini dalam mode baca-saja sesuai hak akses peran. Pengambilan keputusan disposisi dilakukan oleh pemegang izin persetujuan Wakil Direktur II.</span>
                        </div>
                    @endif
