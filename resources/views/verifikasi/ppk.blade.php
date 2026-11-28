{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini buat untuk halaman Persetujuan Awal Usulan Pengadaan bagi akun
              PPK yang dipilih Perencanaan (isolasi 4 akun PPK), memuat KPI dan mendelegasikan
              daftar antrean serta form persetujuan/penolakan awal ke partial terkait.
--}}
@extends('layouts.app')

@section('title', 'Persetujuan Awal Usulan PPK - SIM-PBJ PNJ')

{{--
   Seksi Konten Antrean Persetujuan Awal PPK (`verifikasi.ppk`).

  Tujuan: membatasi tampilan usulan hanya untuk `id_user_ppk_awal` yang cocok dengan akun PPK
          login dan mengorkestrasi partial `ppk-antrean-list`.
  Parameter (Data dari VerifikasiParalelController::verifikasiPpk):
    - `$permohonanAntrean` (Collection<PermohonanPengadaan>): Antrean surat ditugaskan ke PPK login.
  Nilai kembali: Halaman HTML daftar antrean persetujuan awal PPK dengan form putusan terisolasi.
  Contoh pemanggilan: `return view('verifikasi.ppk', compact('permohonanAntrean'));`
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

    <!-- 1. HEADER HALAMAN & ROLE PILL -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                    Persetujuan Awal Usulan Pengadaan (PPK)
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 border border-teal-200/80 px-3.5 py-1 text-xs font-bold text-[#087F79]">
                <span class="size-2 rounded-full bg-[#087F79] animate-pulse"></span>
                {{ Auth::user()->nama }} &bull; PPK Terpilih
            </span>
        </div>
    </div>

    <!-- 2. STEPPER SIKLUS PENGADAAN (TAHAP 2: VERIFIKASI BERANTAI) -->
    <x-stepper-8-siklus :currentStep="2" status="reviu_paralel" />

    <!-- 3. KPI STAT CARDS -->
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card title="Antrean Persetujuan PPK"
                     :value="$permohonanAntrean->count()"
                     subtitle="Menunggu persetujuan Anda"
                     color="teal" />

        <x-stat-card title="Telah Disetujui PPK"
                     :value="\App\Models\VerifikasiParalel::where('role_verifikator', 'ppk')->where('id_user', Auth::id())->where('status_keputusan', 'disetujui')->count()"
                     subtitle="Disetujui akun ini"
                     color="emerald" />

        <x-stat-card title="Ditolak / Dikembalikan"
                     :value="\App\Models\VerifikasiParalel::where('role_verifikator', 'ppk')->where('id_user', Auth::id())->where('status_keputusan', 'ditolak')->count()"
                     subtitle="Usulan tidak dilanjutkan"
                     color="rose" />
    </div>

    <!-- 4. DAFTAR ANTREAN PERMOHONAN -->
    @include('verifikasi.partials.ppk-antrean-list')

</div>
@endsection
