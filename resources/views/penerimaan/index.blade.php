{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini rancang untuk halaman Penerimaan & Serah Terima Barang (Unit
              Perlengkapan & BMN) memuat KPI aset barang/modal dan mengorkestrasi partial
              formulir pemeriksaan fisik serta daftar BAST beserta lightbox dokumentasi foto.
--}}
@extends('layouts.app')

@section('title', 'Penerimaan & Serah Terima Barang - Unit Perlengkapan PNJ')

{{--
   Seksi Konten Pemeriksaan Fisik & Penerbitan BAST (`penerimaan.index`).

  Tujuan: mengikat komponen `lightboxViewer` di level halaman dan merangkai partial formulir
          inspeksi fisik serta tabel BAST beserta pratinjau fotonya.
  Parameter (Data dari PenerimaanBarangController::index):
    - `$bastList` (LengthAwarePaginator<PenerimaanBarang>), `$kontrakList` (Collection).
  Nilai kembali: Halaman HTML pemeriksaan barang, penerbitan BAST HMAC, dan galeri dokumentasi.
  Contoh pemanggilan: `return view('penerimaan.index', compact(...));`
--}}
@section('content')
<div x-data="lightboxViewer" class="space-y-6">

    {{-- 1. Stepper 8 Siklus --}}
    <x-stepper-8-siklus :currentStep="7" status="bast_terbit" />

    {{-- 2. Header --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-teal-50 text-teal-800 border border-teal-200">
                        Siklus 7: Serah Terima Barang
                    </span>
                </div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Penerimaan &amp; Serah Terima Barang</h1>
            </div>

            <div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-teal-50 text-teal-800 border border-teal-200 text-xs font-bold">
                    <span class="size-2 rounded-full bg-teal-600"></span>
                    Peran: {{ Auth::user()?->roleEntity?->label ?? 'Pengguna' }}
                </span>
            </div>
        </div>
    </div>

    {{-- 3. Top 4-Card KPI Stat Row --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            title="Total Serah Terima Terbit"
            :value="$bastList->total()"
            icon="document"
            color="navy"
            subtitle="Pemeriksaan barang disahkan"
        />

        <x-stat-card
            title="Belanja Modal (Aset Tetap)"
            :value="$bastList->where('kategori_belanja', 'belanja_modal')->count()"
            icon="box"
            color="blue"
            badge="Aset"
            badgeColor="bg-blue-50 text-[#0969da] border-blue-200"
            subtitle="Dicatat sebagai aset tetap kampus"
        />

        <x-stat-card
            title="Belanja Barang (Persediaan)"
            :value="$bastList->where('kategori_belanja', 'belanja_barang')->count()"
            icon="check"
            color="teal"
            badge="Persediaan"
            badgeColor="bg-teal-50 text-teal-700 border-teal-200"
            subtitle="Barang habis pakai / operasional"
        />

        <x-stat-card
            title="Paket Siap Diperiksa"
            :value="$kontrakList->count() + $belanjaLangsungList->count()"
            icon="bell"
            color="amber"
            badge="Antrean"
            badgeColor="bg-amber-50 text-amber-700 border-amber-200"
            subtitle="Kontrak &amp; belanja langsung siap diperiksa"
        />
    </div>

    @include('penerimaan.partials.index-form-inspeksi')
    @include('penerimaan.partials.index-sign-bast')
    @include('penerimaan.partials.index-bast-table-and-lightbox')

</div>
@endsection
