{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade tampilan mode layar penuh detail pemantauan usulan masuk pada halaman Staf Bidang II.
--}}
<template x-if="viewMode === 'fullscreen' && selectedItem">
    <div class="space-y-6">

        <!-- 5 Kartu Ringkasan Informasi -->
        <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">
            <div class="flex items-center gap-3 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#0969da]">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-medium text-slate-400 block">Nomor Pengajuan</span>
                    <span class="text-sm font-semibold text-[#213153] block truncate font-mono" x-text="selectedItem.nomor" :title="selectedItem.nomor"></span>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#0969da]">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-medium text-slate-400 block">Nama Pengadaan</span>
                    <span class="text-sm font-semibold text-[#213153] block truncate" x-text="selectedItem.judul" :title="selectedItem.judul"></span>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#0969da]">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.863 9.863 0 01-4.255-.949L3 20l1.395-3.72C3.512 15.042 3 13.574 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-medium text-slate-400 block">Status Saat Ini</span>
                    <span class="inline-flex mt-0.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold"
                          :class="getStatusBadgeClass(selectedItem.statusRaw).pill"
                          x-text="selectedItem.status"></span>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#0969da]">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-medium text-slate-400 block">Tanggal Usulan</span>
                    <span class="text-sm font-semibold text-[#213153] block truncate" x-text="selectedItem.tanggal"></span>
                </div>
            </div>

            <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-blue-50 text-[#0969da]">
                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M16 7a4 4 0 11-8 0 4 4 0 018 0zM12 14a7 7 0 00-7 7h14a7 7 0 00-7-7z"/></svg>
                </div>
                <div class="min-w-0">
                    <span class="text-xs font-medium text-slate-400 block">Unit Pemohon</span>
                    <span class="text-sm font-semibold text-[#213153] block truncate" x-text="selectedItem.pemohon" :title="selectedItem.pemohon"></span>
                </div>
            </div>
        </div>

        <!-- Stepper 8 Tahap Lebar -->
        <div class="bg-white rounded-xl border border-slate-200/80 p-6 shadow-sm space-y-6">
            <div class="flex items-center justify-between">
                <h3 class="font-bold text-lg text-[#213153]" x-text="'Tahap ' + (selectedItem.currentTahap || 1) + ' dari 8'"></h3>
                <span class="text-xs font-bold text-[#0969da] uppercase tracking-wider" x-text="tahapanList[(selectedItem.currentTahap || 1) - 1]"></span>
            </div>

            <div class="overflow-x-auto pb-2">
                <div class="relative flex items-start justify-between min-w-[780px]">
                    <div class="absolute left-12 right-12 top-5 h-1 rounded-full bg-slate-200">
                        <div class="h-full rounded-full bg-[#0969da] transition-all duration-300"
                             :style="'width: ' + stepPercent() + '%'"></div>
                    </div>

                    <template x-for="(tahap, idx) in tahapanList" :key="idx">
                        <div class="relative z-10 flex w-24 shrink-0 flex-col items-center">
                            <div class="size-11 rounded-full flex items-center justify-center font-bold text-base border-2 transition-all"
                                 :class="idx + 1 <= (selectedItem.currentTahap || 1)
                                    ? 'bg-[#0969da] text-white border-[#0969da] shadow-md shadow-[#0969da]/30'
                                    : 'bg-white text-slate-400 border-slate-300'">
                                <span x-text="idx + 1"></span>
                            </div>
                            <span class="mt-2 text-[11px] font-medium text-center leading-tight"
                                  :class="idx + 1 <= (selectedItem.currentTahap || 1) ? 'text-[#0969da] font-bold' : 'text-slate-400'"
                                  x-text="tahap"></span>
                        </div>
                    </template>
                </div>
            </div>
        </div>

        <!-- Dua Kolom Bawah -->
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <div class="lg:col-span-6 space-y-6">
                <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="font-bold text-base text-[#213153]">Surat dan Dokumen</h3>
                        <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-bold text-[#0969da]" x-text="(selectedItem.dokumenList && selectedItem.dokumenList.length > 0 ? selectedItem.dokumenList.length : 1) + ' Dokumen'"></span>
                    </div>

                    <div class="space-y-2.5">
                        <template x-if="selectedItem.dokumenList && selectedItem.dokumenList.length > 0">
                            <template x-for="(doc, dIdx) in selectedItem.dokumenList" :key="dIdx">
                                <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 transition-colors">
                                    <div :class="doc.colorClass || 'bg-rose-600'" class="size-9 rounded-lg text-white flex items-center justify-center shrink-0 font-bold text-[10px] shadow-xs" x-text="doc.type || 'PDF'"></div>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-bold text-xs text-[#213153] truncate" x-text="doc.name"></div>
                                        <div class="text-[11px] text-slate-500 truncate" x-text="(doc.type || 'Berkas') + ' • ' + (doc.size || 'Lampiran')"></div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <template x-if="String(doc.type || '').toUpperCase() === 'PDF'">
                                            <button type="button"
                                                    @click="$dispatch('open-preview-doc', { title: doc.name, url: doc.url, size: doc.size })"
                                                    class="h-7 px-3 text-xs font-bold text-[#0969da] border border-[#0969da] bg-white rounded-lg hover:bg-blue-50 transition-colors inline-flex items-center justify-center cursor-pointer">
                                                Lihat
                                            </button>
                                        </template>
                                        <template x-if="String(doc.type || '').toUpperCase() !== 'PDF'">
                                            <a :href="doc.url" download
                                               class="h-7 px-3 text-xs font-bold text-slate-700 border border-slate-300 bg-white rounded-lg hover:bg-slate-50 transition-colors inline-flex items-center justify-center">
                                                Unduh
                                            </a>
                                        </template>
                                    </div>
                                </div>
                            </template>
                        </template>

                        <template x-if="!selectedItem.dokumenList || selectedItem.dokumenList.length === 0">
                            <div class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 transition-colors">
                                <div class="size-10 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0">
                                    <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M7 21h10a2 2 0 002-2V7.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 1H7a2 2 0 00-2 2v16a2 2 0 002 2z"/></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-xs text-[#213153] truncate" x-text="selectedItem.judul"></div>
                                    <div class="text-[11px] text-slate-500 font-medium truncate" x-text="(selectedItem.fileName || 'Surat_Permohonan.pdf') + ' • PDF Resmi'"></div>
                                </div>
                                <div class="flex items-center gap-2 shrink-0">
                                    @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                                        <button @click="$dispatch('open-preview-doc', { title: selectedItem.fileName || 'Surat_Permohonan.pdf', url: pdfUrl(selectedItem), size: 'PDF' })" type="button" class="px-3 py-1.5 text-xs font-bold text-[#0969da] border border-[#0969da] bg-white rounded-lg hover:bg-blue-50 transition-colors cursor-pointer">
                                            Lihat
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </template>
                    </div>

                    <div class="grid grid-cols-2 gap-3 pt-1 text-xs">
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-slate-400 block font-medium">Estimasi Pagu Anggaran:</span>
                            <span class="font-extrabold text-[#0969da] text-sm font-mono mt-0.5 block" x-text="selectedItem.anggaran_formatted"></span>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                            <span class="text-slate-400 block font-medium">Ketersediaan Pos Anggaran:</span>
                            <span class="font-bold text-teal-700 text-sm mt-0.5 block" x-text="selectedItem.kode_mak || 'Ditinjau Perencanaan'"></span>
                        </div>
                    </div>
                </div>

                <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                    <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                        <h3 class="font-bold text-base text-[#213153]">Informasi Status Berkas</h3>
                        <span class="inline-flex items-center gap-1.5 rounded-full bg-slate-100 text-slate-600 px-2.5 py-0.5 text-[11px] font-semibold">
                            Pemantauan Staf Bidang II
                        </span>
                    </div>

                    <div class="rounded-xl bg-blue-50/70 border border-blue-100 p-3.5 text-xs text-blue-900 flex items-start gap-2.5 leading-relaxed">
                        <svg class="size-4 text-[#0969da] shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>Halaman ini bersifat baca-saja untuk memantau usulan masuk. Penetapan pos anggaran dan pemilihan PPK dilakukan oleh <strong>Bagian Perencanaan</strong>, sedangkan persetujuan usulan diputuskan oleh <strong>Wakil Direktur II</strong> dan <strong>PPK terpilih</strong>.</span>
                    </div>

                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/60 space-y-1">
                            <span class="text-slate-400 block text-[11px]">Naskah Srikandi:</span>
                            <span class="font-bold text-slate-800 font-mono text-xs truncate block" x-text="selectedItem.nomor"></span>
                        </div>
                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/60 space-y-1">
                            <span class="text-slate-400 block text-[11px]">Pemeriksa Berkas:</span>
                            <span class="font-bold text-indigo-700 text-xs block">Perencanaan, Wadir II &amp; PPK</span>
                        </div>
                        <div class="bg-slate-50 p-3 rounded-xl border border-slate-200/60 space-y-1">
                            <span class="text-slate-400 block text-[11px]">Pos Anggaran:</span>
                            <span class="font-bold text-teal-700 text-xs block" x-text="selectedItem.kode_mak || 'Menunggu Perencanaan'"></span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 pt-2 border-t border-slate-100">
                        @if(Auth::user()?->hasPermission('permohonan.view_all'))
                            <a :href="detailUrl(selectedItem)"
                               class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-4 py-2 text-xs font-bold text-[#213153] hover:bg-slate-200 transition-colors">
                                <span>Detail Penuh &amp; Silsilah &rarr;</span>
                            </a>
                        @endif
                        @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                            <a :href="pdfUrl(selectedItem)"
                               @click.prevent="$dispatch('open-preview-doc', { title: selectedItem.fileName || 'Surat_Permohonan.pdf', url: pdfUrl(selectedItem), size: 'PDF' })"
                               class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition-colors cursor-pointer">
                                <svg class="size-3.5 text-rose-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 21h10a2 2 0 002-2V9.414a1 1 0 00-.293-.707l-5.414-5.414A1 1 0 0012.586 3H7a2 2 0 00-2 2v14a2 2 0 002 2z"/></svg>
                                <span>Buka Naskah Srikandi (PDF)</span>
                            </a>
                        @endif
                    </div>
                </div>
            </div>

            <div class="lg:col-span-6 bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                    <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                    <h3 class="font-bold text-[#213153] text-base">Riwayat Kronologis &amp; Catatan Telaah</h3>
                </div>

                <template x-if="selectedItem.alasan_revisi">
                    <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 flex items-start gap-3">
                        <div class="size-2.5 rounded-full bg-amber-500 mt-1.5 shrink-0"></div>
                        <div class="text-xs space-y-0.5">
                            <div class="font-bold text-amber-900">Catatan Telaah Verifikator:</div>
                            <div class="text-amber-800 leading-relaxed" x-text="selectedItem.alasan_revisi"></div>
                        </div>
                    </div>
                </template>

                <div class="pl-3 pt-2">
                    <div class="relative pl-6 border-l-2 border-slate-200 space-y-5">
                        <template x-for="log in generateTimeline(selectedItem)" :key="log.id">
                            <div class="relative">
                                <div :class="timelineDot(log.type)" class="absolute -left-[35px] top-0 size-7 rounded-full flex items-center justify-center shadow-sm">
                                    <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-html="timelineIcon(log.type)"></svg>
                                </div>

                                <div class="bg-slate-50 p-3.5 rounded-xl border border-slate-200/80 flex items-start justify-between gap-3">
                                    <div class="min-w-0">
                                        <span class="text-[10px] font-medium text-slate-400 block" x-text="log.time"></span>
                                        <h4 class="font-bold text-[#213153] text-xs mt-0.5" x-text="log.title"></h4>
                                        <p class="text-[11px] text-slate-500 mt-0.5 break-words" x-text="log.subtitle"></p>
                                    </div>
                                    <span :class="badgeClass(log.badge_type)" class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0" x-text="log.badge"></span>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

        </div>
    </div>
</template>
