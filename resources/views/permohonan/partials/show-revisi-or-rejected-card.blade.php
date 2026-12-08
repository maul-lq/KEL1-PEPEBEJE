{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial kartu informasi penolakan permanen serta formulir pengajuan revisi
              pada halaman detail permohonan (`permohonan.show`).
--}}
            <!-- Catatan Penolakan Permanen atau Formulir Revisi -->
            @if($st === 'ditolak')
                <div class="rounded-2xl bg-rose-50/80 border border-rose-200 p-6 shadow-xs space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="size-8 rounded-xl bg-rose-600 text-white flex items-center justify-center shrink-0">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-rose-900">Usulan Permohonan Ditolak</h3>
                            <p class="text-xs text-rose-700 mt-0.5">Usulan ini telah ditolak secara permanen sehingga tidak dapat diajukan revisi.</p>
                        </div>
                    </div>

                    @php
                        $vpWadir = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
                        $vpPpk = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
                    @endphp
                    <div class="rounded-xl bg-white/90 p-4 border border-rose-200 shadow-xs space-y-3">
                        <div class="font-bold text-xs text-rose-950 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="size-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            Alasan Penolakan dari Penelaah (Wadir II &amp; PPK)
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            <div class="p-3 rounded-lg bg-purple-50/70 border border-purple-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-purple-900">1. Disposisi Wakil Direktur II:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpWadir?->status_keputusan, ['ditolak', 'revisi', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpWadir ? ucwords(str_replace('_', ' ', $vpWadir->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-purple-100">
                                    "{{ $vpWadir?->catatan_alasan ?: ($vpWadir?->catatan ?: 'Tidak ada catatan khusus dari Wadir II.') }}"
                                </p>
                            </div>

                            <div class="p-3 rounded-lg bg-blue-50/70 border border-blue-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-blue-900">2. Telaah PPK Penanggung Jawab:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpPpk?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpPpk ? ucwords(str_replace('_', ' ', $vpPpk->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-blue-100">
                                    "{{ $vpPpk?->catatan_alasan ?: ($vpPpk?->catatan ?: 'Tidak ada catatan khusus dari PPK.') }}"
                                </p>
                            </div>
                        </div>

                        @if($permohonan->alasan_revisi)
                            <div class="pt-2 border-t border-rose-200/60 text-[11px] text-rose-900">
                                <strong>Alasan Penolakan:</strong> {{ $permohonan->alasan_revisi }}
                            </div>
                        @endif
                    </div>
                </div>
            @elseif(in_array($st, ['revisi', 'perlu_revisi']) && Auth::user()->hasPermission('permohonan.revisi') && (Auth::user()->id_user === $permohonan->id_user || Auth::user()->hasPermission('permohonan.view_all')))
                <div class="rounded-2xl bg-amber-50/80 border border-amber-200 p-6 shadow-xs space-y-4">
                    <div class="flex items-start gap-3">
                        <div class="size-8 rounded-xl bg-amber-600 text-white flex items-center justify-center shrink-0">
                            <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                        </div>
                        <div>
                            <h3 class="text-base font-bold text-amber-900">Ajukan Revisi Usulan Permohonan</h3>
                        </div>
                    </div>

                    {{-- Detail Alasan Penolakan / Catatan Telaah dari KEDUA Pihak (Wadir II & PPK) --}}
                    @php
                        $vpWadir = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2');
                        $vpPpk = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk');
                    @endphp
                    <div class="rounded-xl bg-white/90 p-4 border border-amber-300 shadow-xs space-y-3">
                        <div class="font-bold text-xs text-amber-950 uppercase tracking-wider flex items-center gap-1.5">
                            <svg class="size-4 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                            Alasan Penolakan / Catatan Perbaikan dari Penelaah (Wadir II &amp; PPK)
                        </div>

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs">
                            {{-- Catatan Wadir 2 --}}
                            <div class="p-3 rounded-lg bg-purple-50/70 border border-purple-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-purple-900">1. Disposisi Wakil Direktur II:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpWadir?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpWadir ? ucwords(str_replace('_', ' ', $vpWadir->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-purple-100">
                                    "{{ $vpWadir?->catatan_alasan ?: ($vpWadir?->catatan ?: 'Tidak ada catatan khusus dari Wadir II.') }}"
                                </p>
                            </div>

                            {{-- Catatan PPK --}}
                            <div class="p-3 rounded-lg bg-blue-50/70 border border-blue-200 space-y-1">
                                <div class="flex items-center justify-between">
                                    <span class="font-bold text-blue-900">2. Telaah PPK Penanggung Jawab:</span>
                                    <span class="font-bold text-[10px] px-2 py-0.5 rounded-full {{ in_array($vpPpk?->status_keputusan, ['ditolak', 'perlu_revisi']) ? 'bg-rose-100 text-rose-800' : 'bg-slate-100 text-slate-700' }}">
                                        {{ $vpPpk ? ucwords(str_replace('_', ' ', $vpPpk->status_keputusan)) : 'Menunggu / Belum Ada' }}
                                    </span>
                                </div>
                                <p class="text-slate-700 italic mt-1 bg-white p-2 rounded border border-blue-100">
                                    "{{ $vpPpk?->catatan_alasan ?: ($vpPpk?->catatan ?: 'Tidak ada catatan khusus dari PPK.') }}"
                                </p>
                            </div>
                        </div>

                        @if($permohonan->alasan_revisi)
                            <div class="pt-2 border-t border-amber-200/60 text-[11px] text-amber-900">
                                <strong>Catatan Revisi Sistem:</strong> {{ $permohonan->alasan_revisi }}
                            </div>
                        @endif
                    </div>

                    <form action="{{ route('permohonan.revisi') }}" method="POST" enctype="multipart/form-data" class="space-y-4 pt-2">
                        @csrf
                        <input type="hidden" name="nomor_surat_lama" value="{{ $permohonan->nomor_surat }}">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700">Nomor Surat Usulan Srikandi <span class="text-slate-400 font-normal text-[11px]">(Tetap atau sesuaikan)</span></label>
                                <input type="text" 
                                       name="nomor_surat_baru" 
                                       value="{{ old('nomor_surat_baru', $permohonan->nomor_surat) }}" 
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1">
                                <label class="text-xs font-bold text-slate-700">Penyesuaian Anggaran Pagu (Rp) <span class="text-rose-500">*</span></label>
                                <x-rupiah-input
                                    name="anggaran_diajukan"
                                    :value="old('anggaran_diajukan', $permohonan->estimasi_total_pagu ?? $permohonan->anggaran_diajukan)"
                                    min="1"
                                    required
                                    placeholder="Contoh: 150.000.000"
                                    prefix-class="left-3.5 text-xs"
                                    input-class="w-full rounded-xl border border-slate-300 bg-white pl-10 pr-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20"
                                />
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <label class="text-xs font-bold text-slate-700">Perihal Kegiatan Baru <span class="text-rose-500">*</span></label>
                                <input type="text" 
                                       name="perihal" 
                                       value="{{ old('perihal', $permohonan->perihal ?? $permohonan->judul_pengadaan) }}" 
                                       required
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <label class="text-xs font-bold text-slate-700">Keterangan Perbaikan Berkas <span class="text-rose-500">*</span></label>
                                <textarea name="keterangan_revisi" 
                                          rows="3" 
                                          required 
                                          placeholder="Jelaskan poin perbaikan pada kerangka acuan atau spesifikasi..."
                                          class="w-full rounded-xl border border-slate-300 bg-white px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">{{ old('keterangan_revisi') }}</textarea>
                            </div>

                            <div class="space-y-1.5 md:col-span-2" x-data="{ revisiFiles: [] }">
                                <label class="text-xs font-bold text-slate-700">
                                    Unggah Dokumen Lampiran Revisi (Maks. 5 Berkas, 15 MB/berkas)
                                </label>
                                <input type="file"
                                       name="dokumen_lampiran[]"
                                       multiple
                                       accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg"
                                       @change="revisiFiles = Array.from($event.target.files || []).map(f => ({ name: f.name, size: (f.size / 1024).toFixed(0) + ' KB' }))"
                                       class="w-full rounded-xl border border-slate-300 bg-white px-3 py-2 text-xs text-slate-600 focus:outline-none">
                                <p class="text-[11px] text-slate-500">
                                    Format: PDF, DOC/DOCX, XLS/XLSX, atau PNG/JPG. Jika Anda mengunggah berkas baru, seluruh lampiran sebelum revisi akan digantikan oleh berkas baru ini. Kosongkan jika tidak ingin mengganti lampiran.
                                </p>
                                <template x-if="revisiFiles.length > 0">
                                    <ul class="mt-2 space-y-1 rounded-lg border border-amber-200 bg-white p-2.5 text-[11px] text-slate-700">
                                        <template x-for="(rf, idx) in revisiFiles" :key="idx">
                                            <li class="flex items-center justify-between gap-2">
                                                <span class="truncate font-medium" x-text="(idx + 1) + '. ' + rf.name"></span>
                                                <span class="shrink-0 font-mono text-[10px] text-slate-500" x-text="rf.size"></span>
                                            </li>
                                        </template>
                                    </ul>
                                </template>
                            </div>
                        </div>

                        <div class="flex justify-end pt-2">
                            <button type="submit" 
                                    class="rounded-xl bg-amber-600 hover:bg-amber-700 text-white px-6 py-2.5 text-xs font-bold shadow-md shadow-amber-600/20 transition-all cursor-pointer">
                                Kirimkan Dokumen Revisi
                            </button>
                        </div>
                    </form>
                </div>
            @endif
