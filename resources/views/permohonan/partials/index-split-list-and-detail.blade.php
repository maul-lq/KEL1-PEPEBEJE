{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial mode split-view pada halaman tracking permohonan berisi daftar usulan
              berpaginasi di panel kiri serta empty state dan rincian 8 tahap cepat di panel kanan.
--}}
    <!-- ==================== B. MODE SPLIT (Figma 455:6666, 506:1026, 498:4973) ==================== -->
    <template x-if="viewMode === 'split'">
        <div class="grid grid-cols-1 lg:grid-cols-12 gap-6 items-start">

            <!-- PANEL KIRI (5 COLS): DAFTAR PENGAJUAN (Figma 455:6666 / Rectangle 74) -->
            <div class="lg:col-span-5 bg-white rounded-xl border border-slate-200/80 shadow-sm overflow-hidden">
                <div class="p-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
                    <div class="flex items-center gap-2.5">
                        <h2 class="font-bold text-base text-[#213153]">Daftar Pengajuan</h2>
                        <span class="rounded-full bg-blue-100 px-2.5 py-0.5 text-xs font-bold text-[#0969da]">
                            {{ isset($permohonanList) ? ($permohonanList->total() ?? $permohonanList->count()) : count($trackingItems ?? []) }} pengajuan
                        </span>
                    </div>
                </div>

                <div class="divide-y divide-slate-100 max-h-[720px] overflow-y-auto">
                    @forelse($permohonanList ?? [] as $item)
                        @php
                            $hasMakProgress = $item->hasMakOrVerificationProgress();
                            $displayStatusRaw = $item->isDiajukanPraMak()
                                ? 'diajukan'
                                : ($item->status_permohonan ?? $item->status ?? 'diajukan');

                            $badgeMeta = [
                                'diajukan' => ['Diajukan', 'bg-blue-100 text-[#0969da]'],
                                'draft' => ['Draft', 'bg-slate-100 text-slate-700'],
                                'cek_mak_perencanaan' => ['Cek Anggaran Perencanaan', 'bg-amber-100 text-amber-700'],
                                'menunggu_acc_wadir_ppk' => ['Menunggu Persetujuan', 'bg-amber-100 text-amber-700'],
                                'reviu_paralel' => ['Dalam Proses', 'bg-amber-100 text-amber-700'],
                                'pending_anggaran' => ['Anggaran Ditahan', 'bg-purple-100 text-purple-700'],
                                'hold' => ['Anggaran Ditahan', 'bg-purple-100 text-purple-700'],
                                'disetujui' => ['Disetujui', 'bg-emerald-100 text-emerald-700'],
                                'diproses_ppbj' => ['Menunggu Unit Pengadaan', 'bg-amber-100 text-amber-700'],
                                'paket_terdaftar' => ['Paket Terdaftar', 'bg-blue-100 text-[#0969da]'],
                                'perlu_revisi' => ['Perlu Revisi', 'bg-amber-100 text-amber-700'],
                                'revisi' => ['Perlu Revisi', 'bg-amber-100 text-amber-700'],
                                'ditolak' => ['Ditolak', 'bg-rose-100 text-rose-700'],
                                'selesai' => ['Selesai', 'bg-emerald-100 text-emerald-700'],
                            ];
                            [$displayStatusLabel, $displayStatusBadgeClass] = $badgeMeta[strtolower($displayStatusRaw)]
                                ?? [ucwords(str_replace('_', ' ', $displayStatusRaw)), 'bg-blue-100 text-[#0969da]'];

                            $normalizedItem = [
                                'id' => $item->id,
                                'nomor' => $item->nomor_surat,
                                'nomor_surat' => $item->nomor_surat,
                                'judul' => $item->perihal ?? $item->judul_pengadaan,
                                'perihal' => $item->perihal ?? $item->judul_pengadaan,
                                'statusRaw' => $displayStatusRaw,
                                'status_permohonan' => $item->status_permohonan ?? $item->status ?? 'diajukan',
                                'kode_mak' => $item->kode_mak,
                                'has_mak' => $hasMakProgress,
                                'can_cancel_own' => $item->canBeDeletedByOwner(),
                                'can_alokasi_mak' => $item->canAllocateMakByPerencanaan(),
                                'can_decide_wadir2' => $item->canDecideByWadir2(),
                                'can_decide_ppk_awal' => $item->canDecideByPpkAwal(Auth::id()),
                                'can_register_paket' => in_array(strtolower((string) ($item->status_permohonan ?? '')), ['disetujui', 'diproses_ppbj'], true) && $item->paketPengadaan->isEmpty(),
                                'pemohon' => $item->unit->nama_unit ?? $item->kode_unit ?? ($item->user->name ?? 'Unit Pengusul'),
                                'unit' => $item->unit ?? ['nama_unit' => $item->kode_unit ?? 'Utama'],
                                'kode_unit' => $item->kode_unit ?? '',
                                'tanggal' => $item->tanggal_pengajuan ? date('d M Y', strtotime($item->tanggal_pengajuan)) : date('d M Y'),
                                'tanggal_pengajuan' => $item->tanggal_pengajuan ?? '',
                                'estimasi_total_pagu' => $item->estimasi_total_pagu ?? $item->anggaran_diajukan ?? 0,
                                'anggaran_diajukan' => $item->anggaran_diajukan ?? $item->estimasi_total_pagu ?? 0,
                                'alasan_revisi' => $item->alasan_revisi ?? null,
                                'status_wadir' => $item->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2')?->status_keputusan,
                                'catatan_wadir' => $item->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2')?->catatan_alasan,
                                'status_ppk' => $item->verifikasiParalel->firstWhere('role_verifikator', 'ppk')?->status_keputusan,
                                'catatan_ppk' => $item->verifikasiParalel->firstWhere('role_verifikator', 'ppk')?->catatan_alasan,
                                'tujuan_pengadaan_ringkas' => $item->tujuan_pengadaan_ringkas ?? null,
                                'currentTahap' => (int) ($item->current_tahap ?? $item->hitungTahapSiklus()),
                                'current_tahap' => (int) ($item->current_tahap ?? $item->hitungTahapSiklus()),
                                'fileName' => $item->file_surat_permohonan ? basename($item->file_surat_permohonan) : 'Surat_Permohonan.pdf',
                                'dokumenList' => $item->dokumen_lampiran_list,
                                'fotoDokumentasiBarang' => $item->foto_dokumentasi_barang_list,
                                'buktiPembayaran' => $item->bukti_pembayaran_list,
                                'id_user' => $item->id_user ?? $item->user_id ?? null,
                                'id_user_ppk_awal' => $item->id_user_ppk_awal ?? null,
                                'revisi_ke' => $item->revisi_ke ?? 0,
                            ];
                        @endphp
                        <div @click="selectItem({{ json_encode($normalizedItem) }})"
                             class="p-4 flex items-center gap-3.5 cursor-pointer transition-all hover:bg-slate-50"
                             :class="selectedItem && (selectedItem.nomor === {{ \Illuminate\Support\Js::from($item->nomor_surat) }} || selectedItem.nomor_surat === {{ \Illuminate\Support\Js::from($item->nomor_surat) }}) ? 'bg-blue-50/70 border-l-4 border-l-[#0969da] shadow-xs' : ''">

                            <!-- Status Circle Icon (Frame 128) -->
                            <div class="size-11 rounded-full flex items-center justify-center shrink-0"
                                 :class="statusMeta('{{ $displayStatusRaw }}').circle">
                                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" x-html="statusMeta('{{ $displayStatusRaw }}').icon"></svg>
                            </div>

                            <div class="min-w-0 flex-1">
                                <div class="flex items-center justify-between gap-2">
                                    <h3 class="font-bold text-sm text-[#213153] truncate">{{ $item->perihal ?? $item->judul_pengadaan }}</h3>
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold shrink-0 whitespace-nowrap {{ $displayStatusBadgeClass }}">
                                        {{ $displayStatusLabel }}
                                    </span>
                                </div>
                                <div class="text-xs font-mono font-medium text-slate-400 mt-0.5 truncate">{{ $item->nomor_surat }}</div>
                                @if($item->tujuan_pengadaan_ringkas)
                                    <p class="text-[11px] text-slate-500 mt-0.5 truncate">{{ $item->tujuan_pengadaan_ringkas }}</p>
                                @endif
                                <div class="flex items-center justify-between text-[11px] text-slate-400 mt-1">
                                    <span>{{ $item->unit->nama_unit ?? $item->kode_unit }}</span>
                                    <span class="font-bold font-mono text-[#213153]">Rp {{ number_format($item->anggaran_diajukan ?? $item->estimasi_total_pagu ?? 0, 0, ',', '.') }}</span>
                                </div>
                            </div>

                            <svg class="size-4 text-slate-400 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 5l7 7-7 7"/></svg>
                        </div>
                    @empty
                        <div class="p-10 text-center">
                            <p class="text-sm font-medium text-slate-500">Tidak ada pengajuan yang sesuai.</p>
                            <a href="{{ route('permohonan.index') }}" class="mt-2 inline-block text-xs font-semibold text-[#0969da] hover:underline">Reset filter</a>
                        </div>
                    @endforelse
                </div>

                @if(isset($permohonanList) && method_exists($permohonanList, 'hasPages') && $permohonanList->hasPages())
                    <div class="p-3 border-t border-slate-100 bg-slate-50/50">
                        {{ $permohonanList->links() }}
                    </div>
                @endif
            </div>

            <!-- PANEL KANAN (7 COLS): DETAIL SINGKAT ATAU EMPTY STATE (Figma 455:6666, 498:4973, & 506:1026) -->
            <div class="lg:col-span-7 bg-white rounded-xl border border-slate-200/80 shadow-sm p-6 min-h-[640px] flex flex-col justify-between">

                <!-- 1. EMPTY STATE SAAT USER BELUM MEMILIH APAPUN (Figma 455:6666 / Frame 210) -->
                <template x-if="!selectedItem">
                    <div class="my-auto flex flex-col items-center justify-center text-center py-16 px-4">
                        <div class="w-44 h-44 mb-6 flex items-center justify-center shrink-0">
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

                <!-- 2. KONTEN SAAT PENGAJUAN DIPILIH (Figma 498:4973 Bukan Revisi / 506:1026 Revisi) -->
                <template x-if="selectedItem">
                    <div class="space-y-6">

                        <!-- Header Item Terpilih (Figma 506:1180 / 504:868) -->
                        <div class="flex items-start justify-between gap-4 border-b border-slate-100 pb-4">
                            <div class="min-w-0">
                                <h3 class="font-bold text-lg text-[#213153] truncate" x-text="selectedItem.judul"></h3>
                                <div class="text-xs font-mono font-medium text-slate-400 mt-0.5 truncate" x-text="selectedItem.nomor"></div>
                            </div>
                            <button @click="viewMode = 'fullscreen'" type="button"
                                    class="inline-flex items-center gap-1.5 text-xs font-bold text-[#0969da] hover:text-blue-700 hover:underline shrink-0 cursor-pointer">
                                <span>Lihat Detail</span>
                                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                            </button>
                        </div>

                        <!-- Stepper 8 Tahap Ringkas (Figma 506:1189 & 504:870 / Frame 179 & Frame 163) -->
                        <div class="p-4 sm:p-5 rounded-xl bg-slate-50 border border-slate-200/80 space-y-3.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="flex size-5 items-center justify-center rounded-full bg-[#0969da] text-white text-[10px] font-bold" x-text="selectedItem.currentTahap || 1"></span>
                                    <span class="text-xs font-bold text-slate-500 uppercase tracking-wider">Tahap Siklus</span>
                                </div>
                                <span class="text-xs font-bold text-[#0969da]" x-text="'Tahap ' + (selectedItem.currentTahap || 1) + ' dari 8: ' + tahapanList[(selectedItem.currentTahap || 1) - 1]"></span>
                            </div>

                            <div class="relative flex items-center justify-between px-2 py-2">
                                <!-- Track Penghubung Background -->
                                <div class="absolute top-1/2 left-5 right-5 h-1 bg-slate-200 -translate-y-1/2 z-0 rounded-full"></div>
                                <!-- Track Penghubung Aktif -->
                                <div class="absolute top-1/2 left-5 h-1 bg-[#0969da] -translate-y-1/2 z-0 transition-all duration-300 rounded-full"
                                     :style="'width: ' + detailStepPercent() + '%'"></div>

                                <template x-for="n in 8" :key="n">
                                    <div class="relative z-10 size-8 sm:size-9 rounded-full flex items-center justify-center font-bold text-xs transition-all"
                                         :class="n === (selectedItem.currentTahap || 1)
                                            ? 'bg-[#0969da] text-white ring-4 ring-[#0969da]/30 border-2 border-white shadow-md scale-110 z-20'
                                            : (n < (selectedItem.currentTahap || 1)
                                                ? 'bg-[#0969da] text-white border-2 border-[#0969da]'
                                                : 'bg-white text-slate-400 border-2 border-slate-300')"
                                         x-text="n"></div>
                                </template>
                            </div>
                        </div>

                        <!-- Riwayat Kronologis dan Revisi (Figma 506:1215 & 504:906) -->
                        <div class="space-y-4 pt-2 border-t border-slate-100">
                            <div class="flex items-center gap-2">
                                <svg class="size-5 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                <h4 class="font-bold text-sm text-[#213153]">Riwayat Kronologis dan Revisi</h4>
                            </div>

                            <div class="max-h-[340px] overflow-y-auto space-y-3 pr-1">
                                <template x-for="log in (selectedItem.timeline || generateTimeline(selectedItem))" :key="log.id">
                                    <div class="p-3.5 rounded-xl border border-slate-200 bg-slate-50/50 flex items-start gap-3 transition-all hover:bg-slate-50">
                                        <div :class="timelineDot(log.type)" class="size-8 rounded-full flex items-center justify-center shrink-0 shadow-xs mt-0.5">
                                            <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24" x-html="timelineIcon(log.type)"></svg>
                                        </div>
                                        <div class="min-w-0 flex-1">
                                            <div class="flex items-center justify-between gap-2">
                                                <span class="text-[10px] font-medium text-slate-400" x-text="log.time"></span>
                                                <div class="flex items-center gap-1 shrink-0">
                                                    <span :class="badgeClass(log.badge_type)" class="px-2 py-0.5 rounded-full text-[10px] font-bold" x-text="log.badge"></span>
                                                    <span class="px-1.5 py-0.5 rounded-full text-[9px] font-medium bg-slate-100 text-slate-600 border border-slate-200" x-text="log.revisi || 'Revisi 0'"></span>
                                                </div>
                                            </div>
                                            <h5 class="font-bold text-[#213153] text-xs mt-0.5" x-text="log.title"></h5>
                                            <p class="text-[11px] text-slate-500 mt-0.5 break-words" x-text="log.subtitle"></p>
                                        </div>
                                    </div>
                                </template>
                            </div>
                        </div>

                        <!-- Banner Aksi Cepat Sesuai Hak Akses Peran RBAC -->
                        <div class="pt-2">
                            @include('permohonan.partials.role-actions-index')
                        </div>

                    </div>
                </template>

                <!-- Tombol Aksi Bawah Split Panel -->
                <template x-if="selectedItem">
                    <div class="mt-6 pt-4 border-t border-slate-100 flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            @if(Auth::user()->hasPermission('permohonan.revisi'))
                                <template x-if="canReviseItem(selectedItem)">
                                    <button type="button" 
                                            @click="openRevisiModal(selectedItem)"
                                            class="h-9 px-4 inline-flex items-center rounded-lg bg-amber-600 hover:bg-amber-700 text-white text-xs font-bold transition-colors cursor-pointer">
                                        Ajukan Revisi
                                    </button>
                                </template>
                            @endif
                        </div>

                        @if(Auth::user()->hasPermission('permohonan.delete'))
                            <div class="flex items-center gap-2">
                                <button type="button" 
                                        @click="openHapusModal(selectedItem)"
                                        class="h-9 px-3.5 inline-flex items-center rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-semibold transition-colors cursor-pointer">
                                    Hapus
                                </button>
                            </div>
                        @elseif(Auth::user()->hasPermission('permohonan.create'))
                            <template x-if="canCancelOwnItem(selectedItem)">
                                <div class="flex items-center gap-2">
                                    <button type="button" 
                                            @click="openHapusModal(selectedItem)"
                                            class="h-9 px-3.5 inline-flex items-center rounded-lg text-rose-600 hover:bg-rose-50 text-xs font-semibold transition-colors cursor-pointer">
                                        Batalkan
                                    </button>
                                </div>
                            </template>
                        @endif
                    </div>
                </template>

            </div>
        </div>
    </template>
