{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade untuk halaman formulir mandiri pemecahan berkas permohonan disetujui
              menjadi beberapa sub-berkas berdasarkan kategori jenis pengadaan.
--}}
@extends('layouts.app')

@section('title', 'Pemecahan Jenis Pengadaan - SIM-PBJ PNJ')

{{--
   Seksi Konten Pemecahan Jenis Pengadaan PPBJ (`paket.split_jenis`).

  Tujuan: memfasilitasi PPBJ memecah satu surat permohonan gabungan menjadi minimal 2 sub-berkas
          khusus per jenis pengadaan dengan validasi akumulasi pagu terhadap pagu induk.
  Parameter (Data dari Controller):
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>): Daftar surat induk siap pecah jenis.
  Nilai kembali: Halaman HTML formulir POST ke rute `paket.split-jenis`.
  Contoh pemanggilan: `return view('paket.split_jenis', compact('permohonanDisetujui'));`
--}}
@section('content')
<div class="max-w-3xl mx-auto space-y-6">
    <div class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80">
        <div class="flex items-center justify-between border-b border-slate-100 pb-4 mb-6">
            <div>
                <h1 class="text-xl font-bold text-[#213153] mt-1">Pemecahan Jenis Pengadaan</h1>
                <p class="text-xs text-slate-500 mt-0.5">Pisahkan satu surat permohonan menjadi beberapa sub-berkas sesuai jenis pengadaan.</p>
            </div>
            <a href="{{ route('paket.index') }}" class="px-3.5 py-1.5 rounded-xl border border-slate-200 text-xs font-semibold text-slate-700 hover:bg-slate-50 transition">
                &larr; Kembali
            </a>
        </div>

        @if($errors->any())
            <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                <p class="font-bold mb-1">Perhatian: Pemecahan berkas belum dapat disimpan:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @include('paket.partials.split-jenis-form', [
            'isModal' => false,
            'idPrefix' => 'page_split',
        ])
    </div>
</div>
@endsection
