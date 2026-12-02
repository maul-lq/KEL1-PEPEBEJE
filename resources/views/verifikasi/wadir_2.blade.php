{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini disusun untuk antarmuka Disposisi Eksekutif Wakil Direktur II
              dalam mengevaluasi alokasi anggaran dan penetapan PPK dari Bagian Perencanaan
              lalu mendelegasikan daftar antrean dan form keputusan ke partial terkait.
--}}
@extends('layouts.app')

@section('title', 'Verifikasi Eksekutif Wadir 2 - SIM-PBJ PNJ')

{{--
   Seksi Konten Disposisi Eksekutif Wakil Direktur II (`verifikasi.wadir_2`).

  Tujuan: menampilkan ringkasan statistik antrean Wadir II serta merangkai daftar kartu usulan
          dan blok keputusan 3 opsi melalui `wadir2-antrean-list`.
  Parameter (Data dari VerifikasiParalelController::verifikasiWadir2):
    - `$permohonanAntrean` (Collection<PermohonanPengadaan>): Daftar usulan yang menunggu putusan Wadir II.
  Nilai kembali: Halaman HTML workspace keputusan eksekutif Wakil Direktur II.
  Contoh pemanggilan: `return view('verifikasi.wadir_2', compact('permohonanAntrean'));`
--}}
@section('content')
<div class="mx-auto max-w-[1650px] space-y-6">

    @if($errors->any())
        <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-xs">
            <ul class="list-disc list-inside space-y-1 text-xs font-medium">
                @foreach($errors->all() as $errorMessage)
                    <li>{{ $errorMessage }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <!-- 1. HEADER HALAMAN & ROLE PILL (Figma 565:20075) -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                    Disposisi Eksekutif Wakil Direktur II
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-indigo-50 border border-indigo-200/80 px-3.5 py-1 text-xs font-bold text-indigo-800">
                <span class="size-2 rounded-full bg-indigo-600 animate-pulse"></span>
                {{ Auth::user()?->roleEntity?->label ?? 'Wakil Direktur II' }}
            </span>
        </div>
    </div>

    <!-- 2. STEPPER SIKLUS PENGADAAN (TAHAP 2: VERIFIKASI PARALEL) -->
    <x-stepper-8-siklus :currentStep="2" status="reviu_paralel" />

    <!-- 3. KPI STAT CARDS -->
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card title="Antrean Disposisi"
                     :value="$permohonanAntrean->count()"
                     subtitle="Menunggu persetujuan"
                     color="navy" />

        <x-stat-card title="Telah Disetujui"
                     :value="\App\Models\VerifikasiParalel::where('role_verifikator', 'wadir_2')->where('status_keputusan', 'disetujui')->whereHas('permohonan', fn ($q) => $q->withoutArchived())->count()"
                     subtitle="Diteruskan ke Unit Pengadaan"
                     color="emerald" />

        <x-stat-card title="Ditolak / Diminta Revisi"
                     :value="\App\Models\VerifikasiParalel::where('role_verifikator', 'wadir_2')->whereIn('status_keputusan', ['ditolak', 'revisi'])->whereHas('permohonan', fn ($q) => $q->withoutArchived())->count()"
                     subtitle="Dikembalikan ke unit"
                     color="rose" />
    </div>

    <!-- 4. DAFTAR ANTREAN PERMOHONAN -->
    @include('verifikasi.partials.wadir2-antrean-list')

</div>
@endsection
