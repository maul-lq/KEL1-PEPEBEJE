{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini susun untuk antarmuka persetujuan dokumen pengadaan tahap 4 khusus
              akun PPK penanggung jawab paket, memuat KPI serta mengorkestrasi partial daftar
              antrean putusan dan tabel riwayat keputusan sebelumnya.
--}}
@extends('layouts.app')

@section('title', 'Persetujuan Dokumen Pengadaan (PPK) - SIM-PBJ PNJ')

{{--
   Seksi Konten Antrean Persetujuan Dokumen PPK (`ppk.persetujuan-dokumen`).

  Tujuan: menampilkan ringkasan antrean PPK login dan merangkai partial daftar kartu putusan
          serta riwayat keputusan yang telah disahkan atau dikembalikan.
  Parameter (Data dari KontrakSPKController):
    - `$paketAntrean` (Collection<PaketPengadaan>): Paket khusus milik PPK login yang siap diputuskan.
    - `$riwayatDisetujui`, `$riwayatDitolak` (Collection): Riwayat putusan PPK terkait.
  Nilai kembali: Halaman HTML antrean reviu dokumen teknis oleh PPK terisolasi.
  Contoh pemanggilan: `return view('ppk.persetujuan-dokumen', compact(...));`
--}}
@section('content')
<div class="mx-auto max-w-[1650px] space-y-6">

    <!-- 1. HEADER HALAMAN & ROLE PILL -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2.5">
                <span class="rounded-lg bg-teal-100 text-[#087F79] px-2.5 py-1 text-xs font-bold font-mono">Tahap 4 &bull; Persetujuan PPK</span>
                <h1 class="text-2xl md:text-3xl font-extrabold tracking-tight text-[#213153]">
                    Persetujuan Dokumen Pengadaan (PPK)
                </h1>
            </div>
        </div>

        <div class="flex items-center gap-2">
            <span class="inline-flex items-center gap-1.5 rounded-full bg-teal-50 border border-teal-200/80 px-3.5 py-1 text-xs font-bold text-[#087F79]">
                <span class="size-2 rounded-full bg-[#087F79] animate-pulse"></span>
                {{ Auth::user()->nama }} &bull; PPK Penanggung Jawab
            </span>
        </div>
    </div>

    <!-- 2. STEPPER SIKLUS PENGADAAN (TAHAP 4: REVIEW & PERSETUJUAN DOKUMEN) -->
    <x-stepper-8-siklus :currentStep="4" status="reviu_dokumen" />

    <!-- 3. KPI STAT CARDS -->
    <div class="grid gap-4 sm:grid-cols-3">
        <x-stat-card title="Antrean Reviu Dokumen"
                     :value="$paketAntrean->count()"
                     subtitle="Menunggu persetujuan Anda"
                     color="amber" />

        <x-stat-card title="Dokumen Telah Disetujui"
                     :value="$riwayatDisetujui->count()"
                     subtitle="Diteruskan ke Unit Pengadaan"
                     color="emerald" />

        <x-stat-card title="Dikembalikan ke Unit Pengadaan"
                     :value="$riwayatDitolak->count()"
                     subtitle="Perlu perbaikan"
                     color="rose" />
    </div>

    @include('ppk.partials.persetujuan-antrean-list')
    @include('ppk.partials.persetujuan-riwayat-tables')

</div>
@endsection
