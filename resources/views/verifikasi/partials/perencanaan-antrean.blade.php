{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade antrean usulan menunggu pos anggaran (form alokasi MAK dan penunjukan PPK) serta riwayat usulan sudah ber-MAK pada Perencanaan.
--}}
<!-- SECTION 1: ANTREAN USULAN PERMOHONAN MENUNGGU ALOKASI ANGGARAN -->
<div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
        <div>
            <h2 class="text-lg font-bold text-[#213153]">Antrean Pemilihan Pos Anggaran</h2>
        </div>
        <span class="rounded-full bg-blue-100 px-3 py-1 text-xs font-bold text-[#0969da] self-start sm:self-auto">
            {{ $permohonanAntrean->count() }} antrean
        </span>
    </div>

    @if($permohonanAntrean->isEmpty())
        <div class="p-8 text-center text-slate-400">
            <svg class="size-12 mx-auto text-slate-300 mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="1.5" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            <p class="text-xs font-medium">Tidak ada usulan yang menunggu pos anggaran.</p>
        </div>
    @else
        <div class="space-y-6">
            @foreach($permohonanAntrean as $p)
                @php
                    $vpWadir = $p->verifikasiParalel->where('role_verifikator', 'wadir_2')->first();
                    $vpPpk = $p->verifikasiParalel->where('role_verifikator', 'ppk')->first();
                    $isRevisi = ($p->revisi_ke > 0) || !empty($p->alasan_revisi) || !empty($p->nomor_surat_revisi) || in_array($vpWadir?->status_keputusan, ['ditolak', 'revisi']) || ($vpPpk?->status_keputusan === 'ditolak');
                @endphp
                <div class="rounded-xl border border-slate-200/80 bg-slate-50/50 p-5 md:p-6 space-y-4">

                    <!-- Header Baris Usulan -->
                    <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-slate-200/60">
                        <div>
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="font-mono text-sm font-bold text-[#0969da]">{{ $p->nomor_surat }}</span>
                                <x-status-badge :status="$p->status_permohonan ?? $p->status" size="sm" />
                                @if($p->isSplit())
                                    <span class="rounded-full bg-indigo-50 text-indigo-800 border border-indigo-200 px-2 py-0.5 text-[10px] font-bold">
                                        Berkas Pecahan dari {{ $p->nomor_surat_induk_split }}
                                    </span>
                                @endif
                                @if($isRevisi)
                                    <span class="rounded-full bg-amber-500/10 text-amber-800 border border-amber-300 px-2 py-0.5 text-[10px] font-bold">
                                        Revisi ke-{{ $p->revisi_ke ?? 1 }}
                                    </span>
                                @endif
                            </div>
                            <div class="text-xs text-slate-500 mt-0.5">
                                Unit: <strong class="text-slate-800">{{ $p->unit->nama_unit ?? $p->kode_unit }}</strong> &bull;
                                Diajukan: {{ $p->tanggal_pengajuan ? date('d/m/Y', strtotime($p->tanggal_pengajuan)) : '-' }}
                                @if(!empty($p->nomor_memo_cek_mak))
                                    &bull; Memo B2: <strong class="text-indigo-700 font-mono">{{ $p->nomor_memo_cek_mak }}</strong>
                                @endif
                            </div>
                            <div class="flex flex-wrap items-center gap-2 mt-2">
                                @if(Auth::user()?->hasPermission('permohonan.view_all') || (Auth::user()?->hasPermission('permohonan.view_own') && (int) $p->id_user === (int) Auth::id()))
                                    <a href="{{ route('permohonan.show', $p->nomor_surat) }}"
                                       class="text-[11px] font-bold text-[#0969da] hover:underline inline-flex items-center gap-1">
                                        <span>Detail Penuh &amp; Silsilah &rarr;</span>
                                    </a>
                                @endif
                                @foreach($p->dokumen_lampiran_list as $doc)
                                    @if(strtoupper($doc['type'] ?? '') === 'PDF')
                                        <button type="button"
                                                @click="$dispatch('open-preview-doc', { title: '{{ addslashes($doc['name']) }}', url: '{{ $doc['url'] }}', size: '{{ $doc['size'] ?? '' }}' })"
                                                class="text-[11px] font-medium text-slate-600 hover:text-[#0969da] border border-slate-200 bg-white px-2 py-0.5 rounded cursor-pointer">
                                            {{ $doc['name'] }}
                                        </button>
                                    @else
                                        <a href="{{ $doc['url'] }}" download
                                           class="text-[11px] font-medium text-slate-600 hover:text-emerald-600 border border-slate-200 bg-white px-2 py-0.5 rounded">
                                            {{ $doc['name'] }} (Unduh)
                                        </a>
                                    @endif
                                @endforeach
                            </div>
                        </div>
                        <div class="text-right">
                            <span class="text-[11px] text-slate-400 block">Estimasi Anggaran Usulan</span>
                            <span class="text-base font-extrabold text-[#0969da] font-mono">
                                Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }}
                            </span>
                        </div>
                    </div>

                    <!-- Banner Usulan Hasil Revisi & Konteks Verifikator -->
                    @if($isRevisi)
                        <div class="rounded-xl border border-amber-300 bg-amber-50/80 p-4 space-y-2.5">
                            <div class="flex items-center justify-between">
                                <div class="flex items-center gap-2">
                                    <span class="rounded-md bg-amber-600 px-2.5 py-0.5 text-xs font-bold text-white shadow-xs">
                                        Usulan Hasil Revisi Pengusul
                                    </span>
                                    @if(!empty($p->nomor_surat_revisi))
                                        <span class="text-xs text-amber-900 font-mono">Asal Surat: {{ $p->nomor_surat_revisi }}</span>
                                    @endif
                                </div>
                                <span class="text-[11px] text-amber-800 font-medium">Periksa riwayat catatan verifikator di bawah</span>
                            </div>

                            <div class="grid grid-cols-1 md:grid-cols-2 gap-2.5 text-xs">
                                <div class="rounded-lg p-2.5 {{ $vpWadir && $vpWadir->status_keputusan === 'disetujui' ? 'bg-emerald-50 border border-emerald-200 text-emerald-900' : ($vpWadir && in_array($vpWadir->status_keputusan, ['ditolak', 'revisi']) ? 'bg-rose-50 border border-rose-200 text-rose-900' : 'bg-slate-50 border border-slate-200 text-slate-700') }}">
                                    <div class="font-bold flex items-center justify-between mb-1">
                                        <span>Wakil Direktur II:</span>
                                        @if($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                            <span class="rounded bg-emerald-200/80 px-1.5 py-0.5 text-[10px] font-bold text-emerald-800">Telah Disetujui</span>
                                        @elseif($vpWadir && in_array($vpWadir->status_keputusan, ['ditolak', 'revisi']))
                                            <span class="rounded bg-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-800">Meminta Revisi/Tolak</span>
                                        @else
                                            <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Belum Verifikasi</span>
                                        @endif
                                    </div>
                                    @if($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                        <p class="text-[11px] text-emerald-800">Memo: <strong class="font-mono">{{ $vpWadir->nomor_memo ?? '-' }}</strong>. Status disetujui tetap dipertahankan.</p>
                                    @elseif($vpWadir && $vpWadir->catatan_alasan)
                                        <p class="text-[11px] italic text-rose-700">&ldquo;{{ $vpWadir->catatan_alasan }}&rdquo;</p>
                                    @endif
                                </div>

                                <div class="rounded-lg p-2.5 {{ $vpPpk && $vpPpk->status_keputusan === 'disetujui' ? 'bg-teal-50 border border-teal-200 text-teal-900' : ($vpPpk && $vpPpk->status_keputusan === 'ditolak' ? 'bg-rose-50 border border-rose-200 text-rose-900' : 'bg-slate-50 border border-slate-200 text-slate-700') }}">
                                    <div class="font-bold flex items-center justify-between mb-1">
                                        <span>PPK ({{ $p->ppkAwal->nama ?? 'PPK Terpilih' }}):</span>
                                        @if($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                            <span class="rounded bg-teal-200/80 px-1.5 py-0.5 text-[10px] font-bold text-teal-800">Telah Disetujui</span>
                                        @elseif($vpPpk && $vpPpk->status_keputusan === 'ditolak')
                                            <span class="rounded bg-rose-200 px-1.5 py-0.5 text-[10px] font-bold text-rose-800">Meminta Revisi/Tolak</span>
                                        @else
                                            <span class="rounded bg-slate-200 px-1.5 py-0.5 text-[10px] font-bold text-slate-600">Belum Verifikasi</span>
                                        @endif
                                    </div>
                                    @if($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                        <p class="text-[11px] text-teal-800">Memo: <strong class="font-mono">{{ $vpPpk->nomor_memo ?? '-' }}</strong>. Status disetujui tetap dipertahankan jika PPK sama.</p>
                                    @elseif($vpPpk && $vpPpk->catatan_alasan)
                                        <p class="text-[11px] italic text-rose-700">&ldquo;{{ $vpPpk->catatan_alasan }}&rdquo;</p>
                                    @endif
                                </div>
                            </div>

                            @if(!empty($p->alasan_revisi))
                                <div class="text-xs text-amber-950 bg-white/80 p-2.5 rounded-lg border border-amber-200/70">
                                    <span class="font-bold">Catatan Perbaikan Dokumen oleh Pengusul:</span>
                                    <p class="italic text-[11px] text-slate-700 mt-0.5">&ldquo;{{ $p->alasan_revisi }}&rdquo;</p>
                                </div>
                            @endif
                        </div>
                    @endif

                    <!-- Perihal -->
                    <div>
                        <h3 class="text-sm font-bold text-[#213153]">{{ $p->perihal ?? $p->judul_pengadaan }}</h3>
                        <p class="text-xs text-slate-600 mt-1">{{ $p->tujuan_pengadaan_ringkas ?? 'Pengadaan barang/jasa institusi PNJ' }}</p>
                    </div>

                    <!-- Form Alokasi MAK -->
                    @if(Auth::user()?->hasPermission('anggaran.mak_alokasi'))
                    <form action="{{ route('verifikasi.perencanaan.mak') }}"
                          method="POST"
                          enctype="multipart/form-data"
                          x-data="verifikasiMakForm"
                          data-selected-mak="{{ $p->kode_mak ?? '' }}"
                          data-nominal="{{ (float) ($p->anggaran_diajukan ?? $p->estimasi_total_pagu ?? 0) }}"
                          data-keputusan="setuju"
                          class="rounded-xl bg-white p-4 md:p-5 border border-slate-200/80 space-y-4">
                        @csrf
                        <input type="hidden" name="nomor_surat" value="{{ $p->nomor_surat }}">

                        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                            <div class="space-y-1 md:col-span-2">
                                <label for="kode_mak_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Pilih Pos Anggaran <span class="text-rose-500">*</span>
                                </label>
                                <select id="kode_mak_{{ $p->nomor_surat }}"
                                        name="kode_mak"
                                        required
                                        x-model="selectedMak"
                                        @change="updateMakInfo($event)"
                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2.5 text-xs font-mono font-medium text-slate-800 focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                    <option value="">-- Pilih Pos Anggaran yang Tersedia --</option>
                                    @foreach($makList as $mak)
                                        <option value="{{ $mak->kode_mak }}"
                                                data-sisa="{{ (float) $mak->sisa_pagu_mak }}"
                                                {{ $mak->is_locked ? 'disabled' : '' }}
                                                {{ ($p->kode_mak === $mak->kode_mak) ? 'selected' : '' }}>
                                            [{{ $mak->kode_mak }}] {{ $mak->uraian_mak }} &bull; Sisa Pagu: Rp {{ number_format($mak->sisa_pagu_mak, 0, ',', '.') }} ({{ $mak->sumber_dana }}) {{ $mak->is_locked ? '[TERKUNCI]' : '' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <template x-if="selectedMak && paguSisa > 0 && nominal > paguSisa">
                                <div class="md:col-span-2 rounded-xl border border-amber-200 bg-amber-50 p-3.5 text-xs text-amber-900 flex items-start gap-2.5">
                                    <svg class="size-4 text-amber-600 shrink-0 mt-0.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <div>
                                        <strong class="font-bold">Peringatan Ketercukupan Pagu:</strong>
                                        Nominal usulan (Rp <span x-text="Number(nominal).toLocaleString('id-ID')"></span>) melebihi sisa pagu rekening aktif (Rp <span x-text="Number(paguSisa).toLocaleString('id-ID')"></span>). Disarankan memilih opsi <strong>Tahan Anggaran</strong> atau gunakan fitur <strong>Pecah Anggaran</strong> di bawah.
                                    </div>
                                </div>
                            </template>

                            <div class="space-y-1">
                                <div class="flex items-center justify-between">
                                    <label for="nominal_alokasi_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                        Nominal Alokasi Anggaran (Rp) <span class="text-rose-500">*</span>
                                    </label>
                                    <span class="text-xs font-bold text-[#0969da] font-mono" x-text="nominal ? 'Rp ' + Number(nominal).toLocaleString('id-ID') : 'Rp 0'"></span>
                                </div>
                                <input type="number"
                                       id="nominal_alokasi_{{ $p->nomor_surat }}"
                                       name="nominal_alokasi"
                                       x-model="nominal"
                                       step="0.01"
                                       min="1"
                                       required
                                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1">
                                <label class="block text-xs font-bold text-slate-700">Keputusan Alokasi Anggaran <span class="text-rose-500">*</span></label>
                                <div class="grid grid-cols-2 gap-2 pt-0.5">
                                    <label class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs font-bold transition-all"
                                           :class="keputusan === 'setuju' ? 'border-emerald-500 bg-emerald-50 text-emerald-800' : 'border-slate-200 bg-white text-slate-600'">
                                        <input type="radio" name="keputusan_anggaran" value="setuju" x-model="keputusan" class="text-emerald-600 focus:ring-emerald-500">
                                        <span>Setujui Pos Anggaran</span>
                                    </label>
                                    <label class="flex items-center gap-2 p-2 rounded-xl border cursor-pointer text-xs font-bold transition-all"
                                           :class="keputusan === 'tahan' ? 'border-rose-500 bg-rose-50 text-rose-800' : 'border-slate-200 bg-white text-slate-600'">
                                        <input type="radio" name="keputusan_anggaran" value="tahan" x-model="keputusan" class="text-rose-600 focus:ring-rose-500">
                                        <span>Tahan Anggaran</span>
                                    </label>
                                </div>
                            </div>

                            <div class="space-y-1">
                                <label for="id_user_ppk_awal_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Pilih PPK Penerima <span class="text-rose-500">*</span>
                                </label>
                                <select required id="id_user_ppk_awal_{{ $p->nomor_surat }}"
                                        name="id_user_ppk_awal"
                                        class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                                    <option value="">-- Pilih Pejabat Pembuat Komitmen (PPK) --</option>
                                    @foreach($ppkUsers ?? [] as $ppk)
                                        <option value="{{ $ppk->id_user }}" {{ (int) $p->id_user_ppk_awal === (int) $ppk->id_user ? 'selected' : '' }}>
                                            {{ $ppk->nama }} ({{ $ppk->jabatan ?? 'PPK' }})
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <div class="space-y-1">
                                <label for="nomor_memo_ketersediaan_mak_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Nomor Memo Ketersediaan Anggaran
                                </label>
                                <input type="text"
                                       id="nomor_memo_ketersediaan_mak_{{ $p->nomor_surat }}"
                                       name="nomor_memo_ketersediaan_mak"
                                       value="{{ $p->nomor_memo_ketersediaan_mak ?? ('MEMO-PRC/MAK/' . date('Y') . '/' . rand(100, 999)) }}"
                                       placeholder="Contoh: MEMO-PRC/MAK/2026/001"
                                       class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3.5 py-2 text-xs font-mono font-medium focus:border-[#0969da] focus:bg-white focus:outline-none focus:ring-2 focus:ring-[#0969da]/20">
                            </div>

                            <div class="space-y-1 md:col-span-2" x-show="keputusan === 'setuju'">
                                <label for="file_memo_ketersediaan_mak_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Unggah Berkas Memo Ketersediaan Anggaran <span class="text-slate-400 font-normal">(PDF / Gambar)</span>
                                </label>
                                <input type="file"
                                       id="file_memo_ketersediaan_mak_{{ $p->nomor_surat }}"
                                       name="file_memo_ketersediaan_mak"
                                       accept=".pdf,.jpg,.jpeg,.png"
                                       class="w-full rounded-xl border border-slate-200 bg-white px-3 py-1.5 text-xs text-slate-600 file:mr-2.5 file:py-1 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100 cursor-pointer">
                            </div>

                            <div class="space-y-1 md:col-span-2">
                                <label for="catatan_anggaran_{{ $p->nomor_surat }}" class="block text-xs font-bold text-slate-700">
                                    Catatan Anggaran (Opsional)
                                </label>
                                <textarea id="catatan_anggaran_{{ $p->nomor_surat }}"
                                          name="catatan_anggaran"
                                          rows="2"
                                          placeholder="Contoh: Menggunakan dana BOPTN 2026, pos anggaran siap diteruskan ke Wadir II & PPK."
                                          class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 placeholder-slate-400 focus:border-[#0969da] focus:outline-none focus:ring-2 focus:ring-[#0969da]/20"></textarea>
                            </div>
                        </div>

                        <div class="flex flex-col sm:flex-row items-center justify-between gap-3 pt-2">
                            <div class="text-[11px] text-slate-500">
                                @if($vpWadir && $vpWadir->status_keputusan === 'disetujui' && $vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                    <span class="text-emerald-700 font-semibold flex items-center gap-1">
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                        Wadir II dan PPK sudah menyetujui. Berkas langsung dilanjutkan ke Unit Pengadaan.
                                    </span>
                                @elseif($vpWadir && $vpWadir->status_keputusan === 'disetujui')
                                    <span class="text-indigo-700 font-medium flex items-center gap-1">
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        Wadir II sudah menyetujui sebelumnya. Memo diteruskan ke PPK.
                                    </span>
                                @elseif($vpPpk && $vpPpk->status_keputusan === 'disetujui')
                                    <span class="text-teal-700 font-medium flex items-center gap-1">
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                                        PPK sudah menyetujui sebelumnya. Memo diteruskan ke Wadir II.
                                    </span>
                                @endif
                            </div>
                            <button type="submit"
                                    class="inline-flex items-center gap-2 rounded-xl bg-[#0969da] px-6 py-2.5 text-xs font-bold text-white shadow-md shadow-[#0969da]/20 hover:bg-blue-700 transition-all cursor-pointer">
                                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                <span>Simpan &amp; Teruskan Memo Anggaran</span>
                            </button>
                        </div>
                    </form>
                    @else
                        <div class="rounded-xl border border-blue-100 bg-blue-50/70 p-3.5 text-xs text-blue-900">
                            Pemantauan antrean anggaran aktif. Penentuan pos anggaran dan pemilihan PPK dilakukan oleh pemegang izin alokasi anggaran.
                        </div>
                    @endif

                </div>
            @endforeach
        </div>
    @endif
</div>

<!-- SECTION 1B: DAFTAR USULAN YANG TELAH MEMILIKI MAK (RIWAYAT TERKUNCI) -->
<div class="rounded-2xl border border-slate-200/80 bg-white p-6 md:p-7 shadow-xs space-y-6">
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-4 border-b border-slate-100">
        <div>
            <h2 class="text-lg font-bold text-[#213153]">Usulan Sudah Memilih Pos Anggaran</h2>
            <p class="text-xs text-slate-500 mt-0.5">Daftar usulan yang pos anggarannya sudah ditetapkan (perubahan terkunci kecuali usulan kembali melalui revisi).</p>
        </div>
        <span class="rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800 self-start sm:self-auto">
            {{ $permohonanSudahMak->count() }} usulan
        </span>
    </div>

    @if($permohonanSudahMak->isEmpty())
        <div class="p-8 text-center text-slate-400">
            <p class="text-xs font-medium">Belum ada usulan yang memiliki pos anggaran.</p>
        </div>
    @else
        <div class="overflow-x-auto rounded-xl border border-slate-100">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 text-slate-500 font-bold uppercase tracking-wider border-b border-slate-100">
                    <tr>
                        <th class="px-4 py-3">No. Surat</th>
                        <th class="px-4 py-3">Unit Pengusul</th>
                        <th class="px-4 py-3">Perihal Pengadaan</th>
                        <th class="px-4 py-3">Pos Anggaran</th>
                        <th class="px-4 py-3">PPK Terpilih</th>
                        <th class="px-4 py-3 text-right">Nilai Alokasi</th>
                        <th class="px-4 py-3 text-center">Status</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($permohonanSudahMak as $sm)
                        <tr class="hover:bg-slate-50/50 transition-colors">
                            <td class="px-4 py-3 font-mono font-bold text-[#0969da] whitespace-nowrap">
                                @if(Auth::user()?->hasPermission('permohonan.view_all'))
                                    <a href="{{ route('permohonan.show', $sm->nomor_surat) }}" class="hover:underline">{{ $sm->nomor_surat }}</a>
                                @else
                                    {{ $sm->nomor_surat }}
                                @endif
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-slate-700">
                                {{ $sm->unit->nama_unit ?? $sm->kode_unit }}
                            </td>
                            <td class="px-4 py-3 max-w-xs truncate text-slate-800 font-medium" title="{{ $sm->judul_pengadaan ?? $sm->perihal }}">
                                {{ $sm->judul_pengadaan ?? $sm->perihal }}
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap">
                                <span class="font-mono font-bold text-indigo-700">[{{ $sm->kode_mak }}]</span>
                                <div class="text-[11px] text-slate-500 truncate max-w-xs">{{ $sm->anggaranMak?->uraian_mak ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 whitespace-nowrap text-slate-700 font-medium">
                                {{ $sm->ppkAwal?->nama ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-right font-mono font-bold text-emerald-700 whitespace-nowrap">
                                Rp {{ number_format($sm->anggaran_diajukan ?? $sm->estimasi_total_pagu ?? 0, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-center whitespace-nowrap">
                                <x-status-badge :status="$sm->status_permohonan ?? $sm->status" size="sm" />
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @endif
</div>
