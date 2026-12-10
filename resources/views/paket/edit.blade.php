{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini rancang untuk halaman perbaikan dokumen paket pengadaan oleh
              PPBJ setelah menerima catatan pengembalian dari Pejabat Pengadaan atau PPK.
--}}
@extends('layouts.app')

@section('title', 'Perbaikan Dokumen Pengadaan - ' . $paket->nomor_paket)

{{--
   Seksi Konten Penyusunan Ulang Dokumen Paket (`paket.edit`).

  Tujuan: menampilkan catatan revisi reviewer terbaru di bagian atas form dan mengirimkan
          konfigurasi `paketEditConfig` agar kalkulasi selisih HPS terhadap sisa pagu MAK tervalidasi.
  Parameter (Data dari PaketPengadaanController::edit):
    - `$paket` (PaketPengadaan): Paket berstatus perlu perbaikan beserta relasi reviu dan permohonan.
  Nilai kembali: Halaman HTML penyuntingan paket yang dikendalikan komponen `paketEdit`.
  Contoh pemanggilan: `return view('paket.edit', compact('paket'));`
--}}
@section('content')
@php
    $lastReviu = $paket->reviuDokumen->where('status_reviu', 'perlu_perbaikan')->last() ?? $paket->reviuDokumen->last();
    $hpsVal = (float) old('nilai_hps', $paket->nilai_hps);
    $makObj = $paket->permohonan?->anggaranMak;
    $sisaMak = (float) ($makObj?->sisa_pagu_mak ?? 0);
    // menyimpan nilai HPS awal untuk menghitung selisih kenaikan/penghematan MAK pada sisi klien.
    $paketEditConfig = [
        'hps' => (string) $hpsVal,
        'hpsAwal' => (float) $paket->nilai_hps,
        'sisaMak' => $sisaMak,
        'metode' => old('metode_pengadaan', $paket->metode_pengadaan),
    ];
@endphp

<div
    x-data="paketEdit"
    data-config="{{ json_encode($paketEditConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    class="space-y-6"
