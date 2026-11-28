{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan empat kartu ringkasan dossier usulan masuk
              (Form & Teknis, Pos Anggaran, Memo Wadir II, Memo PPK) pada formulir registrasi paket.
--}}
{{--
  Partial Dossier Usulan Masuk (`paket.partials.create-permohonan-dossier`).

  Tujuan: memisahkan blok HTML 4 kartu reaktif yang membaca `permohonanMap[selectedSurat]`
          agar formulir `paket/create.blade.php` tetap ringkas dan fokus pada isian paket.
  Parameter (Scope Alpine `paketCreate`):
    - `selectedSurat` (string), `permohonanMap` (object).
  Nilai kembali: Template kondisional Alpine berisi rincian usulan, MAK, dan tautan memo fisik.
  Contoh pemanggilan: `@include('paket.partials.create-permohonan-dossier')`
--}}
                    {{-- Dossier Berkas Diterima Unit Pengadaan --}}
                    <template x-if="selectedSurat && permohonanMap[selectedSurat]">
                        <div class="mt-4 p-5 rounded-2xl bg-slate-50/80 border border-slate-200 space-y-4">
                            <div class="flex items-center justify-between pb-3 border-b border-slate-200/80">
                                <div class="flex items-center gap-2.5">
                                    <div class="size-8 rounded-lg bg-[#0969da] text-white flex items-center justify-center font-bold text-xs shadow-xs">
                                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                    </div>
                                    <div>
                                        <h3 class="text-xs font-extrabold uppercase tracking-wider text-[#213153]">
                                            Kelengkapan Berkas Usulan Masuk
                                        </h3>
                                    </div>
                                </div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800 border border-emerald-200">
                                    Disetujui Lengkap &bull; Siap Registrasi Paket
                                </span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-4 gap-4">
                                {{-- 1. Form Pengadaan & Dokumen Teknis --}}
                                <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs space-y-2.5">
                                    <div class="flex items-center gap-2">
                                        <span class="size-6 rounded-md bg-blue-100 text-[#0969da] flex items-center justify-center text-[11px] font-bold">1</span>
                                        <h4 class="text-xs font-bold text-[#213153] uppercase tracking-wide">Form &amp; Teknis</h4>
                                    </div>
                                    <div class="text-xs space-y-1">
                                        <p class="text-slate-500">Nomor: <strong class="text-slate-800 font-mono text-[11px]" x-text="permohonanMap[selectedSurat].nomorSurat"></strong></p>
                                        <p class="text-slate-500">Unit: <strong class="text-slate-800" x-text="permohonanMap[selectedSurat].unit"></strong></p>
                                        <p class="text-slate-500">Tanggal: <span class="text-slate-700" x-text="permohonanMap[selectedSurat].tanggalPengajuan"></span></p>
                                        <p class="text-slate-500">Pagu: <strong class="text-[#0969da] font-mono" x-text="permohonanMap[selectedSurat].paguFormatted"></strong></p>
                                    </div>
                                    <div class="pt-2 border-t border-slate-100 flex flex-col gap-1.5">
                                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">
                                            Lampiran Fisik (<span x-text="(permohonanMap[selectedSurat].dokumenLampiran || []).length"></span> Berkas):
                                        </span>
                                        <template x-if="(permohonanMap[selectedSurat].dokumenLampiran || []).length > 0">
                                            <div class="flex flex-col gap-1.5">
                                                <template x-for="(doc, docIdx) in permohonanMap[selectedSurat].dokumenLampiran" :key="doc.path || docIdx">
                                                    <a :href="doc.url" target="_blank" :title="doc.label || doc.name"
                                                       class="inline-flex items-center justify-between gap-2 text-[11px] font-semibold text-[#0969da] hover:underline bg-slate-50 hover:bg-blue-50/70 px-2 py-1 rounded-md border border-slate-200/70 transition-colors">
                                                        <span class="inline-flex items-center gap-1.5 min-w-0">
                                                            <svg class="size-3.5 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                            <span class="truncate" x-text="doc.label || doc.name"></span>
                                                        </span>
                                                        <span class="shrink-0 text-[9px] font-mono uppercase px-1.5 py-0.5 rounded bg-white border border-slate-200 text-slate-600"
                                                              x-text="(doc.type || 'FILE') + (doc.size ? ' • ' + doc.size : '')"></span>
                                                    </a>
                                                </template>
                                            </div>
                                        </template>
                                        <template x-if="(permohonanMap[selectedSurat].dokumenLampiran || []).length === 0">
                                            <span class="text-[11px] text-slate-400 italic">Tidak ada lampiran fisik terunggah.</span>
                                        </template>
                                    </div>
                                </div>

                                {{-- 2. Penetapan MAK DIPA --}}
                                <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs space-y-2.5">
                                    <div class="flex items-center gap-2">
                                        <span class="size-6 rounded-md bg-emerald-100 text-emerald-700 flex items-center justify-center text-[11px] font-bold">2</span>
                                        <h4 class="text-xs font-bold text-[#213153] uppercase tracking-wide">Pos Anggaran</h4>
                                    </div>
                                    <div class="text-xs space-y-1">
                                        <p class="text-slate-500">Kode: <strong class="text-emerald-700 font-mono text-[11px]" x-text="permohonanMap[selectedSurat].kodeMak"></strong></p>
                                        <p class="text-slate-500">Uraian: <span class="text-slate-800 font-medium block truncate text-[11px]" :title="permohonanMap[selectedSurat].namaMak" x-text="permohonanMap[selectedSurat].namaMak"></span></p>
                                        <p class="text-slate-500">Pagu Anggaran: <span class="text-slate-700 font-mono text-[11px]" x-text="permohonanMap[selectedSurat].paguMak"></span></p>
                                        <p class="text-slate-500">Sisa Pagu: <strong class="text-emerald-600 font-mono text-[11px]" x-text="permohonanMap[selectedSurat].sisaMakFormatted"></strong></p>
                                    </div>
                                    <div class="pt-2 border-t border-slate-100">
                                        <span class="inline-flex items-center gap-1 text-[10px] text-emerald-700 font-bold bg-emerald-50 px-2 py-0.5 rounded-full border border-emerald-200">
                                            <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                            <span>Anggaran Dialokasikan</span>
                                        </span>
                                    </div>
                                </div>

                                {{-- 3. Memo Permohonan Bidang 2 (Wadir II) --}}
                                <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs space-y-2.5">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-1.5">
                                            <span class="size-6 rounded-md bg-purple-100 text-purple-700 flex items-center justify-center text-[11px] font-bold">3</span>
                                            <h4 class="text-xs font-bold text-[#213153] uppercase tracking-wide">Memo Wadir II</h4>
                                        </div>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-purple-100 text-purple-800" x-text="permohonanMap[selectedSurat].wadirStatus"></span>
                                    </div>
                                    <div class="text-xs space-y-1">
                                        <p class="text-slate-500">No. Memo: <strong class="font-mono text-purple-900 text-[11px]" x-text="permohonanMap[selectedSurat].wadirNomorMemo"></strong></p>
                                        <p class="text-slate-500">Tanggal: <span class="text-slate-700" x-text="permohonanMap[selectedSurat].wadirTanggal"></span></p>
                                        <p class="text-[11px] text-slate-600 italic line-clamp-2" :title="permohonanMap[selectedSurat].wadirCatatan" x-text="'Catatan: ' + permohonanMap[selectedSurat].wadirCatatan"></p>
                                    </div>
                                    <div class="pt-2 border-t border-slate-100">
                                        <template x-if="permohonanMap[selectedSurat].wadirFileMemo">
                                            <a :href="permohonanMap[selectedSurat].wadirFileMemo" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#0969da] hover:underline">
                                                <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Unduh Berkas Fisik Memo</span>
                                            </a>
                                        </template>
                                        <template x-if="!permohonanMap[selectedSurat].wadirFileMemo">
                                            <span class="text-[10px] text-slate-400 italic">Disposisi digital tercatat</span>
                                        </template>
                                    </div>
                                </div>

                                {{-- 4. Memo Permohonan PPK --}}
                                <div class="p-4 rounded-xl bg-white border border-slate-200/80 shadow-xs space-y-2.5">
                                    <div class="flex items-center justify-between">
                                        <div class="flex items-center gap-1.5">
                                            <span class="size-6 rounded-md bg-blue-100 text-blue-700 flex items-center justify-center text-[11px] font-bold">4</span>
                                            <h4 class="text-xs font-bold text-[#213153] uppercase tracking-wide">Memo PPK</h4>
                                        </div>
                                        <span class="px-1.5 py-0.5 rounded text-[10px] font-bold bg-blue-100 text-blue-800" x-text="permohonanMap[selectedSurat].ppkStatus"></span>
                                    </div>
                                    <div class="text-xs space-y-1">
                                        <p class="text-slate-500">No. Memo: <strong class="font-mono text-blue-900 text-[11px]" x-text="permohonanMap[selectedSurat].ppkNomorMemo"></strong></p>
                                        <p class="text-slate-500">Pejabat: <strong class="text-slate-800 text-[11px]" x-text="permohonanMap[selectedSurat].ppkNama"></strong></p>
                                        <p class="text-[11px] text-slate-600 italic line-clamp-2" :title="permohonanMap[selectedSurat].ppkCatatan" x-text="'Catatan: ' + permohonanMap[selectedSurat].ppkCatatan"></p>
                                    </div>
                                    <div class="pt-2 border-t border-slate-100">
                                        <template x-if="permohonanMap[selectedSurat].ppkFileMemo">
                                            <a :href="permohonanMap[selectedSurat].ppkFileMemo" target="_blank" class="inline-flex items-center gap-1 text-[11px] font-bold text-[#0969da] hover:underline">
                                                <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 10v6m0 0l-3-3m3 3l3-3m2 8H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                                                <span>Unduh Berkas Fisik Memo</span>
                                            </a>
                                        </template>
                                        <template x-if="!permohonanMap[selectedSurat].ppkFileMemo">
                                            <span class="text-[10px] text-slate-400 italic">Disposisi digital tercatat</span>
                                        </template>
                                    </div>
                                </div>
                            </div>
                        </div>
                    </template>
