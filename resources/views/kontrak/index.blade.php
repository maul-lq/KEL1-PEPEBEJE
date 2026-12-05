{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini buat untuk halaman terpadu Reviu Dokumen dan Kontrak SPK yang
              mengorkestrasi tab reviu PP/PPK, tab penerbitan SPK PPBJ, serta direktori kontrak
              melalui partial masing-masing tab berdasarkan hak akses RBAC aktif.
--}}
@extends('layouts.app')

@section('title', 'Reviu Dokumen & Kontrak Pengadaan - SIM-PBJ PNJ')

{{--
   Seksi Konten Halaman Reviu Dokumen & Kontrak SPK (`kontrak.index`).

  Tujuan: menurunkan daftar tab yang diperbolehkan serta memetakan paket siap SPK menjadi
          JSON `kontrakConfig` untuk komponen Alpine `kontrakManager` agar prefill HPS dan vendor
          berlangsung instan tanpa script inline di Blade.
  Parameter (Data dari KontrakSPKController):
    - `$paketReviu`, `$paketReviuAksi`, `$paketSiapSpk`, `$paketList`, `$kontrakList`.
  Nilai kembali: Halaman HTML terpadu modul reviu teknis PP/PPK dan kontrak perikatan.
  Contoh pemanggilan: `return view('kontrak.index', compact(...));`
--}}
@section('content')
@php
    $authUser = Auth::user();
    $canReviuPp = $authUser?->hasPermission('reviu.pp') ?? false;
    $canReviuPpk = $authUser?->hasPermission('reviu.ppk') ?? false;
    $canMonitorPp = $authUser?->canMonitorPp() ?? false;
    $canCreateSpk = $authUser?->hasPermission('spk.create') ?? false;
    $canUnduhPdf = $authUser?->hasPermission('dokumen.unduh_pdf') ?? false;
    $hasViewAllPaket = $authUser?->hasPermission('paket.view_all') ?? false;

    $canTabReviu = $canReviuPp || $canReviuPpk || $canMonitorPp;
    $canTabSpk = $canCreateSpk;
    $canTabDaftar = true;

    // memprioritaskan tab reviu saat PP/PPK membuka halaman, atau tab SPK bagi PPBJ tanpa hak reviu.
    $defaultTab = 'daftar';
    if ($canReviuPp || $canReviuPpk) {
        $defaultTab = 'reviu';
    } elseif ($canTabSpk) {
        $defaultTab = 'spk';
    } elseif ($canTabReviu) {
        $defaultTab = 'reviu';
    }

    $allowedTabs = array_values(array_filter([
        $canTabReviu ? 'reviu' : null,
        $canTabSpk ? 'spk' : null,
        $canTabDaftar ? 'daftar' : null,
    ]));

    $requestedTab = request('tab');
    if (! $requestedTab) {
        if ((old('from_tab_spk') || old('kode_paket') || old('nomor_kontrak_spk') || $errors->has('file_spk')) && $canTabSpk) {
            $requestedTab = 'spk';
        } elseif (old('nomor_paket') && ($canReviuPp || $canReviuPpk)) {
            $requestedTab = 'reviu';
        }
    }
    $initialTab = in_array($requestedTab, $allowedTabs, true) ? $requestedTab : $defaultTab;

    $paketReviuAksiList = $paketReviuAksi ?? $paketReviu;
    $paketSiapSpkList = $paketSiapSpk ?? $paketList->filter(
        fn ($pkt) => (float) ($pkt->nilai_hps ?: $pkt->alokasi_pagu_paket) > 50000000
            && ! $pkt->kontrakSpk
            && in_array($pkt->status_paket, [
                \App\Models\PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
                \App\Models\PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
                'reviu_dokumen_disetujui',
                'disetujui',
            ], true)
    );
    $paketSiapSpkMap = $paketSiapSpkList->mapWithKeys(fn ($pkt) => [
        $pkt->nomor_paket => [
            'hps' => (float) ($pkt->nilai_hps ?: $pkt->alokasi_pagu_paket),
            'nilai_default' => (float) ($pkt->nominal_harga_akhir ?: ($pkt->nilai_hps ?: $pkt->alokasi_pagu_paket)),
            'vendor' => $pkt->vendor?->nama_vendor ?? '',
        ],
    ])->all();

    $kontrakConfig = [
        'activeTab' => $initialTab,
        'selectedStatusReviu' => ($canReviuPpk && ! $canReviuPp) ? 'disetujui' : 'terverifikasi_pp',
        'spkSelectedPaket' => old('kode_paket', ''),
        'spkPaketMap' => (object) $paketSiapSpkMap,
        'spkNilaiKontrak' => old('nilai_kontrak', ''),
        'spkNamaVendor' => old('nama_vendor', ''),
        'spkSifatKontrak' => old('sifat_kontrak', 'lump_sum'),
    ];
@endphp
<div
    x-data="kontrakManager"
    data-config="{{ json_encode($kontrakConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    class="space-y-6"
