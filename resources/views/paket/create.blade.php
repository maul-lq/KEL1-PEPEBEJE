{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade ini susun untuk formulir registrasi paket pengadaan baru oleh
              PPBJ lengkap dengan pemetaan JSON usulan siap-paket (`permohonanMap`), banner
              penentuan jalur HPS reaktif (`paketCreate`), serta pratinjau dossier sebelumnya.
--}}
@extends('layouts.app')

@section('title', 'Registrasi Paket Pengadaan Baru - SIM-PBJ PNJ')

{{--
   Seksi Konten Pembuatan Paket Pengadaan Baru (`paket.create`).

  Tujuan: menggabungkan riwayat memo Perencanaan/Wadir II/PPK awal ke dalam `permohonanMap`
          agar PPBJ dapat langsung memeriksa ketersediaan MAK, menimbang HPS, dan melihat rute paket otomatis.
  Parameter (Data dari PaketPengadaanController::create):
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>): Daftar usulan disetujui belum berpaket.
  Nilai kembali: Halaman HTML form registrasi paket terikat Alpine `paketCreate`.
  Contoh pemanggilan: `return view('paket.create', compact('permohonanDisetujui'));`
--}}
@section('content')
@php
    // membangun peta permohonan lengkap beserta riwayat MAK dan memo verifikator untuk dibaca paketCreate di klien.
    $permohonanMap = collect($permohonanDisetujui)->mapWithKeys(function ($p) {
        $paguVal = (float) ($p->anggaran_diajukan ?? $p->estimasi_total_pagu ?? 0);
        $makObj = $p->anggaranMak ?? ($p->alokasiMak?->first()?->anggaranMak ?? null);
        $verifWadir = $p->verifikasiParalel ? $p->verifikasiParalel->where('role_verifikator', 'wadir_2')->first() : null;
        $verifPpk = $p->verifikasiParalel ? $p->verifikasiParalel->where('role_verifikator', 'ppk')->first() : null;
        $verifPerencanaan = $p->verifikasiParalel ? $p->verifikasiParalel->where('role_verifikator', 'perencanaan')->first() : null;

        return [$p->nomor_surat => [
            'nomorSurat' => $p->nomor_surat,
            'pagu' => $paguVal,
            'paguFormatted' => 'Rp ' . number_format($paguVal, 0, ',', '.'),
            'perihal' => $p->perihal ?? $p->judul_pengadaan ?? '',
            'tujuan' => $p->tujuan_pengadaan_ringkas ?? 'Pengadaan fasilitas operasional sesuai Kerangka Acuan Kerja.',
            'unit' => $p->unit->nama_unit ?? $p->kode_unit ?? 'Unit Pengusul',
            'tanggalPengajuan' => $p->tanggal_pengajuan ? date('d M Y', strtotime($p->tanggal_pengajuan)) : '-',
            'filePermohonan' => $p->file_surat_permohonan ? asset('storage/' . $p->file_surat_permohonan) : route('dokumen.pdf', ['jenis' => 'permohonan', 'id' => $p->nomor_surat]),
            'fileKak' => $p->file_kak ? asset('storage/' . $p->file_kak) : null,
            'fileSpek' => $p->file_spesifikasi_teknis ? asset('storage/' . $p->file_spesifikasi_teknis) : null,
            'dokumenLampiran' => $p->dokumen_lampiran_list,
            'kodeMak' => $p->kode_mak ?? ($makObj?->kode_mak ?? '-'),
            'namaMak' => $makObj?->nama_mak ?? 'Pos Anggaran Kampus',
            'paguMak' => 'Rp ' . number_format($makObj?->pagu_mak ?? 0, 0, ',', '.'),
            'sisaMak' => (float) ($makObj?->sisa_pagu_mak ?? 0),
            'sisaMakFormatted' => 'Rp ' . number_format($makObj?->sisa_pagu_mak ?? 0, 0, ',', '.'),
            'sumberDana' => $makObj?->sumber_dana ?? 'Anggaran PNJ 2026',
            'nomorMemoMak' => $p->nomor_memo_ketersediaan_mak ?? ($p->nomor_memo_cek_mak ?? 'MEMO-MAK/' . date('Y') . '/' . substr(md5($p->nomor_surat), 0, 6)),
            'catatanMemoMak' => $p->catatan_memo_ketersediaan_mak ?? ($verifPerencanaan?->catatan_alasan ?? 'Ketersediaan pos anggaran telah diverifikasi Subbagian Perencanaan.'),
            'wadirStatus' => $verifWadir ? ucwords($verifWadir->status_keputusan) : 'Disetujui',
            'wadirCatatan' => $verifWadir?->catatan_alasan ?? 'Usulan pengadaan disetujui untuk dibentuk paket oleh Unit Pengadaan.',
            'wadirTanggal' => $verifWadir?->tanggal_keputusan ? date('d M Y H:i', strtotime($verifWadir->tanggal_keputusan)) : date('d M Y'),
            'wadirNomorMemo' => $verifWadir?->nomor_memo ?? $p->nomor_memo_ketersediaan_mak ?? ('MEMO-WADIR2/' . date('Y') . '/' . substr(md5($p->nomor_surat), 0, 6)),
            'wadirFileMemo' => $verifWadir?->file_memo ? asset('storage/' . $verifWadir->file_memo) : ($p->file_memo_ketersediaan_mak ? asset('storage/' . $p->file_memo_ketersediaan_mak) : null),
            'ppkNama' => $p->ppkAwal?->nama ?? ($verifPpk?->user?->nama ?? 'Pejabat Pembuat Komitmen (PPK)'),
            'idUserPpkAwal' => $p->id_user_ppk_awal ? (string) $p->id_user_ppk_awal : '',
            'jenisPengadaanSplit' => match (strtolower((string) $p->jenis_pengadaan_split)) {
                'jasa', 'jasa_lainnya' => 'Jasa Lainnya',
                'konstruksi', 'pekerjaan_konstruksi' => 'Pekerjaan Konstruksi',
                'jasa_konsultansi' => 'Jasa Konsultansi',
                'barang' => 'Barang',
                default => '',
            },
            'ppkStatus' => $verifPpk ? ucwords($verifPpk->status_keputusan) : 'Disetujui',
            'ppkCatatan' => $verifPpk?->catatan_alasan ?? 'Usulan pengadaan disetujui untuk registrasi paket & penentuan metode belanja.',
            'ppkTanggal' => $verifPpk?->tanggal_keputusan ? date('d M Y H:i', strtotime($verifPpk->tanggal_keputusan)) : date('d M Y'),
            'ppkNomorMemo' => $verifPpk?->nomor_memo ?? $p->nomor_memo_cek_mak ?? ('MEMO-PPK/' . date('Y') . '/' . substr(md5($p->nomor_surat), 0, 6)),
            'ppkFileMemo' => $verifPpk?->file_memo ? asset('storage/' . $verifPpk->file_memo) : ($p->file_memo_cek_mak ? asset('storage/' . $p->file_memo_cek_mak) : null),
        ]];
    })->all();

    $paketCreateConfig = [
        'hps' => old('nilai_hps', ''),
        'namaPaket' => old('nama_paket', ''),
        'jenisPengadaan' => old('jenis_pengadaan', 'Barang'),
        'idUserPpk' => (string) old('id_user_ppk', ''),
        'metode' => old('metode_pengadaan', ''),
        'selectedSurat' => request('selected', old('nomor_surat', '')),
        'permohonanMap' => (object) $permohonanMap,
    ];
