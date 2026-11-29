{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade workspace Subbagian Perencanaan PNJ yang merangkai KPI DIPA dan partial antrean MAK, split MAK, serta katalog MAK.
--}}
@extends('layouts.app')

@section('title', 'Verifikasi Anggaran - Subbagian Perencanaan PNJ')

{{--
   Seksi Konten Verifikasi Anggaran & Pengelolaan MAK (`verifikasi.perencanaan`).

  Tujuan: Menyajikan KPI pagu/sisa MAK dan merangkai antrean pemilihan pos anggaran, pemecahan (split) MAK,
          serta katalog rekening MAK DIPA melalui partial terpisah.
  Parameter (Data dari VerifikasiParalelController::verifikasiPerencanaan):
    - `$permohonanAntrean`, `$permohonanSudahMak`, `$makList`, `$ppkUsers`.
  Nilai kembali: Halaman HTML pusat manajemen alokasi anggaran MAK DIPA Bagian Perencanaan.
  Contoh pemanggilan: `return view('verifikasi.perencanaan', compact(...));`
--}}
@section('content')
<div class="mx-auto max-w-[1650px] space-y-8">

    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-xs">
            <ul class="list-disc list-inside space-y-1 text-xs font-medium">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                    Verifikasi Anggaran &amp; Pagu
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 border border-teal-200/80 px-3.5 py-1 text-xs font-bold text-teal-800">
                <span class="size-2 rounded-full bg-teal-600 animate-pulse"></span>
                {{ Auth::user()?->roleEntity?->label ?? 'Bagian Perencanaan' }}
            </span>
        </div>
    </div>

    <x-stepper-8-siklus :currentStep="2" status="reviu_paralel" />

    <div class="grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat-card title="Total Pagu Anggaran"
                     :value="'Rp ' . number_format($makList->sum('pagu_anggaran'), 0, ',', '.')"
                     subtitle="Pagu anggaran tahun ini"
                     color="blue" />

        <x-stat-card title="Sisa Pagu Bebas"
                     :value="'Rp ' . number_format($makList->sum('sisa_pagu_mak'), 0, ',', '.')"
                     subtitle="Siap dialokasikan"
                     color="teal" />

        <x-stat-card title="Antrean Usulan Menunggu"
                     :value="$permohonanAntrean->count()"
                     subtitle="Menunggu cek anggaran"
                     color="amber" />

        <x-stat-card title="Anggaran Ditahan"
                     :value="\App\Models\PermohonanPengadaan::where('status_anggaran', 'hold')->count()"
                     subtitle="Pagu belum mencukupi"
                     color="rose" />
    </div>

    @include('verifikasi.partials.perencanaan-antrean')
    @include('verifikasi.partials.perencanaan-split-mak')
    @include('verifikasi.partials.perencanaan-katalog-mak')

</div>
@endsection
