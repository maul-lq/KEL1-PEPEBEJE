{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View utama SPA Riwayat Aktivitas dan Laporan Keuangan modular berbasis RBAC
              yang menyatukan partial header, tab riwayat, filter laporan, dan tabel KPI.
--}}
@extends('layouts.app')

@section('title', 'Riwayat dan Laporan - SIM-PBJ Politeknik Negeri Jakarta')

{{--
   Seksi Konten Halaman Riwayat dan Laporan Terpadu (`laporan.index`).

  Tujuan: membungkus konfigurasi SSR awal dari `LaporanModularService` ke `data-config` untuk
          diambil komponen Alpine `laporanApp` lalu merender partial tab Riwayat dan Laporan.
  Parameter (Data dari LaporanController):
    - `$activeTab`, `$riwayatList`, `$modularPayload`, `$canDownload`, `$userUnitCode`, `$tahun`, `$bulan`, `$kodeUnit`.
  Nilai kembali: Halaman HTML SPA interaktif riwayat audit dan rekap laporan modular RBAC.
  Contoh pemanggilan: `return view('laporan.index', compact(...));`
--}}
@section('content')
@php
    $laporanConfig = [
        'initialTab' => $activeTab,
        'riwayatData' => $riwayatList,
        'modularPayload' => $modularPayload,
        'canDownload' => (bool) $canDownload,
        'userUnitCode' => (string) ($userUnitCode ?? ''),
        'userUnitName' => (string) ($userUnitName ?? ''),
        'endpointUrl' => route('laporan.index'),
        'pdfUrl' => route('laporan.unduh.pdf'),
        'csvUrl' => route('laporan.unduh.csv'),
        'defaultYear' => (string) date('Y'),
        'currentYear' => $tahun !== '' ? (string) $tahun : 'all',
        'currentMonth' => (string) ($bulan ?? ''),
        'currentUnit' => (string) ($kodeUnit ?? ''),
        'currentStatus' => (string) ($modularPayload['filters_applied']['status'] ?? ''),
        'currentRoleFilter' => (string) ($modularPayload['filters_applied']['role_filter'] ?? ''),
        'currentSearch' => (string) ($modularPayload['filters_applied']['q'] ?? ''),
    ];
@endphp

<div 
    x-data="laporanApp"
    data-config="{{ json_encode($laporanConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    class="mx-auto max-w-[1780px] space-y-6 pb-12"
>
    @include('laporan.partials.header-tabs')

    @include('laporan.partials.riwayat-tab')

    {{-- ===================================================================== --}}
    {{-- TAB 2 CONTENT: LAPORAN (FIGMA 526:3083)                                --}}
    {{-- ===================================================================== --}}
    <div x-show="activeTab === 'laporan'" x-cloak class="space-y-6">
        @include('laporan.partials.laporan-tab-filters')

        @include('laporan.partials.laporan-kpi-and-table')
    </div>
</div>
@endsection
