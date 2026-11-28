{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial kartu tautan tindak lanjut peran hilir (PPK Dokumen Paket, Unit Pengadaan,
              Monitor PP, Pejabat Pengadaan, Perlengkapan, Keuangan) serta status baca-saja pemohon.
--}}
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
