{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial modal revisi surat permohonan multi-dokumen lengkap dengan pratinjau
              berkas lama, penyesuaian nomor surat dan anggaran, serta unggahan perbaikan berkas.
--}}
    <!-- ========================================================================= -->
    <!-- 6. MODAL 3: REVISI PERMOHONAN MULTI-DOKUMEN (744:7706 & 744:7705)         -->
    <!-- ========================================================================= -->
    @if(Auth::user()->hasPermission('permohonan.revisi'))
    <x-modal id="modal-revisi-permohonan" title="Revisi Permohonan" maxWidth="596" borderTop="border-t-[5px] border-[#ffa600]">
        <form action="{{ route('permohonan.revisi') }}" 
              method="POST" 
              enctype="multipart/form-data" 
              class="space-y-4">
            @csrf
            
            <input type="hidden" name="nomor_surat_lama" :value="revisiTarget?.nomor_surat || revisiTarget?.nomor">

            <!-- Catatan Alasan Penolakan (Figma 744:7708) -->
            <div class="text-[#4a4a4a] text-[15px] leading-relaxed pb-1">
                <span x-text="revisiNoteLabel(revisiTarget)">Catatan Verifikator: </span>
                <span class="font-normal" x-text="revisiTarget?.alasan_revisi || revisiTarget?.catatan_wadir || revisiTarget?.catatan_ppk || 'Periksa dan perbarui berkas permohonan sesuai catatan peninjau.'"></span>
            </div>

            <!-- No Srikandi (Frame 135) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">No Srikandi <span class="text-rose-500">*</span></label>
                <input type="text" 
                       name="nomor_surat_baru" 
                       :value="revisiTarget?.nomor_surat || revisiTarget?.nomor || ''"
                       placeholder="Masukkan nomor Srikandi"
                       class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#ffa600]/20 focus:border-[#ffa600] outline-none">
            </div>

            <!-- Judul Pengadaan (Frame 134) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Judul Pengadaan <span class="text-rose-500">*</span></label>
                <input type="text" 
                       name="perihal" 
                       :value="revisiTarget?.perihal || revisiTarget?.judul || ''"
                       required 
                       placeholder="Masukkan Judul Pengadaan"
                       class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#ffa600]/20 focus:border-[#ffa600] outline-none">
            </div>

            <!-- Tujuan Pengadaan (Frame 53) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Tujuan Pengadaan <span class="text-rose-500">*</span></label>
                <textarea name="tujuan_pengadaan_ringkas" rows="2" required placeholder="Masukkan Tujuan Pengadaan" 
                          x-text="revisiTarget?.tujuan_pengadaan_ringkas || revisiTarget?.perihal || ''"
                          class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#ffa600]/20 focus:border-[#ffa600] outline-none"></textarea>
            </div>

            <!-- Nominal (Frame 136) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Nominal <span class="text-rose-500">*</span></label>
                <x-rupiah-input
                    name="anggaran_diajukan"
                    model="revisiNominal"
                    min="1"
                    required
                    placeholder="Contoh: 150.000.000"
                    prefix-class="left-3 text-xs"
                    input-class="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-sm font-mono focus:ring-2 focus:ring-[#ffa600]/20 focus:border-[#ffa600] outline-none"
                />
            </div>

            <!-- Keterangan Uraian Revisi -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Uraian Perbaikan Berkas</label>
                <textarea name="keterangan_revisi" rows="2" placeholder="Jelaskan penyesuaian berkas..." 
                          class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#ffa600]/20 focus:border-[#ffa600] outline-none"></textarea>
            </div>

            <!-- Dokumen Berkas Multi-Dokumen (Figma 744:7706 & 744:7705) -->
            <div class="space-y-2">
                <label class="block text-xs font-bold text-slate-700">Dokumen <span class="text-rose-500">*</span></label>

                <!-- 1. Daftar Berkas Lama (Figma 744:7706 / Frame 380) -->
                <template x-if="revisiExistingFiles.length > 0">
                    <div class="space-y-2 mb-2">
                        <template x-for="(ef, eIdx) in revisiExistingFiles" :key="ef.id">
                            <div class="h-[70px] bg-[#f4f4f4] rounded-[6px] px-4 flex items-center justify-between gap-3 border border-slate-200">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="size-9 rounded bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center shrink-0 font-bold text-xs">
                                        <svg class="size-5 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-sm font-semibold text-black truncate" x-text="ef.name"></span>
                                        <span class="block text-[10px] text-black" x-text="'PDF  •  ' + ef.pageCount + ' halaman  •  ' + ef.formattedSize"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <template x-if="(ef.name || '').split('.').pop().toLowerCase() === 'pdf'">
                                        <button type="button" @click="previewRevisiExistingFile(ef)" 
                                                class="h-[32px] px-3 rounded-[6px] bg-[#3b82f6] hover:bg-blue-600 text-white text-xs font-semibold flex items-center justify-center transition-colors cursor-pointer">
                                            Lihat
                                        </button>
                                    </template>
                                    <button type="button" @click="removeExistingRevisiFile(eIdx)" 
                                            class="size-[32px] flex items-center justify-center text-slate-500 hover:text-rose-600 rounded transition-colors cursor-pointer" title="Hapus Berkas Lama">
                                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- 2. Daftar Berkas Baru yang Diunggah -->
                <template x-if="revisiNewFiles.length > 0">
                    <div class="space-y-2 mb-2">
                        <template x-for="(nf, nIdx) in revisiNewFiles" :key="nf.id">
                            <div class="h-[70px] bg-emerald-50/50 rounded-[6px] px-4 flex items-center justify-between gap-3 border border-emerald-200">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="size-9 rounded bg-emerald-100 text-emerald-600 flex items-center justify-center shrink-0">
                                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-sm font-semibold text-slate-800 truncate" x-text="nf.name"></span>
                                        <span class="block text-[10px] text-slate-500 font-mono" x-text="nf.formattedSize"></span>
                                    </div>
                                </div>
                                <button type="button" @click="removeRevisiNewFile(nIdx)" class="size-[32px] flex items-center justify-center text-slate-400 hover:text-rose-600 rounded transition-colors cursor-pointer" title="Hapus Berkas">
                                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                </button>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- 3. Dropzone Unggah Berkas Baru (Figma 744:7705 & 744:7706) -->
                <div @dragover.prevent="isDraggingRevisi = true"
                     @dragleave.prevent="isDraggingRevisi = false"
                     @drop.prevent="isDraggingRevisi = false; handleRevisiFilesDrop($event)"
                     @click="document.getElementById('input-file-revisi').click()"
                     :class="isDraggingRevisi ? 'border-[#3b82f6] bg-blue-100 scale-[0.99]' : 'border-[#3b82f6] bg-[#ebf5ff] hover:bg-blue-100/50'"
                     class="h-[115px] border rounded-[5px] flex flex-col items-center justify-center text-center cursor-pointer transition-all select-none">
                    <div class="size-10 rounded-full shadow-[0px_4px_10px_1px_rgba(59,130,246,0.5)] flex items-center justify-center mb-1 bg-gradient-to-br from-[#3b82f6] to-white text-[#3b82f6]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                        </svg>
                    </div>
                    <span class="font-bold text-[15px] text-black">Taruh file disini</span>
                    <span class="font-normal text-[8px] sm:text-[10px] text-[#657a7c]">Atau klik untuk memilih file</span>
                    <input type="file" id="input-file-revisi" name="dokumen_lampiran[]" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg" multiple class="hidden" @change="onRevisiFilesChange($event)">
                </div>
            </div>

            <!-- Footer Buttons (Figma 744:7711 & 744:7714) -->
            <div class="flex items-center justify-between gap-4 pt-4 border-t border-slate-100">
                <button type="button" 
                        @click="$dispatch('close-modal', 'modal-revisi-permohonan')" 
                        class="h-[48px] w-[185px] bg-white border border-[rgba(59,130,246,0.85)] text-[#3b82f6] hover:bg-blue-50 font-medium text-[18px] rounded-[10px] flex items-center justify-center transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit" 
                        :class="(revisiExistingFiles.length > 0 || revisiNewFiles.length > 0) ? 'bg-[#ffa600] text-white shadow-md hover:bg-amber-600' : 'bg-white border border-[#ffa600] text-[#ffa600] hover:bg-amber-50'"
                        class="h-[48px] w-[222px] rounded-[10px] font-medium text-[18px] flex items-center justify-center transition-all cursor-pointer">
                    Revisi Pengajuan
                </button>
            </div>
        </form>
    </x-modal>
    @endif
