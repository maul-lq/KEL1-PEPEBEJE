{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial modal pengajuan surat permohonan pengadaan baru lengkap dengan pengunggahan
              multi-dokumen drag-and-drop dan pratinjau nominal Rupiah.
--}}
    <!-- ========================================================================= -->
    <!-- 5. MODAL 2: BUAT PERMOHONAN BARU MULTI-DOKUMEN (737:7343 & 737:7339)      -->
    <!-- ========================================================================= -->
    @if(Auth::user()->hasPermission('permohonan.create'))
    <x-modal id="modal-create-permohonan" title="Buat Permohonan Baru" subtitle="Masukkan nomor surat Srikandi, judul, tujuan, serta dokumen resmi" maxWidth="596" borderTop="border-t-[5px] border-[#3b82f6]">
        <form action="{{ route('permohonan.store') }}" 
              method="POST" 
              enctype="multipart/form-data" 
              class="space-y-4">
            @csrf

            <!-- No Srikandi (Frame 135) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">No Srikandi <span class="text-rose-500">*</span></label>
                <input type="text" name="nomor_surat" required placeholder="Masukkan nomor Srikandi" 
                       class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#3b82f6]/20 focus:border-[#3b82f6] outline-none">
            </div>

            <!-- Judul Pengadaan (Frame 134) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Judul Pengadaan <span class="text-rose-500">*</span></label>
                <input type="text" name="perihal" required placeholder="Masukkan Judul Pengadaan" 
                       class="w-full h-10 px-3 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#3b82f6]/20 focus:border-[#3b82f6] outline-none">
            </div>

            <!-- Tujuan Pengadaan (Frame 53) -->
            <div class="space-y-1">
                <label class="block text-xs font-bold text-slate-700">Tujuan Pengadaan <span class="text-rose-500">*</span></label>
                <textarea name="tujuan_pengadaan_ringkas" rows="2" required placeholder="Masukkan Tujuan Pengadaan" 
                          class="w-full px-3 py-2 rounded-lg border border-slate-300 text-sm focus:ring-2 focus:ring-[#3b82f6]/20 focus:border-[#3b82f6] outline-none"></textarea>
            </div>

            <!-- Nominal & Unit Pengusul (Frame 136) -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="space-y-1">
                    <label class="block text-xs font-bold text-slate-700">Nominal <span class="text-rose-500">*</span></label>
                    <x-rupiah-input
                        name="anggaran_diajukan"
                        model="createNominal"
                        min="1"
                        required
                        placeholder="Contoh: 150.000.000"
                        prefix-class="left-3 text-xs"
                        input-class="w-full h-10 pl-9 pr-3 rounded-lg border border-slate-300 text-sm font-mono focus:ring-2 focus:ring-[#3b82f6]/20 focus:border-[#3b82f6] outline-none"
                    />
                </div>

                <div class="space-y-1">
                    <label class="block text-xs font-bold text-slate-700">Unit Pengusul</label>
                    <input type="hidden" name="kode_unit" value="{{ Auth::user()->kode_unit ?? 'TIK' }}">
                    <input type="text" readonly disabled 
                           value="{{ Auth::user()->unit ? '[' . Auth::user()->kode_unit . '] ' . Auth::user()->unit->nama_unit : (Auth::user()->kode_unit ?? 'Unit Pengusul') }}" 
                           class="w-full h-10 px-3 rounded-lg border border-slate-200 bg-slate-100 text-slate-700 text-sm font-semibold cursor-not-allowed">
                </div>
            </div>

            <input type="hidden" name="tanggal_pengajuan" value="{{ date('Y-m-d') }}">

            <!-- Dokumen Dropzone & Multi Dokumen Cards (Figma 737:7339 vs 737:7343) -->
            <div class="space-y-2">
                <div class="flex items-center justify-between">
                    <label class="block text-xs font-bold text-slate-700">Dokumen <span class="text-rose-500">*</span></label>
                    <span class="text-[11px] font-medium text-slate-400" x-text="(createFiles ? createFiles.length : 0) + '/5 File (Maksimal 5 File • Maksimal 15 MB)'"></span>
                </div>

                <!-- Error Message Validasi File Modal -->
                <div x-show="createFileError" x-text="createFileError" class="p-2 rounded-lg bg-rose-50 border border-rose-200 text-rose-600 text-xs font-medium"></div>

                <!-- Daftar Berkas Terpilih / Multi Dokumen (Figma 737:7343 / Frame 380) -->
                <template x-if="createFiles.length > 0">
                    <div class="space-y-2 mb-2">
                        <template x-for="(f, idx) in createFiles" :key="f.id">
                            <div class="h-[70px] bg-[#f4f4f4] rounded-[6px] px-4 flex items-center justify-between gap-3 border border-slate-200">
                                <div class="flex items-center gap-3 min-w-0">
                                    <div class="size-9 rounded bg-rose-50 border border-rose-200 text-rose-600 flex items-center justify-center shrink-0 font-bold text-xs">
                                        <svg class="size-5 text-rose-500" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                    </div>
                                    <div class="min-w-0">
                                        <span class="block text-sm font-semibold text-black truncate" x-text="f.name"></span>
                                        <span class="block text-[10px] text-black" x-text="'PDF  •  ' + f.pageCount + ' halaman  •  ' + f.formattedSize"></span>
                                    </div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    <template x-if="(f.name || '').split('.').pop().toLowerCase() === 'pdf'">
                                        <button type="button" @click="previewLocalCreateFile(f)"
                                                class="h-[32px] px-3 rounded-[6px] bg-[#3b82f6] hover:bg-blue-600 text-white text-xs font-semibold flex items-center justify-center transition-colors cursor-pointer">
                                            Lihat
                                        </button>
                                    </template>
                                    <button type="button" @click="removeCreateFile(idx)"
                                            class="size-[32px] flex items-center justify-center text-slate-500 hover:text-rose-600 rounded transition-colors cursor-pointer" title="Hapus Berkas">
                                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                    </button>
                                </div>
                            </div>
                        </template>
                    </div>
                </template>

                <!-- Dropzone Unggah (Figma 737:7339 & 737:7343) -->
                <div @dragover.prevent="isDraggingCreate = true"
                     @dragleave.prevent="isDraggingCreate = false"
                     @drop.prevent="isDraggingCreate = false; handleCreateFilesDrop($event)"
                     @click="document.getElementById('input-file-create').click()"
                     :class="isDraggingCreate ? 'border-[#3b82f6] bg-blue-100 scale-[0.99]' : 'border-[#3b82f6] bg-[#ebf5ff] hover:bg-blue-100/50'"
                     class="h-[115px] border rounded-[5px] flex flex-col items-center justify-center text-center cursor-pointer transition-all select-none">
                    <div class="size-10 rounded-full shadow-[0px_4px_10px_1px_rgba(59,130,246,0.5)] flex items-center justify-center mb-1 bg-gradient-to-br from-[#3b82f6] to-white text-[#3b82f6]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M7 16a4 4 0 01-.88-7.903A5 5 0 1115.9 6L16 6a5 5 0 011 9.9M15 13l-3-3m0 0l-3 3m3-3v12"/>
                        </svg>
                    </div>
                    <span class="font-bold text-[15px] text-black">Taruh file disini</span>
                    <span class="font-normal text-[8px] sm:text-[10px] text-[#657a7c]">Atau klik untuk memilih file &bull; Maksimal 5 file, Maksimal 15 MB</span>
                    <input type="file" id="input-file-create" name="dokumen_lampiran[]" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg" multiple class="hidden" @change="onCreateFilesChange($event)">
                </div>
            </div>

            <!-- Footer Buttons (Figma 737:7348 & 737:7351) -->
            <div class="flex items-center justify-between gap-4 pt-4 border-t border-slate-100">
                <button type="button" 
                        @click="$dispatch('close-modal', 'modal-create-permohonan')" 
                        class="h-[48px] w-[185px] bg-white border border-[rgba(59,130,246,0.85)] text-[#3b82f6] hover:bg-blue-50 font-medium text-[18px] rounded-[10px] flex items-center justify-center transition-colors cursor-pointer">
                    Batal
                </button>
                <button type="submit" 
                        :class="createFiles.length > 0 ? 'bg-[#3b82f6] border border-[rgba(59,130,246,0.85)] text-white shadow-md hover:bg-blue-600' : 'bg-white border border-[rgba(59,130,246,0.85)] text-[#3b82f6] hover:bg-blue-50'"
                        class="h-[48px] w-[222px] rounded-[10px] font-medium text-[18px] flex items-center justify-center transition-all cursor-pointer">
                    Buat Pengajuan
                </button>
            </div>
        </form>
    </x-modal>
    @endif
