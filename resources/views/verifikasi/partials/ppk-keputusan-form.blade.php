{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk blok keputusan Persetujuan Awal Usulan PPK (tampilan status
              sudah disetujui atau form 2 opsi persetujuan/penolakan awal PPK).
--}}
{{--
  Partial Form Keputusan Persetujuan Awal PPK (`verifikasi.partials.ppk-keputusan-form`).

  Tujuan: memisahkan logika kartu persetujuan aktif PPK dan formulir unggah memo persetujuan
          PPK (`verifikasiKeputusanPpk`) dari rincian informasi surat pengajuan.
  Parameter:
    - `$p` (PermohonanPengadaan) : entitas permohonan yang sedang dievaluasi PPK.
    - `$vpPpk` (VerifikasiParalel|null) : catatan keputusan PPK login saat ini bila sudah pernah memutuskan.
  Nilai kembali: Blok HTML status persetujuan aktif PPK atau form 2 opsi persetujuan/penolakan awal.
  Contoh pemanggilan: `@include('verifikasi.partials.ppk-keputusan-form')`
--}}
                    @php
                        $isPpkAcc = $vpPpk && $vpPpk->status_keputusan === 'disetujui';
                    @endphp

                    @if($isPpkAcc)
                        <!-- STATUS PERSETUJUAN AKTIF PPK (TETAP DISETUJUI, TIDAK DI-RESET) -->
                        <div class="rounded-xl border border-teal-300 bg-teal-50/90 p-5 md:p-6 space-y-4">
                            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-teal-200/80 pb-3">
                                <div class="flex items-center gap-2.5">
                                    <span class="flex size-8 items-center justify-center rounded-full bg-[#087F79] text-white shadow-xs">
                                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M5 13l4 4L19 7"/></svg>
                                    </span>
                                    <div>
                                        <h3 class="text-sm font-bold text-teal-950">Telah Disetujui oleh Pejabat Pembuat Komitmen</h3>
                                    </div>
                                </div>
                                <span class="rounded-full bg-teal-200/90 text-teal-900 px-3 py-1 text-xs font-bold font-mono">
                                    {{ $vpPpk->nomor_memo ?? 'MEMO-PPK' }}
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs text-teal-950">
                                <div>
                                    <span class="text-teal-700 block text-[11px] font-medium">Tanggal Persetujuan:</span>
                                    <strong class="font-mono">{{ $vpPpk->tanggal_keputusan ? date('d/m/Y H:i', strtotime($vpPpk->tanggal_keputusan)) : '-' }}</strong>
                                </div>
                                <div>
                                    <span class="text-teal-700 block text-[11px] font-medium">Dokumen Fisik Memo Persetujuan PPK:</span>
                                    @if(!empty($vpPpk->file_memo))
                                        <a href="{{ asset('storage/' . $vpPpk->file_memo) }}" target="_blank" class="inline-flex items-center gap-1 font-bold text-[#0969da] hover:underline">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                            <span>Unduh Dokumen Memo PPK (PDF)</span>
                                        </a>
                                    @else
                                        <span class="text-slate-500 italic">Disetujui secara digital</span>
                                    @endif
                                </div>
                            </div>

                            <div class="rounded-xl bg-white/80 p-3.5 border border-teal-200 text-xs text-slate-700 flex items-start gap-2.5">
                                <svg class="size-4 text-[#087F79] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <div>
                                    Menunggu persetujuan Wakil Direktur II.
                                </div>
                            </div>
                        </div>
                    @else
                        @php
                            // mengisolasi tampilan pesan error dan pemulihan radio hanya pada kartu surat yang baru saja dikirim.
                            $isFailedCard = old('nomor_surat') === $p->nomor_surat;
                            $initialKeputusan = $isFailedCard ? old('keputusan', 'disetujui') : 'disetujui';
                            $defaultNomorMemoPpk = 'MEMO-PPK/' . date('Y') . '/' . substr(md5($p->nomor_surat . Auth::id()), 0, 6);
                        @endphp
                        <!-- Callout Catatan Revisi Sebelumnya jika ada -->
                        @if(($p->revisi_ke > 0) || !empty($p->alasan_revisi) || ($vpPpk && $vpPpk->status_keputusan === 'ditolak'))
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
                                @if($vpPpk && !empty($vpPpk->catatan_alasan))
                                    <p class="text-amber-800 text-[11px] pt-1">
                                        Catatan Penolakan/Revisi PPK Sebelumnya: <strong class="italic">&ldquo;{{ $vpPpk->catatan_alasan }}&rdquo;</strong>
                                    </p>
                                @endif
                            </div>
                        @endif

                        <!-- FORM KEPUTUSAN AWAL PPK TERPILIH -->
                        <form action="{{ route('verifikasi.ppk.keputusan') }}"
                              method="POST"
                              enctype="multipart/form-data"
                              x-data="verifikasiKeputusanPpk"
                              data-initial-keputusan="{{ $initialKeputusan }}"
                              class="rounded-xl bg-slate-50/70 p-5 md:p-6 border border-slate-200/80 space-y-4">
                            @csrf
                            <input type="hidden" name="nomor_surat" value="{{ $p->nomor_surat }}">

                            <div class="flex items-center justify-between">
                                <h3 class="text-xs font-bold uppercase tracking-wider text-slate-700 flex items-center gap-2">
                                    <svg class="size-4 text-[#087F79]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                    Keputusan Persetujuan Awal PPK
                                </h3>
                                <span class="text-[11px] text-slate-400">Pilih tindakan verifikasi usulan</span>
                            </div>

                            <!-- 2-Way Radio Decision Cards -->
                            <div class="grid grid-cols-1 md:grid-cols-2 gap-3">

                                <!-- 1. SETUJUI USULAN (ACC PPK) -->
                                <label class="flex flex-col p-4 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="keputusan === 'disetujui' ? 'border-[#087F79] bg-teal-50/60 shadow-xs' : 'border-slate-200 bg-white hover:border-teal-300'">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio"
                                               name="keputusan"
                                               value="disetujui"
                                               x-model="keputusan"
                                               class="size-4 text-[#087F79] focus:ring-[#087F79]">
                                        <span class="text-xs font-extrabold text-[#087F79]">SETUJUI USULAN</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-2 leading-relaxed">
                                        Setujui usulan dan pos anggaran untuk dilanjutkan ke Unit Pengadaan.
                                    </p>
                                </label>

                                <!-- 2. TOLAK / MINTA REVISI -->
                                <label class="flex flex-col p-4 rounded-xl border-2 cursor-pointer transition-all"
                                       :class="keputusan === 'ditolak' ? 'border-rose-500 bg-rose-50/60 shadow-xs' : 'border-slate-200 bg-white hover:border-rose-300'">
                                    <div class="flex items-center gap-2.5">
                                        <input type="radio"
                                               name="keputusan"
                                               value="ditolak"
                                               x-model="keputusan"
                                               class="size-4 text-rose-600 focus:ring-rose-500">
                                        <span class="text-xs font-extrabold text-rose-800">TOLAK / MINTA REVISI</span>
                                    </div>
                                    <p class="text-[11px] text-slate-500 mt-2 leading-relaxed">
                                        Kembalikan usulan ke unit pemohon disertai alasan penolakan tertulis. <strong>Catatan alasan wajib diisi</strong>.
                                    </p>
                                </label>

                            </div>

                            <!-- Kelengkapan Berkas Fisik Memo Persetujuan Usulan PPK -->
                            <div x-show="keputusan === 'disetujui'" class="p-4 rounded-xl bg-teal-50/60 border border-teal-200/80 space-y-3">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-teal-200/80 text-teal-900 px-2 py-0.5 text-[10px] font-bold font-mono">Disposisi PPK</span>
                                    <h4 class="text-xs font-bold text-teal-950">Memo Persetujuan Usulan Awal PPK</h4>
                                </div>
                                <p class="text-[11px] text-slate-600">
                                    Wajib isi nomor memo dan unggah berkas fisik memo.
                                </p>
                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3 pt-1">
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                            Nomor Memo Persetujuan PPK
                                        </label>
                                        <input type="text"
                                               name="nomor_memo"
                                               value="{{ $isFailedCard ? old('nomor_memo', $defaultNomorMemoPpk) : $defaultNomorMemoPpk }}"
                                               placeholder="Contoh: 041/PL3.PPK/PG/{{ date('Y') }}"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-3 py-2 text-xs font-mono text-slate-800 placeholder-slate-400 focus:border-teal-500 focus:ring-1 focus:ring-teal-500 outline-none">
                                    </div>
                                    <div>
                                        <label class="block text-[11px] font-semibold text-slate-700 mb-1">
                                            Upload File Fisik Dokumen Memo <span class="text-rose-500">*</span>
                                        </label>
                                        <input type="file"
                                               name="file_memo"
                                               accept=".pdf,.jpg,.jpeg,.png,.doc,.docx"
                                               class="w-full rounded-lg border border-slate-300 bg-white px-2 py-1.5 text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-md file:border-0 file:text-[11px] file:font-semibold file:bg-teal-100 file:text-teal-800 hover:file:bg-teal-200 cursor-pointer">
                                        @if($isFailedCard)
                                            @error('file_memo')
                                                <p class="mt-1 text-xs font-medium text-rose-600">{{ $message }}</p>
                                            @enderror
                                        @endif
                                    </div>
                                </div>
                            </div>

                            <!-- Catatan / Alasan Keputusan PPK -->
                            <div class="space-y-1.5">
                                <label for="catatan_alasan_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Catatan / Pertimbangan Persetujuan PPK
                                    <span x-show="!isMandatory" class="text-slate-400 font-normal">(Opsional untuk Persetujuan)</span>
                                    <span x-show="isMandatory" class="text-rose-600 font-bold">(Wajib Diisi saat Menolak)</span>
                                </label>
                                {{-- melepas atribut required bawaan HTML5 supaya pesan validasi penolakan tanpa alasan tampil jelas di halaman. --}}
                                <textarea id="catatan_alasan_{{ $p->nomor_surat }}"
                                          name="catatan_alasan"
                                          rows="3"
                                          placeholder="Tuliskan catatan teknis pengadaan atau alasan penolakan usulan..."
                                          class="w-full rounded-xl border {{ $isFailedCard && $errors->has('catatan_alasan') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 text-xs text-slate-800 placeholder-slate-400 focus:border-[#087F79] focus:outline-none focus:ring-2 focus:ring-[#087F79]/20">{{ $isFailedCard ? old('catatan_alasan') : '' }}</textarea>
                                @if($isFailedCard)
                                    @error('catatan_alasan')
                                        <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                                    @enderror
                                @endif
                            </div>

                            <!-- Submit Button -->
                            <div class="flex justify-end pt-2">
                                <button type="submit"
                                        class="inline-flex items-center gap-2 rounded-xl bg-[#087F79] px-6 py-2.5 text-xs font-bold text-white shadow-md shadow-[#087F79]/20 hover:bg-[#06635e] transition-all cursor-pointer">
                                    <span>Simpan Keputusan Persetujuan Awal PPK</span>
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                </button>
                            </div>
                        </form>
                    @endif