@endphp

<div
    x-data="paketCreate"
    data-config="{{ json_encode($paketCreateConfig, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) }}"
    class="space-y-6"
>

    {{-- 1. Stepper 8 Siklus --}}
    <x-stepper-8-siklus :currentStep="3" status="diajukan" />

    {{-- 2. Card Header & Form --}}
    <div class="rounded-2xl bg-white p-6 md:p-8 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4 border-b border-slate-100 pb-5 mb-6">
            <div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Registrasi Paket Pengadaan Baru</h1>
            </div>

            <a
                href="{{ route('paket.index') }}"
                class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition shrink-0 inline-flex items-center gap-1.5"
            >
                &larr; Kembali ke Daftar Paket
            </a>
        </div>

        @include('paket.partials.create-routing-banner')

        @if($errors->any())
            <div class="mb-6 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs">
                <p class="font-bold mb-1">Perhatian: Terjadi kesalahan validasi data form:</p>
                <ul class="list-disc list-inside space-y-0.5">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        {{-- 4. Form Registrasi Paket --}}
        <form action="{{ route('paket.store') }}" method="POST" enctype="multipart/form-data" class="space-y-6">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-2 gap-6">

                {{-- Permohonan Induk --}}
                <div class="md:col-span-2">
                    <label for="nomor_surat" class="block text-xs font-bold text-slate-700 mb-1">
                        Pilih Usulan Permohonan Pengadaan Disetujui <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="nomor_surat"
                        name="nomor_surat"
                        required
                        x-model="selectedSurat"
                        @change="onSelectSurat($event.target.value)"
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >
                        <option value="">-- Pilih Surat Permohonan Pengadaan Disetujui --</option>
                        @foreach($permohonanDisetujui as $p)
                            <option value="{{ $p->nomor_surat }}" {{ old('nomor_surat', request('selected')) == $p->nomor_surat ? 'selected' : '' }}>
                                [{{ $p->nomor_surat }}] {{ $p->perihal ?? $p->judul_pengadaan }} &bull; Pagu: Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }} ({{ $p->unit->nama_unit ?? $p->kode_unit }}) &bull; Pos: {{ $p->kode_mak }}
                            </option>
                        @endforeach
                    </select>

                    @include('paket.partials.create-permohonan-dossier')
                </div>

                {{-- Kode Paket --}}
                <div>
                    <label for="kode_paket" class="block text-xs font-bold text-slate-700 mb-1">
                        Kode Unik Paket Pengadaan <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="kode_paket"
                        name="kode_paket"
                        value="{{ old('kode_paket', 'PKT-PNJ-' . date('Ymd') . '-' . rand(100, 999)) }}"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    />
                </div>

                {{-- Nama Paket --}}
                <div>
                    <label for="nama_paket" class="block text-xs font-bold text-slate-700 mb-1">
                        Nama Paket Pengadaan Barang/Jasa <span class="text-rose-500">*</span>
                    </label>
                    <input
                        type="text"
                        id="nama_paket"
                        name="nama_paket"
                        x-model="namaPaket"
                        required
                        placeholder="Contoh: Pengadaan Fasilitas Komputer AI Lab TIK"
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    />
                </div>

                {{-- Jenis Pengadaan --}}
                <div>
                    <label for="jenis_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                        Jenis Pengadaan <span class="text-rose-500">*</span>
                    </label>
                    <select
                        id="jenis_pengadaan"
                        name="jenis_pengadaan"
                        x-model="jenisPengadaan"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >
                        <option value="Barang" {{ old('jenis_pengadaan') == 'Barang' ? 'selected' : '' }}>Barang</option>
                        <option value="Jasa Lainnya" {{ old('jenis_pengadaan') == 'Jasa Lainnya' ? 'selected' : '' }}>Jasa Lainnya</option>
                        <option value="Pekerjaan Konstruksi" {{ old('jenis_pengadaan') == 'Pekerjaan Konstruksi' ? 'selected' : '' }}>Pekerjaan Konstruksi</option>
                        <option value="Jasa Konsultansi" {{ old('jenis_pengadaan') == 'Jasa Konsultansi' ? 'selected' : '' }}>Jasa Konsultansi</option>
                    </select>
                </div>

                {{-- Nilai HPS (Reactive with x-model) --}}
                <div>
                    <label for="nilai_hps" class="block text-xs font-bold text-slate-700 mb-1">
                        Perkiraan Harga (HPS) - Rupiah <span class="text-rose-500">*</span>
                    </label>
                    <div class="relative">
                        <span class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-xs font-bold text-slate-400">
                            Rp
                        </span>
                        <input
                            type="number"
                            id="nilai_hps"
                            name="nilai_hps"
                            x-model="hps"
                            @input="syncMetodeWithRouting()"
                            step="0.01"
                            min="1"
                            required
                            placeholder="75000000"
                            class="w-full h-11 rounded-xl border border-slate-200 bg-white pl-10 pr-3 text-xs text-slate-800 font-mono font-bold focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                        />
                    </div>
                    <div class="flex items-center justify-between text-[11px] mt-1">
                        <span class="text-slate-400">Nominal terformat:</span>
                        <span class="font-bold font-mono text-[#0969da]" x-text="formatRupiah(hps)">Rp 0</span>
                    </div>

                    {{-- Dynamic Reactive MAK Impact Calculation --}}
                    <template x-if="selectedSurat && permohonanMap[selectedSurat]">
                        <div class="mt-2 text-xs p-2.5 rounded-xl border transition-all"
                             :class="{
                                 'bg-emerald-50 border-emerald-200 text-emerald-800': getDeltaMak() < 0,
                                 'bg-amber-50 border-amber-200 text-amber-800': getDeltaMak() > 0 && getDeltaMak() <= permohonanMap[selectedSurat].sisaMak,
                                 'bg-rose-50 border-rose-200 text-rose-800': getDeltaMak() > permohonanMap[selectedSurat].sisaMak,
                                 'bg-slate-50 border-slate-200 text-slate-600': getDeltaMak() === 0
                             }"
                        >
                            <template x-if="getDeltaMak() === 0">
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                                    <span>Perkiraan harga sama dengan pagu usulan awal (<span class="font-bold font-mono" x-text="formatRupiah(permohonanMap[selectedSurat].pagu)"></span>).</span>
                                </div>
                            </template>
                            <template x-if="getDeltaMak() < 0">
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M7 11l5-5m0 0l5 5m-5-5v12"/></svg>
                                    <span><strong>Hemat Anggaran:</strong> Selisih <span class="font-bold font-mono" x-text="formatRupiah(Math.abs(getDeltaMak()))"></span> dikembalikan ke sisa pos anggaran (<span x-text="permohonanMap[selectedSurat].kodeMak"></span>).</span>
                                </div>
                            </template>
                            <template x-if="getDeltaMak() > 0 && getDeltaMak() <= permohonanMap[selectedSurat].sisaMak">
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-amber-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 13l-5 5m0 0l-5-5m5 5V6"/></svg>
                                    <span><strong>Kenaikan Perkiraan:</strong> Selisih <span class="font-bold font-mono" x-text="formatRupiah(getDeltaMak())"></span> memotong sisa pos anggaran (<span x-text="permohonanMap[selectedSurat].kodeMak"></span>). Sisa mencukupi (<span class="font-mono font-bold" x-text="formatRupiah(permohonanMap[selectedSurat].sisaMak)"></span>).</span>
                                </div>
                            </template>
                            <template x-if="getDeltaMak() > permohonanMap[selectedSurat].sisaMak">
                                <div class="flex items-center gap-1.5">
                                    <svg class="size-4 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
                                    <span><strong>Anggaran Kurang:</strong> Kenaikan <span class="font-bold font-mono" x-text="formatRupiah(getDeltaMak())"></span> melebihi sisa pos anggaran (<span x-text="permohonanMap[selectedSurat].kodeMak"></span> tersisa <span class="font-bold font-mono" x-text="formatRupiah(permohonanMap[selectedSurat].sisaMak)"></span>).</span>
                                </div>
                            </template>
                        </div>
                    </template>
                </div>

                {{-- Metode Pengadaan (Auto-Locking & Filtering) --}}
                <div>
                    <label for="metode_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                        Mekanisme / Metode Pengadaan <span class="text-rose-500">*</span>
                        <template x-if="routing() === 'langsung'">
                            <span class="text-teal-600 font-normal">(Otomatis Terkunci: Belanja Langsung)</span>
                        </template>
                    </label>

                    {{-- mempertahankan hidden input saat select dikunci pada jalur <=50jt agar nilai metode tetap terkirim ke backend. --}}
                    <input type="hidden" name="metode_pengadaan" x-bind:value="metode" x-show="routing() === 'langsung'" />

                    <select
                        id="metode_pengadaan"
                        name="metode_pengadaan"
                        x-model="metode"
                        :disabled="routing() === 'langsung'"
                        required
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 disabled:bg-slate-100 disabled:text-slate-500"
                    >
                        {{-- Opsi Jalur Belanja Langsung (<= 50 Juta) --}}
                        <template x-if="routing() === 'langsung' || routing() === null">
                            <option value="Pengadaan Langsung">Belanja Langsung</option>
                        </template>

                        {{-- Opsi Jalur Pejabat Pengadaan (> 50 Juta s.d 200 Juta) --}}
                        <template x-if="routing() === 'pp'">
                            <optgroup label="Metode Jalur Pejabat Pengadaan (50 Jt s.d 200 Jt)">
                                <option value="SPK">Kontrak Kerja (SPK)</option>
                                <option value="Surat Pesanan">Surat Pesanan (E-Katalog)</option>
                                <option value="Surat Kontrak">Surat Kontrak (Rekanan)</option>
                            </optgroup>
                        </template>

                        {{-- Opsi Jalur PPK (> 200 Juta) --}}
                        <template x-if="routing() === 'ppk'">
                            <optgroup label="Metode Jalur PPK (&gt; 200 Jt)">
                                <option value="Tender">Tender Terbuka</option>
                                <option value="E-Purchasing">E-Purchasing (E-Katalog Pemerintah)</option>
                                <option value="Seleksi">Seleksi Konsultansi</option>
                                <option value="Penunjukan Langsung">Penunjukan Langsung</option>
                            </optgroup>
                        </template>
                    </select>
                </div>

                {{-- Nomor Memo Pengadaan Unit Pengadaan --}}
                <div>
                    <label for="nomor_memo_ppbj" class="block text-xs font-bold text-slate-700 mb-1">
                        Nomor Memo Unit Pengadaan
                        <span class="text-slate-400 font-normal">(Khusus &le; 200 Juta)</span>
                    </label>
                    <input
                        type="text"
                        id="nomor_memo_ppbj"
                        name="nomor_memo_ppbj"
                        value="{{ old('nomor_memo_ppbj', 'MEMO-PPBJ/' . date('Y') . '/' . rand(100, 999)) }}"
                        :disabled="routing() === 'ppk'"
                        :placeholder="routing() === 'ppk' ? 'Tanpa Memo (Khusus > 200 Juta)' : 'MEMO-PPBJ/...'"
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20 disabled:bg-slate-100 disabled:text-slate-400"
                    />
                </div>

                {{-- Penugasan PPK --}}
                <div>
                    <label for="id_user_ppk" class="block text-xs font-bold text-slate-700 mb-1">
                        Pejabat Pembuat Komitmen (PPK)
                        <span class="text-rose-500">*</span>
                        <span class="text-slate-400 font-normal">(Otomatis dari persetujuan awal)</span>
                    </label>
                    <select
                        id="id_user_ppk"
                        name="id_user_ppk"
                        x-model="idUserPpk"
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >
                        <option value="">-- Pilih PPK Aktif --</option>
                        @foreach($ppkUsers as $ppk)
                            <option value="{{ $ppk->id_user }}" {{ old('id_user_ppk') == $ppk->id_user ? 'selected' : '' }}>
                                {{ $ppk->nama }} &bull; {{ $ppk->jabatan ?? 'PPK PNJ' }}
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Penugasan Pejabat Pengadaan --}}
                <div x-show="routing() === 'pp'">
                    <label for="id_user_pp" class="block text-xs font-bold text-slate-700 mb-1">
                        Pejabat Pengadaan
                        <span class="text-amber-600 font-semibold">(Jalur 50&ndash;200 Juta)</span>
                    </label>
                    <select
                        id="id_user_pp"
                        name="id_user_pp"
                        class="w-full h-11 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                    >
                        <option value="">-- Pilih Pejabat Pengadaan Aktif --</option>
                        @foreach($ppUsers as $pp)
                            <option value="{{ $pp->id_user }}" {{ old('id_user_pp') == $pp->id_user ? 'selected' : '' }}>
                                {{ $pp->nama }} &bull; Pejabat Pengadaan
                            </option>
                        @endforeach
                    </select>
                </div>

                {{-- Unggah Dokumen Pengadaan / Spesifikasi (Opsional) --}}
                <div class="md:col-span-2">
                    <label for="file_dokumen_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                        Unggah Dokumen Pengadaan / Spesifikasi Teknis (PDF/Gambar, Opsional)
                    </label>
                    <input
                        type="file"
                        id="file_dokumen_pengadaan"
                        name="file_dokumen_pengadaan"
                        accept=".pdf,.jpg,.jpeg,.png,image/*"
                        class="w-full text-xs text-slate-600 rounded-xl border border-slate-200 bg-white p-2 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-[#0969da] hover:file:bg-blue-100"
                    />
                    @error('file_dokumen_pengadaan')
                        <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>

            </div>

            {{-- Form Submit Actions --}}
            <div class="flex items-center justify-end gap-3 pt-6 border-t border-slate-100">
                <a
                    href="{{ route('paket.index') }}"
                    class="px-5 py-2.5 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition"
                >
                    Batal
                </a>
                <button
                    type="submit"
                    class="px-6 py-2.5 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm hover:shadow transition inline-flex items-center gap-1.5"
                >
                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                    Daftarkan &amp; Terbitkan Paket Pengadaan
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
