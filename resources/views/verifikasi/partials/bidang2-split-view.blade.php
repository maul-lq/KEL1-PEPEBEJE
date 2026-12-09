{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade mode split-view pemantauan berkas masuk Staf Bidang II dan modal cepat pembuatan permohonan bila berizin.
--}}
<template x-if="viewMode === 'split'">
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

        <!-- PANEL KIRI (5 COLS): DAFTAR PENGAJUAN -->
        <div class="lg:col-span-5 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden">
            <div class="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                <div class="flex items-center gap-2.5">
                    <h2 class="font-bold text-base text-[#213153]">Daftar Pengajuan</h2>
                    <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-bold text-[#0969da]"
                          x-text="filteredList.length + ' berkas'"></span>
                </div>
            </div>

            <div class="divide-y divide-slate-100 max-h-[720px] overflow-y-auto">
                <template x-for="item in filteredList" :key="item.id">
                    <div @click="selectItem(item)"
                         class="p-4 flex items-center gap-3 cursor-pointer transition-all hover:bg-slate-50"
                         :class="selectedItem && selectedItem.id === item.id ? 'bg-blue-50/60 border-l-4 border-l-[#0969da]' : ''">

                        <div class="size-10 rounded-full flex items-center justify-center shrink-0 shadow-xs"
                             :class="getStatusBadgeClass(item.statusRaw).circle">
                            <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" x-html="getStatusBadgeClass(item.statusRaw).icon"></svg>
                        </div>

                        <div class="min-w-0 flex-1">
                            <div class="flex items-center justify-between gap-2">
                                <h3 class="font-bold text-sm text-[#213153] truncate" x-text="item.judul"></h3>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0"
                                      :class="getStatusBadgeClass(item.statusRaw).pill"
                                      x-text="item.status"></span>
                            </div>
                            <div class="text-xs font-mono font-medium text-slate-400 mt-0.5 truncate" x-text="item.nomor"></div>
                            <div class="flex items-center justify-between text-[11px] text-slate-500 mt-1">
                                <span class="truncate" x-text="item.pemohon"></span>
                                <span class="font-bold font-mono text-[#0969da] shrink-0" x-text="item.anggaran_formatted"></span>
                            </div>
                        </div>

                        <svg class="size-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                    </div>
                </template>

                <template x-if="filteredList.length === 0">
                    <div class="p-10 text-center">
                        <div class="size-12 rounded-full bg-slate-100 text-slate-400 flex items-center justify-center mx-auto mb-2">
                            <svg class="size-6" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9.172 16.172a4 4 0 015.656 0M9 10h.01M15 10h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        </div>
                        <p class="text-sm font-semibold text-slate-600">Tidak ada pengajuan yang sesuai.</p>
                        <button @click="resetFilters()" type="button" class="mt-2 text-xs font-bold text-[#0969da] hover:underline cursor-pointer">
                            Reset kriteria filter
                        </button>
                    </div>
                </template>
            </div>
        </div>

        <!-- PANEL KANAN (7 COLS): DETAIL DISAMPING ATAU EMPTY STATE -->
        <div class="lg:col-span-7 bg-white rounded-xl border border-slate-200/80 shadow-sm p-6 min-h-[600px] flex flex-col justify-between">

            <template x-if="!selectedItem">
                <div class="my-auto flex flex-col items-center justify-center text-center py-10 px-4">
                    <div class="w-40 h-40 mb-6 flex items-center justify-center shrink-0">
                        <svg class="w-full h-full" viewBox="0 0 178 178" fill="none" xmlns="http://www.w3.org/2000/svg">
                            <rect x="35" y="30" width="85" height="110" rx="8" fill="white" stroke="#1E293B" stroke-width="4.5"/>
                            <rect x="48" y="48" width="30" height="22" rx="4" fill="#FACC15" stroke="#1E293B" stroke-width="3.5"/>
                            <line x1="86" y1="52" x2="106" y2="52" stroke="#1E293B" stroke-width="4" stroke-linecap="round"/>
                            <line x1="86" y1="64" x2="106" y2="64" stroke="#1E293B" stroke-width="4" stroke-linecap="round"/>
                            <line x1="48" y1="84" x2="106" y2="84" stroke="#1E293B" stroke-width="4" stroke-linecap="round"/>
                            <line x1="48" y1="98" x2="106" y2="98" stroke="#1E293B" stroke-width="4" stroke-linecap="round"/>
                            <line x1="48" y1="112" x2="88" y2="112" stroke="#1E293B" stroke-width="4" stroke-linecap="round"/>
                            <circle cx="115" cy="105" r="22" fill="#38BDF8" fill-opacity="0.2" stroke="#1E293B" stroke-width="5"/>
                            <path d="M131 121L148 138" stroke="#FACC15" stroke-width="10" stroke-linecap="round"/>
                            <path d="M131 121L148 138" stroke="#1E293B" stroke-width="5" stroke-linecap="round"/>
                        </svg>
                    </div>
                    <h3 class="font-extrabold text-2xl text-[#213153] tracking-tight">Pilih Pengajuan untuk Melihat Detail</h3>
                    <p class="text-sm text-slate-500 max-w-md mt-2 leading-relaxed">
                        Pilih salah satu pengajuan di sebelah kiri.
                    </p>
                </div>
            </template>

            <template x-if="selectedItem">
                <div class="space-y-6">
                    <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-4">
                        <div class="min-w-0">
                            <h3 class="font-bold text-lg text-[#213153] truncate" x-text="selectedItem.judul"></h3>
                            <div class="text-xs font-mono font-medium text-slate-400 mt-0.5 truncate" x-text="selectedItem.nomor"></div>
                        </div>
                        <button @click="viewMode = 'fullscreen'" type="button"
                                class="inline-flex items-center gap-1.5 text-xs font-bold text-[#0969da] hover:underline shrink-0 cursor-pointer">
                            <span>Lihat Detail Penuh</span>
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                        </button>
                    </div>

                    <div class="p-4 rounded-xl bg-slate-50 border border-slate-200/80">
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Tahap Siklus</span>
                            <span class="text-xs font-bold text-[#0969da]" x-text="'Tahap ' + (selectedItem.currentTahap || 1) + ' dari 8'"></span>
                        </div>
                        <div class="flex items-center justify-between relative py-2">
                            <div class="absolute top-1/2 left-0 w-full h-1 bg-slate-200 -translate-y-1/2 z-0"></div>
                            <div class="absolute top-1/2 left-0 h-1 bg-[#0969da] -translate-y-1/2 z-0 transition-all duration-300"
                                 :style="'width: ' + stepPercent() + '%'"></div>

                            <template x-for="n in 8" :key="n">
                                <div class="relative z-10 size-8 rounded-full flex items-center justify-center font-bold text-xs border-2 transition-all"
                                     :class="n <= (selectedItem.currentTahap || 1) ? 'bg-[#0969da] text-white border-[#0969da]' : 'bg-white text-slate-400 border-slate-300'"
                                     x-text="n"></div>
                            </template>
                        </div>
                    </div>

                    <div class="space-y-3">
                        <div class="flex items-center justify-between">
                            <h4 class="font-bold text-sm text-[#213153]">Surat dan Dokumen</h4>
                            <span class="rounded-full bg-blue-50 px-2 py-0.5 text-[10px] font-bold text-[#0969da]" x-text="(selectedItem.dokumenList && selectedItem.dokumenList.length > 0 ? selectedItem.dokumenList.length : 1) + ' Dokumen'"></span>
                        </div>

                        <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-white shadow-xs">
                            <div class="size-9 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z"/></svg>
                            </div>
                            <div class="min-w-0 flex-1">
                                <div class="font-bold text-xs text-[#213153] truncate" x-text="selectedItem.judul"></div>
                                <div class="text-[10px] text-slate-400 font-mono truncate" x-text="selectedItem.fileName"></div>
                            </div>
                            @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                                <button @click="openPreview(selectedItem)" type="button" class="px-3 py-1 text-xs font-bold text-[#0969da] border border-[#0969da] rounded-lg hover:bg-blue-50 cursor-pointer">
                                    Lihat
                                </button>
                            @endif
                        </div>
                    </div>

                    <div class="p-4 rounded-xl border border-slate-200 bg-white space-y-3 shadow-xs">
                        <div class="flex items-center justify-between">
                            <h4 class="font-bold text-sm text-[#213153]">Status Berkas Pengajuan</h4>
                            <span class="text-xs font-bold font-mono text-[#0969da]" x-text="selectedItem.anggaran_formatted"></span>
                        </div>

                        <div class="text-xs text-slate-600 bg-slate-50 p-3 rounded-lg border border-slate-100 space-y-1">
                            <div class="flex justify-between">
                                <span class="text-slate-400">Unit Pengusul:</span>
                                <span class="font-semibold text-slate-800" x-text="selectedItem.pemohon"></span>
                            </div>
                            <div class="flex justify-between">
                                <span class="text-slate-400">Alokasi Pos Anggaran:</span>
                                <span class="font-semibold text-teal-700" x-text="selectedItem.kode_mak || 'Ditinjau Perencanaan'"></span>
                            </div>
                        </div>
                    </div>
                </div>
            </template>

            <template x-if="selectedItem">
                <div class="mt-6 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2">
                        @if(Auth::user()?->hasPermission('permohonan.view_all'))
                            <a :href="detailUrl(selectedItem)"
                               class="h-9 px-4 inline-flex items-center rounded-lg bg-slate-100 text-slate-700 text-xs font-bold hover:bg-slate-200 transition-colors">
                                Detail Penuh
                            </a>
                        @endif
                        @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                            <a :href="pdfUrl(selectedItem)" target="_blank" rel="noopener"
                               class="h-9 px-4 inline-flex items-center rounded-lg border border-slate-200 text-slate-700 text-xs font-semibold hover:bg-slate-50 transition-colors">
                                Unduh PDF
                            </a>
                        @endif
                    </div>

                    <button @click="viewMode = 'fullscreen'" type="button"
                            class="h-9 px-4 inline-flex items-center rounded-lg bg-[#0969da] hover:bg-blue-700 text-white text-xs font-bold transition-colors cursor-pointer shadow-xs">
                        Buka Tracking Lengkap
                    </button>
                </div>
            </template>

        </div>
    </div>
</template>

@if(Auth::check() && Auth::user()->hasPermission('permohonan.create'))
<x-modal id="modal-create-permohonan" title="Buat Usulan Permohonan Pengadaan" subtitle="Pendaftaran berkas naskah dinas Srikandi baru" maxWidth="3xl">
    <form action="{{ route('permohonan.store') }}"
          method="POST"
          enctype="multipart/form-data"
          x-data="permohonanQuickModal"
          class="space-y-4">
        @csrf

        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Nomor Surat Srikandi <span class="text-rose-500">*</span></label>
                <input type="text" name="nomor_surat" required placeholder="Contoh: B/123/PL3/TIK/2026"
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Unit Pengusul</label>
                <input type="hidden" name="kode_unit" value="{{ Auth::user()->kode_unit ?? 'TIK' }}">
                <input type="text" readonly disabled
                       value="{{ Auth::user()->unit ? '[' . Auth::user()->kode_unit . '] ' . Auth::user()->unit->nama_unit : (Auth::user()->kode_unit ?? 'Unit Pengusul') }}"
                       class="w-full rounded-xl border border-slate-200 bg-slate-100 px-3 py-2 text-xs font-semibold text-slate-600 cursor-not-allowed">
            </div>

            <div class="space-y-1 md:col-span-2">
                <label class="text-xs font-bold text-slate-700">Perihal / Judul Kegiatan <span class="text-rose-500">*</span></label>
                <input type="text" name="perihal" required placeholder="Contoh: Pengadaan Fasilitas Laboratorium Cloud AI"
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Estimasi Pagu Anggaran (Rp) <span class="text-rose-500">*</span></label>
                <x-rupiah-input
                    name="anggaran_diajukan"
                    model="nominalModal"
                    min="1"
                    required
                    placeholder="Contoh: 150.000.000"
                    prefix-class="left-3 text-xs"
                    input-class="w-full rounded-xl border border-slate-200 bg-slate-50/50 pl-9 pr-3 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20"
                />
            </div>

            <div class="space-y-1">
                <label class="text-xs font-bold text-slate-700">Tanggal Usulan <span class="text-rose-500">*</span></label>
                <input type="date" name="tanggal_pengajuan" value="{{ date('Y-m-d') }}" required
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
            </div>

            <div class="space-y-1 md:col-span-2">
                <label class="text-xs font-bold text-slate-700">Uraian Ringkas Tujuan</label>
                <textarea name="tujuan_pengadaan_ringkas" rows="2" placeholder="Uraian singkat justifikasi pengadaan..."
                          class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20"></textarea>
            </div>

            <div class="space-y-1 md:col-span-2">
                <label class="text-xs font-bold text-slate-700">Dokumen Lampiran (Maks. 5 berkas, 15 MB per berkas)</label>
                <input type="file" name="dokumen_lampiran[]" accept=".pdf,.doc,.docx,.xls,.xlsx,.png,.jpg,.jpeg" multiple
                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs text-slate-600 focus:outline-none">
            </div>
        </div>

        <div class="flex justify-end gap-2 pt-4 border-t border-slate-100">
            <button type="button"
                    @click="$dispatch('close-modal', 'modal-create-permohonan')"
                    class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50 transition-colors">
                Batal
            </button>
            <button type="submit"
                    class="rounded-xl bg-[#0969da] px-5 py-2 text-xs font-bold text-white hover:bg-blue-700 shadow-md shadow-[#0969da]/20 transition-all cursor-pointer">
                Kirim Usulan Pengadaan
            </button>
        </div>
    </form>
</x-modal>
@endif
