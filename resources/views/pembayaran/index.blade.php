{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini susun untuk antarmuka tahap 8 Pembayaran & Pencairan SP2D,
              memuat 4 KPI pembayaran serta mengorkestrasi partial pengajuan tagihan,
              revisi berkas ditolak, persetujuan memo paralel, penerbitan SPP, pencairan SP2D,
              dan tabel riwayat pencairan.
--}}
@extends('layouts.app')

@section('title', 'Pembayaran & Pencairan Dana - SIM-PBJ PNJ')

{{--
   Seksi Konten Siklus Pembayaran & Pencairan Dana (`pembayaran.index`).

  Tujuan: merangkai panel tahapan pembayaran sesuai hak akses RBAC aktor yang login agar
          alur pengajuan tagihan, reviu memo Wadir II/PPK, SPP, dan transfer SP2D terstruktur.
  Parameter (Data dari PembayaranController::index):
    - `$pembayaranList`, `$memoMenungguReview`, `$siapCairKeuangan`, `$transaksiList`, `$bastSiapBayar`.
  Nilai kembali: Halaman HTML lengkap pengelolaan tagihan termin hingga bukti pencairan dana.
  Contoh pemanggilan: `return view('pembayaran.index', compact(...));`
--}}
@section('content')
<div class="space-y-6">

    {{-- 1. Stepper 8 Siklus --}}
    <x-stepper-8-siklus :currentStep="8" status="spp_terbit" />

    {{-- 2. Header --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-emerald-50 text-emerald-800 border border-emerald-200">
                        Tahap 8: Pembayaran &amp; Pencairan Dana
                    </span>
                    <span class="text-xs text-slate-400 font-mono">Verifikasi Keuangan</span>
                </div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Pembayaran Tagihan &amp; Pencairan Dana</h1>
            </div>

            <div>
                <span class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl bg-slate-100 text-[#213153] border border-slate-200 text-xs font-bold uppercase">
                    Peran: {{ Auth::user()->roleEntity?->label ?? 'Pengguna' }}
                </span>
            </div>
        </div>
    </div>

    {{-- 3. Top 4-Card KPI Stat Row --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-4">
        <x-stat-card
            title="Total Tagihan Diajukan"
            :value="$pembayaranList->total()"
            icon="document"
            color="navy"
            subtitle="Pengajuan berkas pembayaran"
        />

        <x-stat-card
            title="Memo Menunggu Reviu"
            :value="$memoMenungguReview->count()"
            icon="bell"
            color="amber"
            badge="Tindak Lanjut"
            badgeColor="bg-amber-50 text-amber-700 border-amber-200"
            subtitle="Menunggu persetujuan PPK / Wadir 2"
        />

        <x-stat-card
            title="Perintah Bayar Siap Cair"
            :value="$siapCairKeuangan->count()"
            icon="check"
            color="blue"
            badge="Siap Cair"
            badgeColor="bg-blue-50 text-[#0969da] border-blue-200"
            subtitle="Menunggu pencairan"
        />

        <x-stat-card
            title="Total Dana Dicairkan"
            :value="'Rp ' . number_format($transaksiList->sum('nominal_transfer'), 0, ',', '.')"
            icon="wallet"
            color="emerald"
            subtitle="Dana sudah cair"
        />
    </div>

    @if($errors->any())
        <div class="rounded-2xl border border-rose-200 bg-rose-50 px-5 py-4 text-xs text-rose-800 space-y-1">
            <p class="font-bold">Terdapat kesalahan pada pengisian formulir pembayaran:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 4. Panel Alur Pembayaran Berjenjang --}}
    @include('pembayaran.partials.index-pengajuan-panel')
    @include('pembayaran.partials.index-rejected-panel')
    @include('pembayaran.partials.index-memo-review')
    @include('pembayaran.partials.index-terbit-spp')
    @include('pembayaran.partials.index-pencairan-sp2d')
    @include('pembayaran.partials.index-riwayat-pencairan')

</div>
@endsection
