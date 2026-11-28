{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : Partial Blade ini merender panel formulir aksi dinamis sesuai izin
              RBAC pada mode fullscreen Alpine (`permohonan/index`) maupun mode server (`permohonan/show`).
--}}
{{--
   Partial Panel Formulir Aksi Dinamis Verifikator (`permohonan.partials.role-actions-show`).

  Tujuan: menukar binding input tersembunyi `nomor_surat` secara otomatis antara binding
          reaktif Alpine (`:value="selectedItem..."`) dan nilai statis server (`$nomorSurat`) agar
          satu template formulir melayani halaman indeks maupun detail tanpa duplikasi kode.
  Parameter Opsional: `$nomorSurat` (string), `$pagu` (float|string), `$statusLabel` (string).
  Nilai kembali: Formulir tindakan sesuai izin peran (Perencanaan, Wadir II, PPK awal, atau tautan modul) tanpa menampilkan form verifikasi ke peran baca-saja.
  Contoh pemanggilan: `@include('permohonan.partials.role-actions-show', ['nomorSurat' => $permohonan->nomor_surat, 'pagu' => $permohonan->estimasi_total_pagu])`
--}}
@php
    // bedakan mode Alpine vs mode server lewat keberadaan $nomorSurat agar partial ini aman dipakai di dua halaman berbeda.
    $u = auth()->user();
    $inAlpine   = !isset($nomorSurat);
    $nomorField = $inAlpine
        ? ':value="selectedItem ? (selectedItem.nomor_surat || selectedItem.nomor) : \'\'"'
        : 'value="' . e($nomorSurat) . '"';
    $paguField  = $inAlpine
        ? ':value="selectedItem ? (selectedItem.pagu || selectedItem.anggaran_diajukan || selectedItem.estimasi_total_pagu || \'\') : \'\'"'
        : 'value="' . e($pagu ?? '') . '"';

    // mengevaluasi hak akses murni berbasis izin RBAC agar peran kustom maupun gabungan bekerja konsisten.
    $canWadir2      = $u && $u->hasPermission('verifikasi.wadir_2_decide') && \Illuminate\Support\Facades\Route::has('verifikasi.wadir-2.keputusan');
    $canPerencanaan = $u && $u->hasPermission('anggaran.mak_alokasi') && \Illuminate\Support\Facades\Route::has('verifikasi.perencanaan.mak');
    $canPpkAwal     = $u && $u->hasPermission('verifikasi.ppk_approve') && \Illuminate\Support\Facades\Route::has('verifikasi.ppk.keputusan');
    $canPpkDokumen  = $u && $u->hasPermission('reviu.ppk') && \Illuminate\Support\Facades\Route::has('ppk.persetujuan-dokumen.index');
    $canPpbj        = $u && $u->hasPermission('paket.create');
    $canMonitorPp   = $u && $u->canMonitorPp();
    $canPp          = $u && $u->hasPermission('reviu.pp');
    $canPerlengkapan= $u && $u->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign']);
    $canKeuangan    = $u && $u->hasAnyPermission(['pembayaran.pencairan_sp2d', 'pembayaran.spp_terbitkan']);

    $hasAnyActionSection = $canWadir2 || $canPerencanaan || $canPpkAwal || $canPpkDokumen || $canPpbj || $canMonitorPp || $canPp || $canPerlengkapan || $canKeuangan;
    $currentUserId = (int) ($u?->id_user ?? 0);

    $field = 'w-full rounded-lg border border-slate-300 bg-white p-2.5 text-xs text-slate-700 placeholder:text-slate-400 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 outline-none transition';
    $label = 'block text-xs font-semibold text-slate-600 mb-1';
    $btn   = 'inline-flex items-center justify-center gap-1.5 h-10 px-4 rounded-lg text-white font-semibold text-xs shadow-sm transition-colors cursor-pointer';
@endphp

<div class="space-y-6">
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
                    <input type="number" name="nominal_alokasi" required step="0.01" {!! $paguField !!} class="{{ $field }}">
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
                    <input type="number" name="nominal_alokasi" required step="0.01" {!! $paguField !!} class="{{ $field }}">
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

{{-- ============ 4. PPK DOKUMEN PAKET (Reviu & Persetujuan Paket) ============ --}}
@if($canPpkDokumen)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Persetujuan Dokumen Paket Pengadaan</h3>
            <span class="rounded-full bg-cyan-100 px-2.5 py-1 text-xs font-semibold text-cyan-800 whitespace-nowrap">Dokumen Paket</span>
        </div>
        <p class="text-xs text-slate-500 leading-relaxed">
            Tinjau kelengkapan dokumen paket yang disusun Unit Pengadaan atau Pejabat Pengadaan sebelum masuk ke penandatanganan kontrak.
        </p>
        <div class="flex justify-end">
            <a href="{{ route('ppk.persetujuan-dokumen.index') }}" class="{{ $btn }} bg-cyan-700 hover:bg-cyan-800">
                Buka Persetujuan Dokumen PPK
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
@endif

