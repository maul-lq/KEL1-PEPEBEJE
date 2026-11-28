{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial mode tampilan penuh (fullscreen) pada halaman tracking permohonan berisi
              ringkasan hero 5 kolom, stepper 8 siklus lebar penuh, daftar dokumen/foto/bukti bayar,
              panel tindakan peran RBAC, serta timeline riwayat kronologis dan revisi.
--}}
    <!-- ==================== A. MODE FULLSCREEN (Figma 465:8991 & 506:1335) ==================== -->
    <template x-if="viewMode === 'fullscreen' && selectedItem">
        <div class="space-y-6">

            <!-- Hero Summary Bar 5 Kolom (Rectangle 78 / Frame 161) -->
            <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-4 divide-y sm:divide-y-0 sm:divide-x divide-slate-100">

                <!-- 1. Nomor Pengajuan -->
                <div class="flex items-center gap-3 min-w-0">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0969da]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <span class="text-xs font-medium text-slate-400 block">Nomor Pengajuan</span>
                        <span class="text-sm font-extrabold text-[#213153] block truncate font-mono" x-text="selectedItem.nomor" :title="selectedItem.nomor"></span>
                    </div>
                </div>

                <!-- 2. Nama Pengadaan -->
                <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0969da]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <span class="text-xs font-medium text-slate-400 block">Nama Pengadaan</span>
                        <span class="text-sm font-bold text-[#213153] block truncate" x-text="selectedItem.judul" :title="selectedItem.judul"></span>
                    </div>
                </div>

                <!-- 3. Status Saat Ini -->
                <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0969da]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <span class="text-xs font-medium text-slate-400 block">Status Saat Ini</span>
                        <span class="inline-flex mt-0.5 px-2.5 py-0.5 rounded-full text-[11px] font-bold"
                              :class="statusMeta(selectedItem.statusRaw).pill"
                              x-text="statusMeta(selectedItem.statusRaw).label"></span>
                    </div>
                </div>

                <!-- 4. Terakhir Diperbarui (akar-icons:calendar) -->
                <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0969da]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <span class="text-xs font-medium text-slate-400 block">Terakhir Diperbarui</span>
                        <span class="text-sm font-bold text-[#213153] block truncate" x-text="selectedItem.tanggal + ', 15:00'"></span>
                    </div>
                </div>

                <!-- 5. Penanggung Jawab -->
                <div class="flex items-center gap-3 pt-3 sm:pt-0 sm:pl-4 min-w-0">
                    <div class="flex size-11 shrink-0 items-center justify-center rounded-xl bg-blue-50 text-[#0969da]">
                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M19 21V5a2 2 0 00-2-2H7a2 2 0 00-2 2v16m14 0h2m-2 0h-5m-9 0H3m2 0h5M9 7h1m-1 4h1m4-4h1m-1 4h1m-5 10v-5a1 1 0 011-1h2a1 1 0 011 1v5m-4 0h4"/>
                        </svg>
                    </div>
                    <div class="min-w-0">
                        <span class="text-xs font-medium text-slate-400 block">Penanggung Jawab</span>
                        <span class="text-sm font-bold text-[#213153] block truncate" x-text="selectedItem.pemohon" :title="selectedItem.pemohon"></span>
                    </div>
                </div>

            </div>

            <!-- Stepper 8 Tahap Lebar Penuh (Rectangle 79 / Frame 162 - Figma 470:3160) -->
            <div class="bg-white rounded-xl border border-slate-200/80 p-6 sm:p-7 shadow-xs space-y-6">
                <!-- Header Card Stepper (Figma 470:3163) -->
                <div class="flex flex-wrap items-center justify-between gap-3 border-b border-slate-100 pb-3">
                    <div class="flex items-center gap-3">
                        <span class="flex size-7 items-center justify-center rounded-full bg-[#0969da] text-white text-xs font-bold" x-text="selectedItem.currentTahap || 1"></span>
                        <div>
                            <h3 class="font-extrabold text-base sm:text-lg text-[#213153]" x-text="'Tahap ' + (selectedItem.currentTahap || 1) + ' dari 8'"></h3>
                            <p class="text-xs text-slate-500">Riwayat Tahapan Pengadaan</p>
                        </div>
                    </div>
                    <span class="px-3.5 py-1.5 rounded-full text-xs font-bold bg-blue-50 text-[#0969da] border border-blue-200" x-text="tahapanList[(selectedItem.currentTahap || 1) - 1]"></span>
                </div>

                <!-- Stepper Nodes & Track (Figma 470:3179 / Frame 162 & Frame 179) -->
                <div class="overflow-x-auto pb-4 pt-2">
                    <div class="relative flex items-start justify-between min-w-[920px] px-8">
                        <!-- Garis Penghubung Track Background -->
                        <div class="absolute left-16 right-16 top-6 h-1 rounded-full bg-slate-200">
                            <!-- Garis Penghubung Progress Aktif -->
                            <div class="h-full rounded-full bg-[#0969da] transition-all duration-500"
                                 :style="'width: ' + stepPercent() + '%'"></div>
                        </div>

                        <!-- 8 Node Lingkaran & Label -->
                        <template x-for="(tahap, idx) in tahapanList" :key="idx">
                            <div class="relative z-10 flex w-28 shrink-0 flex-col items-center text-center">
                                <!-- Lingkaran Node (Figma Ellipse 9, Ellipse 11 & 12) -->
                                <div class="size-12 rounded-full flex items-center justify-center font-bold text-sm transition-all"
                                     :class="idx + 1 === (selectedItem.currentTahap || 1)
                                        ? 'bg-[#0969da] text-white ring-4 ring-[#0969da]/30 border-2 border-white shadow-lg scale-110'
                                        : (idx + 1 < (selectedItem.currentTahap || 1)
                                            ? 'bg-[#0969da] text-white border-2 border-[#0969da]'
                                            : 'bg-white text-slate-400 border-2 border-slate-300')">
                                    <template x-if="idx + 1 < (selectedItem.currentTahap || 1)">
                                        <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2.8" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </template>
                                    <template x-if="idx + 1 >= (selectedItem.currentTahap || 1)">
                                        <span x-text="idx + 1"></span>
                                    </template>
                                </div>

                                <!-- Label Nama Tahap (Figma 470:3226 - 470:3243) -->
                                <span class="mt-3 text-xs leading-snug line-clamp-2 px-1"
                                      :class="idx + 1 === (selectedItem.currentTahap || 1)
                                         ? 'text-[#0969da] font-extrabold'
                                         : (idx + 1 < (selectedItem.currentTahap || 1)
                                             ? 'text-slate-700 font-semibold'
                                             : 'text-slate-400 font-medium')"
                                      x-text="tahap"></span>

                                <!-- Checkmark Hijau di bawah tahap selesai (Figma Vector 470:3233) -->
                                <template x-if="idx + 1 < (selectedItem.currentTahap || 1)">
                                    <div class="mt-1 flex items-center justify-center text-emerald-600" title="Tahap Selesai">
                                        <svg class="size-4" fill="none" stroke="currentColor" stroke-width="3" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                                    </div>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- Dua Kolom Bawah: Dokumen & Timeline -->
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

                <!-- KIRI (6 COLS): Surat, Dokumen & Alert Revisi -->
                <div class="lg:col-span-6 space-y-6">

                    <!-- Kartu Khusus 'Perlu Revisi' (HANYA tampil saat Revisi, Figma 506:1335 / Frame 212) -->
                    <template x-if="['revisi', 'perlu_revisi'].includes(String(selectedItem.statusRaw || '').toLowerCase())">
                        <div class="bg-amber-50/60 rounded-xl border border-amber-200 p-5 shadow-sm space-y-4">
                            <div class="flex items-center justify-between border-b border-amber-100 pb-3">
                                <div class="flex items-center gap-2">
                                    <svg class="size-5 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/>
                                    </svg>
                                    <h3 class="font-bold text-base text-amber-900">Perlu Revisi</h3>
                                </div>
                                <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-bold text-amber-800">1 Dokumen</span>
                            </div>

                            <div class="flex items-center gap-3 p-3.5 rounded-xl border border-amber-200 bg-white">
                                <div class="size-10 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0 font-bold text-xs">PDF</div>
                                <div class="min-w-0 flex-1">
                                    <div class="font-bold text-xs text-[#213153] truncate" x-text="selectedItem.judul"></div>
                                    <div class="text-[11px] text-slate-500 truncate" x-text="(selectedItem.fileName || 'Surat_Pengajuan.pdf') + ' • PDF • 1,1 MB • Revisi ' + (selectedItem.revisi_ke || 0)"></div>
                                    <div class="text-[11px] font-semibold text-rose-600 mt-0.5 truncate" x-text="selectedItem.alasan_revisi ? 'Catatan: ' + selectedItem.alasan_revisi : 'Periksa catatan perbaikan dokumen'"></div>
                                </div>
                                @if(Auth::user()->hasPermission('permohonan.revisi'))
                                    <div x-show="canReviseItem(selectedItem)" class="shrink-0">
                                        <button @click="openRevisiModal(selectedItem)" type="button"
                                                class="h-8 px-4 text-xs font-bold text-white bg-amber-600 hover:bg-amber-700 rounded-lg shadow-sm transition-colors cursor-pointer">
                                            Ajukan Revisi
                                        </button>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </template>

                    <!-- Kartu Informasi 'Usulan Ditolak' (Tanpa tombol revisi karena penolakan bersifat permanen) -->
                    <template x-if="String(selectedItem.statusRaw || '').toLowerCase() === 'ditolak'">
                        <div class="bg-rose-50/70 rounded-xl border border-rose-200 p-5 shadow-sm space-y-3">
                            <div class="flex items-center justify-between border-b border-rose-100 pb-3">
                                <div class="flex items-center gap-2">
                                    <svg class="size-5 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                    <h3 class="font-bold text-base text-rose-900">Usulan Ditolak</h3>
                                </div>
                                <span class="rounded-full bg-rose-100 px-2.5 py-1 text-xs font-bold text-rose-800">Tidak Dapat Direvisi</span>
                            </div>
                            <p class="text-xs text-rose-900 leading-relaxed" x-text="selectedItem.alasan_revisi ? 'Alasan Penolakan: ' + selectedItem.alasan_revisi : 'Usulan pengadaan ini telah ditolak dan tidak dapat diajukan revisi.'"></p>
                        </div>
                    </template>

                    <!-- Kartu Surat dan Dokumen (Figma 465:8991 / Rectangle 74 / Frame 132) -->
                    <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
                            <div class="flex items-center gap-2">
                                <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/>
                                </svg>
                                <h3 class="font-bold text-base text-[#213153]">Surat dan Dokumen</h3>
                            </div>
                            <span class="rounded-full bg-blue-50 px-2.5 py-1 text-xs font-bold text-[#0969da]" x-text="(selectedItem.dokumenList && selectedItem.dokumenList.length > 0 ? selectedItem.dokumenList.length : 1) + ' Dokumen'"></span>
                        </div>

                        <!-- DAFTAR DOKUMEN DINAMIS (1 s.d. 5 DOKUMEN) -->
                        <div class="space-y-2.5">
                            <template x-if="selectedItem.dokumenList && selectedItem.dokumenList.length > 0">
                                <template x-for="(doc, dIdx) in selectedItem.dokumenList" :key="dIdx">
                                    <div class="flex items-center gap-3 p-3 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 transition-colors">
                                        <div :class="doc.colorClass || 'bg-rose-600'" class="size-10 rounded-lg text-white flex items-center justify-center shrink-0 font-bold text-[10px] shadow-xs" x-text="doc.type || 'PDF'"></div>
                                        <div class="min-w-0 flex-1">
                                            <div class="font-bold text-xs text-[#213153] truncate" x-text="doc.name"></div>
                                            <div class="text-[11px] text-slate-500 truncate" x-text="(doc.type || 'Berkas') + ' • ' + (doc.size || 'Lampiran')"></div>
                                        </div>
                                        <div class="flex items-center gap-2 shrink-0">
                                            <template x-if="String(doc.type || '').toUpperCase() === 'PDF'">
                                                <button type="button" 
                                                        @click="$dispatch('open-preview-doc', { title: doc.name, url: doc.url, size: doc.size })"
                                                        class="h-8 px-3 text-xs font-bold text-[#0969da] border border-[#0969da] bg-white rounded-lg hover:bg-blue-50 transition-colors inline-flex items-center justify-center cursor-pointer">
                                                    Lihat
                                                </button>
                                            </template>
                                            <template x-if="String(doc.type || '').toUpperCase() !== 'PDF'">
                                                <a :href="doc.url" download
                                                   class="h-8 px-3 text-xs font-bold text-slate-700 border border-slate-300 bg-white rounded-lg hover:bg-slate-50 transition-colors inline-flex items-center justify-center">
                                                    Unduh
                                                </a>
                                            </template>
                                        </div>
                                    </div>
                                </template>
                            </template>

                            <template x-if="!selectedItem.dokumenList || selectedItem.dokumenList.length === 0">
                                <div class="flex items-center gap-3 p-3.5 rounded-xl border border-slate-200 bg-slate-50/50 hover:bg-slate-50 transition-colors">
                                    <div class="size-11 rounded-full bg-rose-100 text-rose-600 flex items-center justify-center shrink-0 font-bold text-xs">PDF</div>
                                    <div class="min-w-0 flex-1">
                                        <div class="font-bold text-xs text-[#213153] truncate" x-text="selectedItem.judul"></div>
                                        <div class="text-[11px] text-slate-500 truncate" x-text="(selectedItem.fileName || 'Surat_Pengajuan.pdf') + ' • PDF • Revisi ' + (selectedItem.revisi_ke || 0)"></div>
                                    </div>
                                    <div class="flex items-center gap-2 shrink-0">
                                        <button @click="openPreview(selectedItem)" type="button"
                                                class="h-8 px-3.5 text-xs font-bold text-[#0969da] border border-[#0969da] bg-white rounded-lg hover:bg-blue-50 transition-colors cursor-pointer">
                                            Lihat
                                        </button>
                                    </div>
                                </div>
                            </template>
                        </div>

                        <!-- GALERI FOTO DOKUMENTASI BARANG DARI PERLENGKAPAN -->
                        <template x-if="selectedItem.fotoDokumentasiBarang && selectedItem.fotoDokumentasiBarang.length > 0">
                            <div class="pt-4 border-t border-slate-100 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-emerald-950">
                                        <svg class="size-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 16l4.586-4.586a2 2 0 012.828 0L16 16m-2-2l1.586-1.586a2 2 0 012.828 0L20 14m-6-6h.01M6 20h12a2 2 0 002-2V6a2 2 0 00-2-2H6a2 2 0 00-2 2v12a2 2 0 002 2z"/></svg>
                                        <span>Foto Barang Diterima</span>
                                    </div>
                                    <span class="rounded-full bg-emerald-100 text-emerald-800 font-bold text-[10px] px-2 py-0.5" x-text="selectedItem.fotoDokumentasiBarang.length + ' Foto'"></span>
                                </div>
                                <div class="grid grid-cols-2 sm:grid-cols-3 gap-2.5">
                                    <template x-for="(foto, fIdx) in selectedItem.fotoDokumentasiBarang" :key="fIdx">
                                        <a :href="foto.url" target="_blank" class="group relative block rounded-xl overflow-hidden border border-emerald-200 hover:border-emerald-500 shadow-xs transition-all">
                                            <img :src="foto.url" :alt="foto.keterangan || 'Foto Barang'" class="w-full h-24 object-cover group-hover:scale-105 transition-transform duration-200">
                                            <div class="p-1.5 bg-white/95 border-t border-slate-100">
                                                <p class="text-[10px] text-slate-700 font-medium truncate" x-text="foto.keterangan || ('Foto ' + (fIdx + 1))"></p>
                                                <p class="text-[9px] text-slate-400 font-mono truncate" x-text="foto.nomor_bast || ''"></p>
                                            </div>
                                        </a>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- BUKTI PEMBAYARAN & REALISASI KAS (SP2D / KWITANSI) -->
                        <template x-if="selectedItem.buktiPembayaran && selectedItem.buktiPembayaran.length > 0">
                            <div class="pt-4 border-t border-slate-100 space-y-2.5">
                                <div class="flex items-center justify-between">
                                    <div class="flex items-center gap-1.5 text-xs font-bold text-teal-950">
                                        <svg class="size-4 text-teal-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z"/></svg>
                                        <span>Bukti Bayar &amp; Pencairan</span>
                                    </div>
                                    <span class="rounded-full bg-teal-100 text-teal-800 font-bold text-[10px] px-2 py-0.5" x-text="selectedItem.buktiPembayaran.length + ' Berkas'"></span>
                                </div>
                                <div class="space-y-2">
                                    <template x-for="(bukti, bIdx) in selectedItem.buktiPembayaran" :key="bIdx">
                                        <div class="flex items-center justify-between p-2.5 rounded-xl border border-teal-100 bg-teal-50/40 text-xs">
                                            <div class="min-w-0 flex-1">
                                                <p class="font-bold text-slate-800 truncate" x-text="bukti.label"></p>
                                                <p class="text-[10px] text-slate-500 font-mono" x-text="bukti.nomor ? (bukti.nomor + (bukti.nominal ? ' • Rp ' + Number(bukti.nominal).toLocaleString('id-ID') : '')) : ''"></p>
                                            </div>
                                            <a :href="bukti.url" target="_blank" class="h-7 px-2.5 text-[11px] font-bold text-teal-700 border border-teal-300 bg-white rounded-lg hover:bg-teal-50 transition inline-flex items-center shrink-0 ml-2">Lihat</a>
                                        </div>
                                    </template>
                                </div>
                            </div>
                        </template>

                        <!-- Ringkasan Anggaran Usulan -->
                        <div class="grid grid-cols-2 gap-3 pt-2 text-xs">
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-slate-400 block font-medium">Estimasi Pagu:</span>
                                <span class="font-bold text-[#0969da] text-sm font-mono" 
                                      x-text="selectedItem.estimasi_total_pagu || selectedItem.anggaran_diajukan ? 'Rp ' + Number(selectedItem.estimasi_total_pagu || selectedItem.anggaran_diajukan).toLocaleString('id-ID') : 'Rp -'"></span>
                            </div>
                            <div class="p-3 rounded-xl bg-slate-50 border border-slate-100">
                                <span class="text-slate-400 block font-medium">Tanggal Pengajuan:</span>
                                <span class="font-bold text-slate-700" x-text="selectedItem.tanggal"></span>
                            </div>
                        </div>
                    </div>

                    <!-- Tindakan Cepat Role -->
                    <div class="bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-3">
                        <h4 class="font-bold text-xs uppercase tracking-wider text-slate-400">Aksi &amp; Keputusan</h4>
                        
                        @includeIf('permohonan.partials.role-actions-show')

                        <div class="flex flex-wrap items-center gap-2 pt-1">
                            <a :href="detailUrl(selectedItem)" 
                               class="inline-flex items-center gap-1.5 rounded-xl bg-slate-100 px-3.5 py-2 text-xs font-bold text-[#213153] hover:bg-slate-200 transition-colors">
                                <span>Buka Halaman Detail</span>
                                <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 6H6a2 2 0 00-2 2v10a2 2 0 002 2h10a2 2 0 002-2v-4M14 4h6m0 0v6m0-6L10 14"/></svg>
                            </a>

                            @if(Auth::user()->hasPermission('permohonan.revisi'))
                                <template x-if="canReviseItem(selectedItem)">
                                    <button type="button" 
                                            @click="openRevisiModal(selectedItem)"
                                            class="inline-flex items-center gap-1.5 rounded-xl bg-amber-600 hover:bg-amber-700 text-white px-3.5 py-2 text-xs font-bold shadow-xs transition-colors cursor-pointer">
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                                        <span>Ajukan Revisi</span>
                                    </button>
                                </template>
                            @endif
                        </div>
                    </div>
                </div>

                <!-- KANAN (6 COLS): Timeline Riwayat Kronologis dan Revisi (Figma 465:8991 & 506:1335 / Rectangle 76) -->
                <div class="lg:col-span-6 bg-white rounded-xl border border-slate-200/80 p-5 shadow-sm space-y-4">
                    <div class="flex items-center gap-2 border-b border-slate-100 pb-3">
                        <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                        </svg>
                        <h3 class="font-bold text-[#213153] text-base">Riwayat Kronologis dan Revisi</h3>
                    </div>

                    <!-- Catatan Penolakan/Revisi jika ada (Wadir II & PPK) -->
                    <template x-if="selectedItem.alasan_revisi || selectedItem.catatan_wadir || selectedItem.catatan_ppk">
                        <div class="p-3.5 rounded-xl bg-amber-50 border border-amber-200 space-y-2">
                            <div class="flex items-center gap-2">
                                <div class="size-2 rounded-full bg-amber-500 shrink-0"></div>
                                <div class="font-bold text-xs text-amber-900 uppercase tracking-wider">Catatan Telaah / Alasan Penolakan:</div>
                            </div>
                            
                            <template x-if="selectedItem.catatan_wadir">
                                <div class="rounded-lg bg-white/80 p-2.5 border border-purple-100 text-xs">
                                    <div class="font-bold text-purple-900 flex items-center justify-between">
                                        <span>1. Wakil Direktur II:</span>
                                        <span class="text-[10px] font-semibold text-purple-700" x-text="selectedItem.status_wadir"></span>
                                    </div>
                                    <div class="text-slate-700 mt-0.5" x-text="selectedItem.catatan_wadir"></div>
                                </div>
                            </template>

                            <template x-if="selectedItem.catatan_ppk">
                                <div class="rounded-lg bg-white/80 p-2.5 border border-blue-100 text-xs">
                                    <div class="font-bold text-blue-900 flex items-center justify-between">
                                        <span>2. Pejabat Pembuat Komitmen (PPK):</span>
                                        <span class="text-[10px] font-semibold text-blue-700" x-text="selectedItem.status_ppk"></span>
                                    </div>
                                    <div class="text-slate-700 mt-0.5" x-text="selectedItem.catatan_ppk"></div>
                                </div>
                            </template>

                            <template x-if="selectedItem.alasan_revisi">
                                <div class="text-[11px] text-amber-800 pt-1 border-t border-amber-200/60" x-text="'Catatan Sistem: ' + selectedItem.alasan_revisi"></div>
                            </template>
                        </div>
                    </template>

                    <!-- Timeline Loop (Figma Frame 180 / Rectangle 83) -->
                    <div class="space-y-3 pt-1">
                        <template x-for="log in (selectedItem.timeline || generateTimeline(selectedItem))" :key="log.id">
                            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex items-start gap-3.5 transition-all hover:bg-slate-50">
                                <div :class="timelineDot(log.type)" class="size-9 rounded-full flex items-center justify-center shrink-0 shadow-xs mt-0.5">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-html="timelineIcon(log.type)"></svg>
                                </div>
                                <div class="min-w-0 flex-1">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="text-[11px] font-medium text-slate-400" x-text="log.time"></span>
                                        <div class="flex items-center gap-1.5 shrink-0">
                                            <span :class="badgeClass(log.badge_type)" class="px-2 py-0.5 rounded-full text-[10px] font-bold" x-text="log.badge"></span>
                                            <span class="px-2 py-0.5 rounded-full text-[10px] font-medium bg-slate-100 text-slate-600 border border-slate-200" x-text="log.revisi || 'Revisi 0'"></span>
                                        </div>
                                    </div>
                                    <h4 class="font-bold text-[#213153] text-xs mt-1" x-text="log.title"></h4>
                                    <p class="text-[11px] text-slate-500 mt-0.5 break-words" x-text="log.subtitle"></p>
                                </div>
                            </div>
                        </template>
                    </div>
                </div>

            </div>
        </div>
    </template>