>

    {{-- 1. Header & Breadcrumb --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-50 text-amber-700 border border-amber-200">
                        Status: Perlu Perbaikan
                    </span>
                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-blue-50 text-[#0969da] border border-blue-200 font-mono">
                        Putaran Reviu #{{ ($paket->reviuDokumen->max('putaran_ke') ?? 0) + 1 }}
                    </span>
                    <span class="text-xs text-slate-400 font-mono">{{ $paket->nomor_paket }}</span>
                </div>
                <h1 class="text-2xl font-bold text-[#213153] mt-2">Penyusunan Ulang Dokumen Pengadaan</h1>
            </div>

            <div class="flex items-center gap-2 shrink-0">
                <a
                    href="{{ route('paket.index') }}"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-700 hover:bg-slate-50 shadow-sm transition inline-flex items-center gap-1.5"
                >
                    <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                    Batal &amp; Kembali
                </a>
                <a
                    href="{{ route('paket.show', $paket->nomor_paket) }}"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 bg-white text-xs font-bold text-[#0969da] hover:bg-blue-50 shadow-sm transition inline-flex items-center gap-1.5"
                >
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                    Lihat Riwayat Siklus
                </a>
            </div>
        </div>
    </div>

    {{-- 2. Banner Catatan Perbaikan dari Reviewer (PP / PPK) --}}
    @if($lastReviu && !empty($lastReviu->catatan_perbaikan))
        <div class="rounded-2xl bg-rose-50/80 p-5 shadow-sm border border-rose-200">
            <div class="flex items-start gap-3">
                <div class="size-9 rounded-xl bg-rose-500 text-white flex items-center justify-center shrink-0 shadow-xs">
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                </div>
                <div class="flex-1 min-w-0">
                    <div class="flex items-center gap-2">
                        <h3 class="text-xs font-bold text-rose-900">
                            Catatan Pengembalian Berkas dari {{ strtoupper($lastReviu->role_reviewer) }}: {{ $lastReviu->user?->nama ?? 'Pejabat Penelaah' }}
                        </h3>
                        <span class="text-[10px] text-rose-700 bg-rose-100/80 px-2 py-0.5 rounded-full font-mono">
                            {{ $lastReviu->tanggal_reviu ? date('d M Y H:i', strtotime($lastReviu->tanggal_reviu)) : 'Baru Saja' }}
                        </span>
                    </div>
                    <p class="text-xs text-rose-800 mt-1 whitespace-pre-line leading-relaxed font-medium">
                        {{ $lastReviu->catatan_perbaikan }}
                    </p>
                </div>
            </div>
        </div>
    @endif

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
            <p class="font-bold mb-1">Perhatian: Terjadi kesalahan validasi data perbaikan:</p>
            <ul class="list-disc list-inside space-y-0.5">
                @foreach($errors->all() as $err)
                    <li>{{ $err }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    {{-- 3. Form Perbaikan Dokumen Pengadaan --}}
    <form action="{{ route('paket.update', $paket->nomor_paket) }}" method="POST" enctype="multipart/form-data" class="space-y-6">
        @csrf
        @method('PUT')

        <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

            {{-- Kolom Kiri: Form Input Teknis --}}
            <div class="lg:col-span-2 space-y-6">

                <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 space-y-5">
                    <div class="border-b border-slate-100 pb-3 flex items-center justify-between">
                        <h2 class="text-sm font-bold text-[#213153] flex items-center gap-2">
                            <span class="size-6 rounded-lg bg-blue-50 text-[#0969da] flex items-center justify-center text-xs font-bold">1</span>
                            Informasi Paket &amp; Perkiraan Harga
                        </h2>
                    </div>

                    {{-- Nama Paket --}}
                    <div>
                        <label for="nama_paket" class="block text-xs font-bold text-slate-700 mb-1">
                            Nama Paket Pengadaan <span class="text-rose-500">*</span>
                        </label>
                        <input
                            type="text"
                            id="nama_paket"
                            name="nama_paket"
                            value="{{ old('nama_paket', $paket->nama_paket) }}"
                            required
                            class="w-full h-11 rounded-xl border border-slate-200 px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >
                        @error('nama_paket')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Jenis & Metode Pengadaan --}}
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="jenis_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                                Jenis Pengadaan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="jenis_pengadaan"
                                name="jenis_pengadaan"
                                required
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                                @foreach(['barang' => 'Pengadaan Barang', 'pekerjaan_konstruksi' => 'Pekerjaan Konstruksi', 'jasa_konsultansi' => 'Jasa Konsultansi', 'jasa_lainnya' => 'Jasa Lainnya'] as $jKey => $jLabel)
                                    <option value="{{ $jKey }}" {{ old('jenis_pengadaan', $paket->jenis_pengadaan) === $jKey ? 'selected' : '' }}>
                                        {{ $jLabel }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div>
                            <label for="metode_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                                Metode / Mekanisme Pengadaan <span class="text-rose-500">*</span>
                            </label>
                            @php
                                $metodeSaatIni = old('metode_pengadaan', $paket->metode_pengadaan);
                                $opsiMetodeStandar = [
                                    'Pengadaan Langsung' => 'Belanja Langsung (<= 50 Jt)',
                                    'Non-Tender Inaproc' => 'Non-Tender (Inaproc / E-Katalog)',
                                    'Tender SPSE' => 'Tender (SPSE)',
                                ];
                            @endphp
                            <select
                                id="metode_pengadaan"
                                name="metode_pengadaan"
                                x-model="metode"
                                required
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                                @foreach($opsiMetodeStandar as $mVal => $mLabel)
                                    <option value="{{ $mVal }}" {{ $metodeSaatIni === $mVal ? 'selected' : '' }}>{{ $mLabel }}</option>
                                @endforeach
                                {{-- mempertahankan opsi lama bila paket eksisting tersimpan dengan label metode sebelum penyeragaman. --}}
                                @if($metodeSaatIni && ! array_key_exists($metodeSaatIni, $opsiMetodeStandar))
                                    <option value="{{ $metodeSaatIni }}" selected>{{ $metodeSaatIni }}</option>
                                @endif
                            </select>
                        </div>
                    </div>

                    {{-- Penetapan HPS --}}
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label for="nilai_hps" class="block text-xs font-bold text-slate-700">
                                Perkiraan Harga <span class="text-rose-500">*</span>
                            </label>
                            <span class="text-[11px] text-slate-500">
                                Pagu Awal: <strong>Rp {{ number_format($paket->nilai_hps, 0, ',', '.') }}</strong>
                            </span>
                        </div>
                        <x-rupiah-input
                            id="nilai_hps"
                            name="nilai_hps"
                            model="hps"
                            on-change="syncMetodeWithRouting()"
                            min="1"
                            required
                            placeholder="75.000.000"
                            prefix-class="left-3 text-xs"
                            input-class="w-full h-11 pl-9 pr-3 rounded-xl border border-slate-200 text-xs font-mono font-bold text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                        @error('nilai_hps')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror

                        {{-- Alert Kalkulasi Selisih Terhadap MAK --}}
                        <div x-show="getDeltaMak() !== 0" x-cloak class="mt-2 text-xs p-3 rounded-xl border"
                             :class="{
                                 'bg-emerald-50 text-emerald-800 border-emerald-200': getDeltaMak() < 0,
                                 'bg-amber-50 text-amber-800 border-amber-200': getDeltaMak() > 0 && getDeltaMak() <= sisaMak,
                                 'bg-rose-50 text-rose-800 border-rose-200': getDeltaMak() > sisaMak
                             }">
                            <template x-if="getDeltaMak() > 0 && getDeltaMak() <= sisaMak">
                                <div>
                                    Kenaikan perkiraan harga menambah anggaran sebesar <strong x-text="formatRupiah(getDeltaMak())"></strong>. Sisa pos anggaran mencukupi (<strong x-text="formatRupiah(sisaMak)"></strong>).
                                </div>
                            </template>
                            <template x-if="getDeltaMak() > sisaMak">
                                <div>
                                    <strong>Anggaran Kurang:</strong> Kenaikan perkiraan harga sebesar <strong x-text="formatRupiah(getDeltaMak())"></strong> melebihi sisa pos anggaran (<strong x-text="formatRupiah(sisaMak)"></strong>).
                                </div>
                            </template>
                            <template x-if="getDeltaMak() < 0">
                                <div>
                                    Penghematan anggaran sebesar <strong x-text="formatRupiah(Math.abs(getDeltaMak()))"></strong> dikembalikan ke sisa pos anggaran.
                                </div>
                            </template>
                        </div>
                    </div>
                </div>

                {{-- Penugasan PP / PPK & Vendor --}}
                <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 space-y-5">
                    <div class="border-b border-slate-100 pb-3">
                        <h2 class="text-sm font-bold text-[#213153] flex items-center gap-2">
                            <span class="size-6 rounded-lg bg-blue-50 text-[#0969da] flex items-center justify-center text-xs font-bold">2</span>
                            Penugasan Pejabat &amp; Rekanan Vendor
                        </h2>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        {{-- Penugasan PPK --}}
                        <div>
                            <label for="id_user_ppk" class="block text-xs font-bold text-slate-700 mb-1">
                                Pejabat Pembuat Komitmen (PPK)
                            </label>
                            <select
                                id="id_user_ppk"
                                name="id_user_ppk"
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                                <option value="">-- Sesuai Surat Permohonan --</option>
                                @foreach($ppkUsers as $ppk)
                                    <option value="{{ $ppk->id_user }}" {{ (int) old('id_user_ppk', $paket->id_user_ppk) === (int) $ppk->id_user ? 'selected' : '' }}>
                                        {{ $ppk->nama }} ({{ $ppk->nip ?? 'NIP PNJ' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        {{-- Penugasan PP (Aktif jika rute PP) --}}
                        <div x-show="routing() === 'pp'" x-cloak>
                            <label for="id_user_pp" class="block text-xs font-bold text-slate-700 mb-1">
                                Pejabat Pengadaan <span class="text-rose-500">*</span>
                            </label>
                            <select
                                id="id_user_pp"
                                name="id_user_pp"
                                class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                            >
                                <option value="">-- Pilih Pejabat Pengadaan --</option>
                                @foreach($ppUsers as $pp)
                                    <option value="{{ $pp->id_user }}" {{ (int) old('id_user_pp', $paket->id_user_pp) === (int) $pp->id_user ? 'selected' : '' }}>
                                        {{ $pp->nama }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    {{-- Rekanan Vendor --}}
                    <div>
                        <label for="nama_vendor" class="block text-xs font-bold text-slate-700 mb-1">
                            Pilih atau Masukkan Rekanan Vendor (Opsional)
                        </label>
                        <input
                            type="text"
                            id="nama_vendor"
                            name="nama_vendor"
                            list="vendorList"
                            value="{{ old('nama_vendor', $paket->vendor?->nama_vendor) }}"
                            placeholder="Ketik atau pilih nama vendor rekanan..."
                            class="w-full h-11 rounded-xl border border-slate-200 px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >
                        <datalist id="vendorList">
                            @foreach($vendors as $v)
                                <option value="{{ $v->nama_vendor }}"></option>
                            @endforeach
                        </datalist>
                    </div>

                    {{-- Unggah Revisi Dokumen Pengadaan --}}
                    <div>
                        <label for="file_dokumen_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                            Unggah Revisi Dokumen Pengadaan / Spesifikasi (PDF/Gambar)
                        </label>
                        @if($paket->file_dokumen_pengadaan)
                            <div class="mb-2 text-[11px] text-slate-600 flex items-center gap-2">
                                <span>Berkas saat ini:</span>
                                <a href="{{ asset('storage/' . $paket->file_dokumen_pengadaan) }}" target="_blank" class="font-bold text-[#0969da] hover:underline font-mono">
                                    {{ basename($paket->file_dokumen_pengadaan) }}
                                </a>
                            </div>
                        @endif
                        <input
                            type="file"
                            id="file_dokumen_pengadaan"
                            name="file_dokumen_pengadaan"
                            accept=".pdf,.jpg,.jpeg,.png,image/*"
                            class="w-full text-xs text-slate-600 rounded-xl border border-slate-200 bg-white p-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                        >
                        @error('file_dokumen_pengadaan')
                            <p class="text-[11px] text-rose-500 mt-1">{{ $message }}</p>
                        @enderror
                    </div>

                    {{-- Catatan Perbaikan Unit Pengadaan --}}
                    <div>
                        <label for="catatan_perbaikan_ppbj" class="block text-xs font-bold text-slate-700 mb-1">
                            Catatan Perbaikan Unit Pengadaan
                        </label>
                        <textarea
                            id="catatan_perbaikan_ppbj"
                            name="catatan_perbaikan_ppbj"
                            rows="3"
                            placeholder="Jelaskan penyesuaian dokumen atau perkiraan harga..."
                            class="w-full rounded-xl border border-slate-200 p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        >{{ old('catatan_perbaikan_ppbj') }}</textarea>
                    </div>
                </div>

            </div>

            @include('paket.partials.edit-routing-sidebar')

        </div>
    </form>

</div>
@endsection