{{-- ============ 5. UNIT PENGADAAN (Registrasi Paket Pengadaan) ============ --}}
@if($canPpbj)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Paket Pengadaan</h3>
            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-[#0969da] whitespace-nowrap">Unit Pengadaan</span>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Terima usulan yang telah disetujui pimpinan untuk dibuat menjadi paket pengadaan, penentuan perkiraan harga, dan penugasan pelaksana.
        </p>

        <div class="flex flex-wrap items-center justify-end gap-2">
            @if($inAlpine)
                <a x-show="canRegisterPaketAct(selectedItem)"
                   :href="'/paket-pengadaan/create?selected=' + encodeURIComponent(selectedItem ? (selectedItem.nomor_surat || selectedItem.nomor) : '')"
                   class="{{ $btn }} bg-[#0969da] hover:bg-blue-700">
                    Buat Paket Pengadaan Baru
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </a>
                <a x-show="!canRegisterPaketAct(selectedItem)"
                   href="{{ route('paket.index') }}"
                   class="{{ $btn }} bg-slate-600 hover:bg-slate-700">
                    Buka Daftar Paket Pengadaan
                    <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                </a>
            @else
                @php
                    $bisaDaftarPaket = isset($permohonan)
                        && in_array(strtolower((string) ($permohonan->status_permohonan ?? $permohonan->status)), ['disetujui', 'diproses_ppbj'], true)
                        && $permohonan->paketPengadaan()->doesntExist();
                @endphp
                @if($bisaDaftarPaket)
                    <a href="{{ route('paket.create', ['selected' => $nomorSurat ?? '']) }}" class="{{ $btn }} bg-[#0969da] hover:bg-blue-700">
                        Buat Paket Pengadaan Baru
                        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </a>
                @else
                    <a href="{{ route('paket.index') }}" class="{{ $btn }} bg-slate-600 hover:bg-slate-700">
                        Buka Daftar Paket Pengadaan
                        <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                    </a>
                @endif
            @endif
        </div>
    </div>
@endif

{{-- ============ 6. PEMANTAU PEJABAT PENGADAAN ============ --}}
@if($canMonitorPp)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Pantau Pejabat Pengadaan</h3>
            <span class="rounded-full bg-purple-100 px-2.5 py-1 text-xs font-semibold text-purple-700 whitespace-nowrap">Pemantauan</span>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Pantau pemeriksaan dokumen teknis, negosiasi harga penyedia, dan progres belanja Pejabat Pengadaan.
        </p>

        <div class="flex justify-end">
            <a href="{{ route('monitor-pp.index') }}" class="{{ $btn }} bg-purple-700 hover:bg-purple-800">
                Pantau Pejabat Pengadaan
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
@endif

{{-- ============ 7. PEJABAT PENGADAAN (Reviu Teknis & Negosiasi Harga) ============ --}}
@if($canPp)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Reviu Teknis &amp; Negosiasi Harga</h3>
            <span class="rounded-full bg-amber-100 px-2.5 py-1 text-xs font-semibold text-amber-700 whitespace-nowrap">Pejabat Pengadaan</span>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Periksa spesifikasi teknis, evaluasi penyedia, dan lakukan negosiasi harga paket pengadaan hingga Rp 200 Juta.
        </p>

        <div class="flex justify-end">
            <a href="{{ route('kontrak.index', ['tab' => 'reviu']) }}" class="{{ $btn }} bg-amber-600 hover:bg-amber-700">
                Buka Pemeriksaan
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
@endif

{{-- ============ 8. PERLENGKAPAN (Penerimaan Barang) ============ --}}
@if($canPerlengkapan)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Penerimaan Barang</h3>
            <span class="rounded-full bg-blue-100 px-2.5 py-1 text-xs font-semibold text-[#0969da] whitespace-nowrap">Bagian Perlengkapan</span>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Periksa kesesuaian fisik kiriman barang dari penyedia, unggah foto bukti, dan buat bukti serah terima barang.
        </p>

        <div class="flex justify-end">
            <a href="{{ route('penerimaan.index') }}" class="{{ $btn }} bg-[#0969da] hover:bg-blue-700">
                Buka Modul Penerimaan
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
@endif

{{-- ============ 9. KEUANGAN (Tagihan & Pembayaran) ============ --}}
@if($canKeuangan)
    <div class="space-y-4">
        <div class="flex items-center justify-between gap-3 border-b border-slate-100 pb-3">
            <h3 class="font-semibold text-base text-[#213153]">Tagihan &amp; Pembayaran</h3>
            <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-xs font-semibold text-emerald-700 whitespace-nowrap">Bagian Keuangan</span>
        </div>

        <p class="text-xs text-slate-500 leading-relaxed">
            Verifikasi kelengkapan bukti serah terima, terbitkan perintah bayar, dan catat pencairan dana.
        </p>

        <div class="flex justify-end">
            <a href="{{ route('pembayaran.index') }}" class="{{ $btn }} bg-emerald-600 hover:bg-emerald-700">
                Buka Modul Pembayaran
                <svg class="size-3.5" fill="none" stroke="currentColor" stroke-width="2.5" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
            </a>
        </div>
    </div>
@endif

{{-- ============ 10. PEMOHON / PEMANTAU BACA-SAJA: INFO STATUS ============ --}}
@if(!$hasAnyActionSection)
    <div class="flex items-center justify-between gap-3 p-3.5 rounded-xl bg-blue-50/70 border border-blue-100">
        <div class="flex items-center gap-2.5 min-w-0">
            <div class="size-8 rounded-full bg-[#0969da] text-white flex items-center justify-center shrink-0">
                <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
            </div>
            <div class="min-w-0">
                <h4 class="font-semibold text-xs text-[#213153]">Status Pengajuan Saat Ini</h4>
                <p class="text-[11px] text-slate-500">Berkas sedang diproses.</p>
            </div>
        </div>

        @if($inAlpine)
            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#0969da] border border-blue-200 shadow-sm whitespace-nowrap"
                  x-text="selectedItem ? statusMeta(selectedItem.statusRaw).label : 'Diproses'"></span>
        @else
            <span class="rounded-full bg-white px-3 py-1 text-xs font-semibold text-[#0969da] border border-blue-200 shadow-sm whitespace-nowrap">
                {{ $statusLabel ?? 'Diproses' }}
            </span>
        @endif
    </div>
@endif
</div>
