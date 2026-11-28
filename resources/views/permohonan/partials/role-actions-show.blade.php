{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : Partial Blade orchestrator panel formulir aksi dinamis sesuai izin RBAC pada mode
              fullscreen Alpine (`permohonan/index`) maupun mode server (`permohonan/show`).
--}}
{{--
   Partial Panel Formulir Aksi Dinamis Verifikator (`permohonan.partials.role-actions-show`).

  Tujuan: mengevaluasi hak akses RBAC dan mode Alpine vs server lalu merender partial formulir
          verifikator awal (Perencanaan/Wadir2/PPK) dan tautan unit pelaksana hilir.
  Parameter Opsional: `$nomorSurat` (string), `$pagu` (float|string), `$statusLabel` (string).
  Nilai kembali: Formulir tindakan sesuai izin peran tanpa menampilkan form verifikasi ke peran baca-saja.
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
    @include('permohonan.partials.role-actions-initial-verifiers')

    @include('permohonan.partials.role-actions-downstream-links')
</div>
