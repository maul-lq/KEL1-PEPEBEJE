{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial formulir aksi verifikator awal (Bagian Perencanaan MAK, Wakil Direktur II,
              dan PPK awal) beserta penguncian otomatis begitu keputusan telah tercatat.
--}}
{{-- ============ 1. PERENCANAAN (Penentuan Pos Anggaran & PPK Awal) ============ --}}
@if($canPerencanaan)
    @if(isset($permohonan) && !$permohonan->canAllocateMakByPerencanaan())
        {{-- mengunci form alokasi pada halaman detail begitu pos anggaran ditetapkan atau usulan sudah selesai diputuskan. --}}
        <div class="rounded-xl border border-emerald-200 bg-emerald-50/80 p-4 space-y-1.5">
            <div class="flex items-center gap-2 text-emerald-900 font-bold text-xs">
                <svg class="size-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                Pos Anggaran Sudah Ditetapkan
            </div>
            <p class="text-xs text-emerald-800 leading-relaxed">
                @if($permohonan->kode_mak)
                    Pos anggaran <strong class="font-mono">{{ $permohonan->kode_mak }}</strong> telah ditetapkan untuk usulan ini sehingga formulir pemilihan pos anggaran dikunci.
                @else
                    Usulan ini sudah tidak berada pada tahap penentuan pos anggaran.
                @endif
            </p>
        </div>
    @elseif($inAlpine)
        <div x-show="selectedItem && !canPerencanaanAct(selectedItem)" class="rounded-xl border border-emerald-200 bg-emerald-50/80 p-4 space-y-1.5">
            <div class="flex items-center gap-2 text-emerald-900 font-bold text-xs">
                <svg class="size-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span>Pos Anggaran Sudah Ditetapkan</span>
            </div>
            <p class="text-xs text-emerald-800 leading-relaxed"
               x-text="selectedItem?.kode_mak ? ('Pos anggaran [' + selectedItem.kode_mak + '] telah ditetapkan sehingga pemilihan pos anggaran dikunci.') : 'Usulan ini sudah tidak berada pada tahap penentuan pos anggaran.'"></p>
        </div>
        <form x-show="canPerencanaanAct(selectedItem)" action="{{ route('verifikasi.perencanaan.mak') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Cek &amp; Pilih Pos Anggaran</h3>
                <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-semibold text-indigo-700 whitespace-nowrap">Perencanaan</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Pos Anggaran <span class="text-rose-500">*</span></label>
                    <select name="kode_mak" required class="{{ $field }}">
                        <option value="">-- Pilih Pos Anggaran --</option>
                        @php $listMakGlobal = \App\Models\AnggaranMAK::orderBy('kode_mak')->get(); @endphp
                        @foreach($listMakGlobal as $makItem)
                            <option value="{{ $makItem->kode_mak }}" {{ $makItem->is_locked ? 'disabled' : '' }}>
                                [{{ $makItem->kode_mak }}] {{ $makItem->uraian_mak }} (Sisa: Rp {{ number_format($makItem->sisa_pagu_mak, 0, ',', '.') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}">Nominal Alokasi (Rp) <span class="text-rose-500">*</span></label>
                    <x-rupiah-input
                        name="nominal_alokasi"
                        sync-expr="selectedItem ? (selectedItem.pagu || selectedItem.anggaran_diajukan || selectedItem.estimasi_total_pagu || '') : ''"
                        min="1"
                        required
                        placeholder="Contoh: 150.000.000"
                        prefix-class="left-3 text-xs"
                        input-class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pr-2.5 pl-9 text-xs font-mono text-slate-700 placeholder:text-slate-400 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 outline-none transition"
                    />
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Pilih PPK Penanggung Jawab</label>
                <select name="id_user_ppk_awal" class="{{ $field }}">
                    <option value="">-- Pilih Akun PPK --</option>
                    @php $ppkList = \App\Models\User::eligibleForPpk()->get(); @endphp
                    @foreach($ppkList as $ppkOpt)
                        <option value="{{ $ppkOpt->id_user }}">{{ $ppkOpt->nama }} ({{ $ppkOpt->jabatan ?? 'PPK' }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="{{ $label }}">Catatan Ketersediaan Anggaran</label>
                <textarea name="catatan_anggaran" rows="2" placeholder="Catatan ketersediaan pagu dan sumber dana..." class="{{ $field }}"></textarea>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan_anggaran" value="tahan" 
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-amber-500 hover:bg-amber-600">
                    Tahan (Anggaran Belum Siap)
                </button>
                <button type="submit" name="keputusan_anggaran" value="setuju" 
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-indigo-600 hover:bg-indigo-700">
                    Setujui &amp; Terbitkan Memo Anggaran
                </button>
            </div>
        </form>
    @else
        <form action="{{ route('verifikasi.perencanaan.mak') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Cek &amp; Pilih Pos Anggaran</h3>
                <span class="rounded-full bg-indigo-100 px-2.5 py-1 text-xs font-semibold text-indigo-700 whitespace-nowrap">Perencanaan</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Pos Anggaran <span class="text-rose-500">*</span></label>
                    <select name="kode_mak" required class="{{ $field }}">
                        <option value="">-- Pilih Pos Anggaran --</option>
                        @php $listMakGlobal = \App\Models\AnggaranMAK::orderBy('kode_mak')->get(); @endphp
                        @foreach($listMakGlobal as $makItem)
                            <option value="{{ $makItem->kode_mak }}" {{ $makItem->is_locked ? 'disabled' : '' }}>
                                [{{ $makItem->kode_mak }}] {{ $makItem->uraian_mak }} (Sisa: Rp {{ number_format($makItem->sisa_pagu_mak, 0, ',', '.') }})
                            </option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="{{ $label }}">Nominal Alokasi (Rp) <span class="text-rose-500">*</span></label>
                    <x-rupiah-input
                        name="nominal_alokasi"
                        :value="$pagu ?? ''"
                        min="1"
                        required
                        placeholder="Contoh: 150.000.000"
                        prefix-class="left-3 text-xs"
                        input-class="w-full rounded-lg border border-slate-300 bg-white py-2.5 pr-2.5 pl-9 text-xs font-mono text-slate-700 placeholder:text-slate-400 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 outline-none transition"
                    />
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Pilih PPK Penanggung Jawab</label>
                <select name="id_user_ppk_awal" class="{{ $field }}">
                    <option value="">-- Pilih Akun PPK --</option>
                    @php $ppkList = \App\Models\User::eligibleForPpk()->get(); @endphp
                    @foreach($ppkList as $ppkOpt)
                        <option value="{{ $ppkOpt->id_user }}">{{ $ppkOpt->nama }} ({{ $ppkOpt->jabatan ?? 'PPK' }})</option>
                    @endforeach
                </select>
            </div>

            <div>
                <label class="{{ $label }}">Catatan Ketersediaan Anggaran</label>
                <textarea name="catatan_anggaran" rows="2" placeholder="Catatan ketersediaan pagu dan sumber dana..." class="{{ $field }}"></textarea>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan_anggaran" value="tahan" class="{{ $btn }} bg-amber-500 hover:bg-amber-600">
                    Tahan (Anggaran Belum Siap)
                </button>
                <button type="submit" name="keputusan_anggaran" value="setuju" class="{{ $btn }} bg-indigo-600 hover:bg-indigo-700">
                    Setujui &amp; Terbitkan Memo Anggaran
                </button>
            </div>
        </form>
    @endif
@endif

{{-- ============ 2. WADIR 2 (Persetujuan Kegiatan Paralel Pasca-Anggaran) ============ --}}
@if($canWadir2)
    @if(isset($permohonan) && !$permohonan->canDecideByWadir2())
        @php
            $wadirDone = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'wadir_2')?->status_keputusan === 'disetujui'
                || in_array($permohonan->status_permohonan, [\App\Models\PermohonanPengadaan::STATUS_DISETUJUI, \App\Models\PermohonanPengadaan::STATUS_DIPROSES_PPBJ, \App\Models\PermohonanPengadaan::STATUS_SELESAI], true);
        @endphp
        <div class="rounded-xl border {{ $wadirDone ? 'border-emerald-200 bg-emerald-50/80' : 'border-amber-200 bg-amber-50/80' }} p-4 space-y-1.5">
            <div class="flex items-center gap-2 {{ $wadirDone ? 'text-emerald-900' : 'text-amber-800' }} font-bold text-xs">
                <svg class="size-4 {{ $wadirDone ? 'text-emerald-600' : 'text-amber-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $wadirDone ? 'M5 13l4 4L19 7' : 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z' }}"/></svg>
                {{ $wadirDone ? 'Persetujuan Wakil Direktur II Telah Selesai' : 'Persetujuan Wakil Direktur II Tidak Aktif' }}
            </div>
            <p class="text-xs {{ $wadirDone ? 'text-emerald-800' : 'text-amber-700' }} leading-relaxed">
                @if($wadirDone)
                    Persetujuan Wakil Direktur II untuk usulan ini telah dicatat sehingga formulir keputusan dikunci.
                @else
                    Usulan berada pada status <strong>{{ $statusLabel ?? $permohonan->status_permohonan }}</strong> dan tidak berada pada antrean persetujuan Wadir II.
                @endif
            </p>
        </div>
    @elseif($inAlpine)
        <div x-show="selectedItem && !canWadir2Act(selectedItem)" class="rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-1.5">
            <div class="flex items-center gap-2 text-slate-800 font-bold text-xs">
                <svg class="size-4 text-emerald-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span x-text="String(selectedItem?.status_wadir || '').toLowerCase() === 'disetujui' || ['disetujui', 'diproses_ppbj', 'selesai'].includes(String(selectedItem?.status_permohonan || '').toLowerCase()) ? 'Persetujuan Wakil Direktur II Telah Selesai' : 'Persetujuan Wakil Direktur II Tidak Aktif'"></span>
            </div>
            <p class="text-xs text-slate-600 leading-relaxed"
               x-text="String(selectedItem?.status_wadir || '').toLowerCase() === 'disetujui' || ['disetujui', 'diproses_ppbj', 'selesai'].includes(String(selectedItem?.status_permohonan || '').toLowerCase()) ? 'Persetujuan Wakil Direktur II untuk usulan ini telah dicatat sehingga formulir keputusan dikunci.' : 'Keputusan Wadir II hanya aktif saat pos anggaran telah ditetapkan oleh Bagian Perencanaan.'"></p>
        </div>
        <form x-show="canWadir2Act(selectedItem)" action="{{ route('verifikasi.wadir-2.keputusan') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Form Persetujuan Wadir 2</h3>
                <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-[#0969da] whitespace-nowrap">Persetujuan Pimpinan</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Nomor Memo Disposisi Wadir II</label>
                    <input type="text" name="nomor_memo" placeholder="025/PL3.WDIR2/PG/..." class="{{ $field }}">
                </div>
                <div>
                    <label class="{{ $label }}">Unggah Dokumen Fisik Memo Disposisi</label>
                    <input type="file" name="file_memo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="{{ $field }}">
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Catatan / Alasan Keputusan Wadir 2</label>
                <textarea name="catatan_alasan" rows="3" placeholder="Isi arahan disposisi, catatan efisiensi, atau alasan jika menolak/minta revisi..." class="{{ $field }}"></textarea>
                <p class="mt-1 text-[11px] text-slate-400">Wajib diisi jika menolak atau meminta revisi usulan.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan" value="ditolak" 
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-rose-600 hover:bg-rose-700">
                    Tolak Usulan
                </button>
                <button type="submit" name="keputusan" value="revisi" 
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-amber-500 hover:bg-amber-600">
                    Minta Revisi
                </button>
                <button type="submit" name="keputusan" value="disetujui" 
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-emerald-600 hover:bg-emerald-700">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    Setujui Pengajuan
                </button>
            </div>
        </form>
    @else
        <form action="{{ route('verifikasi.wadir-2.keputusan') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Form Persetujuan Wadir 2</h3>
                <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-[#0969da] whitespace-nowrap">Persetujuan Pimpinan</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Nomor Memo Disposisi Wadir II</label>
                    <input type="text" name="nomor_memo" placeholder="025/PL3.WDIR2/PG/..." class="{{ $field }}">
                </div>
                <div>
                    <label class="{{ $label }}">Unggah Dokumen Fisik Memo Disposisi</label>
                    <input type="file" name="file_memo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="{{ $field }}">
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Catatan / Alasan Keputusan Wadir 2</label>
                <textarea name="catatan_alasan" rows="3" placeholder="Isi arahan disposisi, catatan efisiensi, atau alasan jika menolak/minta revisi..." class="{{ $field }}"></textarea>
                <p class="mt-1 text-[11px] text-slate-400">Wajib diisi jika menolak atau meminta revisi usulan.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan" value="ditolak" class="{{ $btn }} bg-rose-600 hover:bg-rose-700">
                    Tolak Usulan
                </button>
                <button type="submit" name="keputusan" value="revisi" class="{{ $btn }} bg-amber-500 hover:bg-amber-600">
                    Minta Revisi
                </button>
                <button type="submit" name="keputusan" value="disetujui" class="{{ $btn }} bg-emerald-600 hover:bg-emerald-700">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    Setujui Pengajuan
                </button>
            </div>
        </form>
    @endif
@endif

{{-- ============ 3. PPK (Persetujuan Usulan Awal Terisolasi) ============ --}}
@if($canPpkAwal)
    @if(isset($permohonan) && empty($permohonan->id_user_ppk_awal))
        <div class="rounded-xl border border-amber-200 bg-amber-50/80 p-4 space-y-2">
            <div class="flex items-center gap-2 text-amber-800 font-bold text-xs">
                <svg class="size-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                Menunggu Penetapan Pos Anggaran &amp; Penugasan PPK
            </div>
            <p class="text-xs text-amber-700 leading-relaxed">
                Usulan ini belum diteruskan ke akun PPK Anda karena Bagian Perencanaan belum menetapkan pos anggaran dan memilih PPK yang bertugas.
            </p>
        </div>
    @elseif(isset($permohonan) && (int) $permohonan->id_user_ppk_awal !== $currentUserId)
        <div class="rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2">
            <div class="flex items-center gap-2 text-slate-700 font-bold text-xs">
                <svg class="size-4 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Ditugaskan ke Akun PPK Lain
            </div>
            <p class="text-xs text-slate-600 leading-relaxed">
                Usulan ini ditugaskan oleh Perencanaan kepada <strong>{{ $permohonan->ppkAwal->nama ?? 'PPK Terpilih' }}</strong>. Anda saat ini masuk sebagai <strong>{{ $u->nama }}</strong>, sehingga persetujuan awal hanya dapat diproses oleh PPK terkait.
            </p>
        </div>
    @elseif(isset($permohonan) && !$permohonan->canDecideByPpkAwal($currentUserId))
        @php
            $ppkDone = $permohonan->verifikasiParalel->firstWhere('role_verifikator', 'ppk')?->status_keputusan === 'disetujui'
                || in_array($permohonan->status_permohonan, [\App\Models\PermohonanPengadaan::STATUS_DISETUJUI, \App\Models\PermohonanPengadaan::STATUS_DIPROSES_PPBJ, \App\Models\PermohonanPengadaan::STATUS_SELESAI], true);
        @endphp
        <div class="rounded-xl border {{ $ppkDone ? 'border-teal-200 bg-teal-50/80' : 'border-amber-200 bg-amber-50/80' }} p-4 space-y-1.5">
            <div class="flex items-center gap-2 {{ $ppkDone ? 'text-teal-900' : 'text-amber-800' }} font-bold text-xs">
                <svg class="size-4 {{ $ppkDone ? 'text-[#087F79]' : 'text-amber-600' }}" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="{{ $ppkDone ? 'M5 13l4 4L19 7' : 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z' }}"/></svg>
                {{ $ppkDone ? 'Persetujuan Awal PPK Telah Selesai' : 'Persetujuan Awal PPK Tidak Aktif' }}
            </div>
            <p class="text-xs {{ $ppkDone ? 'text-teal-800' : 'text-amber-700' }} leading-relaxed">
                @if($ppkDone)
                    Persetujuan awal PPK untuk usulan ini telah dicatat sehingga formulir persetujuan awal dikunci.
                @else
                    Usulan berada pada status <strong>{{ $statusLabel ?? $permohonan->status_permohonan }}</strong> dan tidak berada pada antrean persetujuan awal PPK.
                @endif
            </p>
        </div>
    @elseif($inAlpine)
        <div x-show="selectedItem && !selectedItem.id_user_ppk_awal" class="rounded-xl border border-amber-200 bg-amber-50/80 p-4 space-y-2">
            <div class="flex items-center gap-2 text-amber-800 font-bold text-xs">Menunggu Penetapan Pos Anggaran &amp; Penugasan PPK</div>
            <p class="text-xs text-amber-700 leading-relaxed">Usulan ini belum memiliki PPK yang ditetapkan oleh Bagian Perencanaan.</p>
        </div>
        <div x-show="selectedItem && selectedItem.id_user_ppk_awal && Number(selectedItem.id_user_ppk_awal) !== {{ $currentUserId }}" class="rounded-xl border border-slate-200 bg-slate-50/80 p-4 space-y-2">
            <div class="flex items-center gap-2 text-slate-700 font-bold text-xs">Ditugaskan ke Akun PPK Lain</div>
            <p class="text-xs text-slate-600 leading-relaxed">Persetujuan awal usulan ini ditugaskan ke akun PPK lain sesuai penetapan Bagian Perencanaan.</p>
        </div>
        <div x-show="selectedItem && Number(selectedItem.id_user_ppk_awal) === {{ $currentUserId }} && !canPpkAwalAct(selectedItem)" class="rounded-xl border border-teal-200 bg-teal-50/80 p-4 space-y-1.5">
            <div class="flex items-center gap-2 text-teal-900 font-bold text-xs">
                <svg class="size-4 text-[#087F79]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                <span x-text="String(selectedItem?.status_ppk || '').toLowerCase() === 'disetujui' || ['disetujui', 'diproses_ppbj', 'selesai'].includes(String(selectedItem?.status_permohonan || '').toLowerCase()) ? 'Persetujuan Awal PPK Telah Selesai' : 'Persetujuan Awal PPK Tidak Aktif'"></span>
            </div>
            <p class="text-xs text-teal-800 leading-relaxed"
               x-text="String(selectedItem?.status_ppk || '').toLowerCase() === 'disetujui' || ['disetujui', 'diproses_ppbj', 'selesai'].includes(String(selectedItem?.status_permohonan || '').toLowerCase()) ? 'Persetujuan awal PPK untuk usulan ini telah dicatat sehingga formulir persetujuan awal dikunci.' : 'Persetujuan awal PPK tidak aktif pada status usulan saat ini.'"></p>
        </div>
        <form x-show="canPpkAwalAct(selectedItem)" action="{{ route('verifikasi.ppk.keputusan') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Persetujuan Awal PPK</h3>
                <span class="rounded-full bg-cyan-100 px-2.5 py-1 text-xs font-semibold text-cyan-800 whitespace-nowrap">Pejabat Pembuat Komitmen</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Nomor Memo Persetujuan PPK</label>
                    <input type="text" name="nomor_memo" placeholder="MEMO-PPK/{{ date('Y') }}/..." class="{{ $field }}">
                </div>
                <div>
                    <label class="{{ $label }}">Unggah Dokumen Fisik Memo</label>
                    <input type="file" name="file_memo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="{{ $field }}">
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Catatan / Rekomendasi PPK</label>
                <textarea name="catatan_alasan" rows="3" placeholder="Tuliskan catatan persetujuan usulan atau alasan bila menolak..." class="{{ $field }}"></textarea>
                <p class="mt-1 text-[11px] text-slate-400">Persetujuan awal PPK diperlukan sebelum usulan diteruskan ke Unit Pengadaan.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan" value="ditolak"
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-rose-600 hover:bg-rose-700">
                    Tolak Usulan
                </button>
                <button type="submit" name="keputusan" value="disetujui"
                        :disabled="!selectedItem || (!selectedItem.nomor && !selectedItem.nomor_surat)"
                        class="{{ $btn }} bg-cyan-700 hover:bg-cyan-800">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    Setujui Usulan
                </button>
            </div>
        </form>
    @else
        <form action="{{ route('verifikasi.ppk.keputusan') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_surat" {!! $nomorField !!}>

            <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
                <h3 class="font-semibold text-base text-[#213153]">Persetujuan Awal PPK</h3>
                <span class="rounded-full bg-cyan-100 px-2.5 py-1 text-xs font-semibold text-cyan-800 whitespace-nowrap">Pejabat Pembuat Komitmen</span>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="{{ $label }}">Nomor Memo Persetujuan PPK</label>
                    <input type="text" name="nomor_memo" placeholder="MEMO-PPK/{{ date('Y') }}/..." class="{{ $field }}">
                </div>
                <div>
                    <label class="{{ $label }}">Unggah Dokumen Fisik Memo</label>
                    <input type="file" name="file_memo" accept=".pdf,.jpg,.jpeg,.png,.doc,.docx" class="{{ $field }}">
                </div>
            </div>

            <div>
                <label class="{{ $label }}">Catatan / Rekomendasi PPK</label>
                <textarea name="catatan_alasan" rows="3" placeholder="Tuliskan catatan persetujuan usulan atau alasan bila menolak..." class="{{ $field }}"></textarea>
                <p class="mt-1 text-[11px] text-slate-400">Persetujuan awal PPK diperlukan sebelum usulan diteruskan ke Unit Pengadaan.</p>
            </div>

            <div class="flex flex-wrap items-center justify-end gap-2">
                <button type="submit" name="keputusan" value="ditolak" class="{{ $btn }} bg-rose-600 hover:bg-rose-700">
                    Tolak Usulan
                </button>
                <button type="submit" name="keputusan" value="disetujui" class="{{ $btn }} bg-cyan-700 hover:bg-cyan-800">
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7"/></svg>
                    Setujui Usulan
                </button>
            </div>
        </form>
    @endif
@endif