>

    {{-- 1. Stepper 8 Siklus --}}
    <x-stepper-8-siklus :currentStep="5" status="kontrak" />

    {{-- 2. Header & KPI Metrik --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Reviu Dokumen &amp; Kontrak Pengadaan</h1>
            </div>

            {{-- Role Badge Indicator --}}
            <div class="shrink-0">
                @if($canReviuPpk && ! $canCreateSpk && ! $canReviuPp)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-purple-50 text-purple-700 border border-purple-200 text-xs font-bold">
                        <span class="size-2 rounded-full bg-purple-600"></span>
                        {{ $authUser?->roleEntity?->label ?? 'PPK' }}: {{ $authUser?->nama }}{{ $hasViewAllPaket ? '' : ' (Tugas Saya)' }}
                    </span>
                @elseif($canReviuPp && ! $canCreateSpk)
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-amber-50 text-amber-800 border border-amber-200 text-xs font-bold">
                        <span class="size-2 rounded-full bg-amber-600"></span>
                        {{ $authUser?->roleEntity?->label ?? 'Pejabat Pengadaan' }}: {{ $authUser?->nama }}
                    </span>
                @else
                    <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-blue-50 text-[#0969da] border border-blue-200 text-xs font-bold">
                        <span class="size-2 rounded-full bg-[#0969da]"></span>
                        {{ $authUser?->roleEntity?->label ?? 'PENGGUNA' }}
                    </span>
                @endif
            </div>
        </div>
    </div>

    {{-- 3. Top 4-Card KPI Stat Row --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            title="Total Kontrak Diterbitkan"
            :value="$stats['total_spk'] ?? $kontrakList->total()"
            icon="document"
            color="navy"
            subtitle="Total kontrak sah"
        />

        <x-stat-card
            title="Antrean Reviu Dokumen"
            :value="$stats['antrean_reviu'] ?? $paketReviu->count()"
            icon="bell"
            color="amber"
            badge="Tindak Lanjut"
            badgeColor="bg-amber-50 text-amber-700 border-amber-200"
            subtitle="Menunggu reviu Pejabat Pengadaan &amp; PPK"
        />

        <x-stat-card
            title="Paket Siap Kontrak"
            :value="$stats['siap_spk'] ?? 0"
            icon="check"
            color="blue"
            badge="Siap Kontrak"
            badgeColor="bg-blue-50 text-[#0969da] border-blue-200"
            subtitle="Reviu teknis disetujui"
        />

        <x-stat-card
            title="Akumulasi Nilai Kontrak"
            :value="'Rp ' . number_format($stats['total_nilai'] ?? 0, 0, ',', '.')"
            icon="wallet"
            color="emerald"
            subtitle="Total nilai kontrak aktif"
        />
    </div>

    {{-- Alert Error Validasi --}}
    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
            <p class="font-bold mb-1">Periksa kembali isian formulir:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 4. Interactive Tab Bar --}}
    <div class="rounded-2xl bg-white p-2 shadow-sm border border-slate-200/80 flex flex-wrap gap-2">
        @if($canTabReviu)
            <button
                type="button"
                @click="activeTab = 'reviu'"
                :class="activeTab === 'reviu' ? 'bg-[#213153] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition inline-flex items-center gap-2"
            >
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                <span>1. Review Dokumen Pengadaan {{ $canMonitorPp && ! $canReviuPp && ! $canReviuPpk ? '(Monitoring PP & PPK)' : '(PP & PPK)' }}</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="activeTab === 'reviu' ? 'bg-white/20 text-white' : 'bg-amber-100 text-amber-800'">
                    {{ $paketReviu->count() }}
                </span>
            </button>
        @endif

        @if($canTabSpk)
            <button
                type="button"
                @click="activeTab = 'spk'"
                :class="activeTab === 'spk' ? 'bg-[#0969da] text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition inline-flex items-center gap-2"
            >
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M11 5H6a2 2 0 00-2 2v11a2 2 0 002 2h11a2 2 0 002-2v-5m-1.414-9.414a2 2 0 112.828 2.828L11.828 15H9v-2.828l8.586-8.586z"/></svg>
                <span>2. Terbitkan Kontrak Kerja</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="activeTab === 'spk' ? 'bg-white/20 text-white' : 'bg-blue-100 text-[#0969da]'">
                    {{ $stats['siap_spk'] ?? 0 }}
                </span>
            </button>
        @endif

        @if($canTabDaftar)
            <button
                type="button"
                @click="activeTab = 'daftar'"
                :class="activeTab === 'daftar' ? 'bg-slate-800 text-white shadow-sm' : 'text-slate-600 hover:bg-slate-50'"
                class="px-4 py-2.5 rounded-xl text-xs font-bold transition inline-flex items-center gap-2"
            >
                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M4 6h16M4 10h16M4 14h16M4 18h16"/></svg>
                <span>3. Daftar Kontrak Diterbitkan</span>
                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold"
                      :class="activeTab === 'daftar' ? 'bg-white/20 text-white' : 'bg-slate-100 text-slate-700'">
                    {{ $kontrakList->total() }}
                </span>
            </button>
        @endif
    </div>

    {{-- 5. Konten Masing-Masing Tab --}}
    @include('kontrak.partials.index-tab-reviu')
    @include('kontrak.partials.index-tab-spk')
    @include('kontrak.partials.index-tab-daftar')

</div>
@endsection
