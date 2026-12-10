{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade yang menampung tiga dialog modal interaktif pada halaman daftar paket:
              Pecah Jenis Pengadaan, Alih Tugas PPK, dan Eksekusi Belanja Langsung.
--}}
{{--
  Partial Kumpulan Modal Interaktif Daftar Paket (`paket.index`).

  Tujuan: mengisolasi markup form modal (`modal-split-jenis`, `modal-reassign-ppk`,
          `modal-belanja-langsung`) sekaligus membuka ulang modal terkait secara otomatis
          ketika terjadi kegagalan validasi server maupun navigasi langsung dari detail paket.
  Parameter:
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>) : pilihan surat induk pemecahan jenis.
    - `$paketList` (LengthAwarePaginator<PaketPengadaan>) : daftar paket untuk modal alih tugas PPK.
    - `$ppkUsers` (Collection<User>) : pilihan akun PPK pengganti.
    - `$vendors` (Collection<Vendor>) : saran rekanan pada modal belanja langsung.
  Nilai kembali: Blok HTML tiga komponen `<x-modal>` di dalam ruang lingkup `paketIndexPage`.
  Contoh pemanggilan: `@include('paket.partials.index-modals')`
--}}
@php
    // membuka kembali modal yang baru saja gagal validasi agar pengguna langsung melihat letak kesalahan per kolom.
    $openSplitModal = (bool) old('from_modal_split_jenis')
        || $errors->hasAny(['nomor_surat_induk', 'estimasi_total_pagu', 'alasan_pemecahan', 'items']);
    $openReassignModal = (bool) old('from_modal_reassign_ppk')
        || $errors->hasAny(['id_user_ppk_baru', 'alasan_pengalihan']);
    $openBelanjaModal = (bool) old('from_modal_belanja_langsung')
        || $errors->hasAny(['nomor_kwitansi_belanja', 'file_kwitansi_belanja', 'file_dokumen_legalitas', 'nominal_harga_akhir'])
        || (request('action') === 'belanja-langsung' && request()->filled('selected'));
@endphp

    {{-- Modal: Pecah Jenis Pengadaan --}}
    <x-modal id="modal-split-jenis" :show="$openSplitModal" title="Pecah Jenis Pengadaan" subtitle="Pisahkan usulan menjadi beberapa sub-berkas berdasarkan jenis pengadaan" maxWidth="3xl">
        @include('paket.partials.split-jenis-form', [
            'isModal' => true,
            'idPrefix' => 'modal_split',
        ])
    </x-modal>

    {{-- Modal: Alih Tugas Penugasan PPK --}}
    <x-modal id="modal-reassign-ppk" :show="$openReassignModal" title="Alih Tugas Penugasan PPK" subtitle="Pengalihan paket pengadaan ke PPK pengganti" maxWidth="lg">
        <form action="{{ route('paket.reassign-ppk') }}" method="POST" class="space-y-4">
            @csrf
            <input type="hidden" name="from_modal_reassign_ppk" value="1">

            <div>
                <label for="modal_kode_paket" class="block text-xs font-bold text-slate-700 mb-1">
                    Pilih Paket Pengadaan <span class="text-rose-500">*</span>
                </label>
                <select
                    id="modal_kode_paket"
                    name="kode_paket"
                    x-model="selectedPaket"
                    required
                    class="w-full h-10 rounded-xl border {{ $errors->has('kode_paket') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                >
                    <option value="">-- Pilih Paket Pengadaan --</option>
                    @foreach($paketList as $pkt)
                        <option value="{{ $pkt->nomor_paket }}" {{ old('kode_paket') === $pkt->nomor_paket ? 'selected' : '' }}>
                            [{{ $pkt->kode_paket ?? $pkt->nomor_paket }}] {{ $pkt->nama_paket }} (PPK saat ini: {{ $pkt->ppkUser->nama ?? 'Belum Ditugaskan' }})
                        </option>
                    @endforeach
                </select>
                @error('kode_paket')
                    <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="modal_id_user_ppk_baru" class="block text-xs font-bold text-slate-700 mb-1">
                    Pilih Akun PPK Pengganti <span class="text-rose-500">*</span>
                </label>
                <select
                    id="modal_id_user_ppk_baru"
                    name="id_user_ppk_baru"
                    required
                    class="w-full h-10 rounded-xl border {{ $errors->has('id_user_ppk_baru') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                >
                    <option value="">-- Pilih PPK Aktif --</option>
                    @foreach($ppkUsers as $ppk)
                        <option value="{{ $ppk->id_user }}" {{ (string) old('id_user_ppk_baru') === (string) $ppk->id_user ? 'selected' : '' }}>
                            {{ $ppk->nama }} &bull; {{ $ppk->jabatan ?? 'Pejabat Pembuat Komitmen' }}
                        </option>
                    @endforeach
                </select>
                @error('id_user_ppk_baru')
                    <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="modal_alasan_pengalihan" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan Perubahan / Alih Tugas Penugasan PPK <span class="text-rose-500">*</span>
                </label>
                <textarea
                    id="modal_alasan_pengalihan"
                    name="alasan_pengalihan"
                    rows="3"
                    required
                    placeholder="Tuliskan alasan resmi alih tugas (misal: rotasi tugas dinas, beban kerja paket, atau penugasan surat perintah pimpinan)..."
                    class="w-full rounded-xl border {{ $errors->has('alasan_pengalihan') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                >{{ old('alasan_pengalihan') }}</textarea>
                @error('alasan_pengalihan')
                    <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                <button type="button" @click="$dispatch('close-modal', 'modal-reassign-ppk')" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-amber-600 text-xs font-bold text-white hover:bg-amber-700 shadow-sm transition">
                    Simpan Alih Tugas PPK
                </button>
            </div>
        </form>
    </x-modal>

    {{-- Modal: Belanja Langsung <= 50jt (PPBJ) --}}
    <x-modal id="modal-belanja-langsung" :show="$openBelanjaModal" title="Eksekusi Belanja Langsung" subtitle="Pembelian langsung dengan bukti kwitansi tanpa kontrak kerja" maxWidth="lg">
        <form action="{{ route('paket.belanja-langsung') }}" method="POST" enctype="multipart/form-data" @submit="onSubmitBelanjaLangsung($event)" class="space-y-4">
            @csrf
            <input type="hidden" name="from_modal_belanja_langsung" value="1">
            <input type="hidden" name="nomor_paket" x-model="selectedPaket">

            {{-- menampilkan ringkasan error validasi di bagian atas modal karena banner halaman utama tertutup overlay dialog. --}}
            @if($openBelanjaModal && $errors->hasAny(['nomor_paket', 'nomor_kwitansi_belanja', 'nominal_harga_akhir', 'file_dokumen_legalitas']))
                <div role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium space-y-1">
                    @foreach(['nomor_paket', 'nomor_kwitansi_belanja', 'nominal_harga_akhir', 'file_dokumen_legalitas'] as $modalErrField)
                        @error($modalErrField)
                            <p>{{ $message }}</p>
                        @enderror
                    @endforeach
                </div>
            @endif

            @error('file_kwitansi_belanja')
                <div x-show="!kwitansiTouched" role="alert" class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium">
                    {{ $message }}
                </div>
            @enderror

            <div
                x-show="kwitansiFileError"
                x-cloak
                role="alert"
                class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs font-medium"
                x-text="kwitansiFileError"
            ></div>

            <div>
                <label for="modal_nomor_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">
                    Nomor Kwitansi Pembelian Langsung <span class="text-rose-500">*</span>
                </label>
                <input
                    type="text"
                    id="modal_nomor_kwitansi"
                    name="nomor_kwitansi_belanja"
                    required
                    value="{{ old('from_modal_belanja_langsung') ? old('nomor_kwitansi_belanja') : ('KWT/PL/' . date('Ymd') . '/' . rand(100, 999)) }}"
                    class="w-full h-10 rounded-xl border {{ $errors->has('nomor_kwitansi_belanja') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white' }} px-3 text-xs text-slate-800 font-mono focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
                @error('nomor_kwitansi_belanja')
                    <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label for="modal_nominal_harga_akhir" class="block text-xs font-bold text-slate-700 mb-1">
                    Nominal Harga Akhir Realisasi (Rupiah)
                </label>
                {{-- membatasi nominal realisasi maksimal min(50 juta, perkiraan harga paket) sesuai aturan kendali pagu belanja langsung. --}}
                <x-rupiah-input
                    id="modal_nominal_harga_akhir"
                    name="nominal_harga_akhir"
                    :value="old('nominal_harga_akhir')"
                    min="1"
                    bind-max="belanjaMaxNominal"
                    placeholder="Kosongkan jika sama dengan perkiraan harga"
                    prefix-class="left-3 text-xs"
                    :input-class="'w-full h-10 rounded-xl border ' . ($errors->has('nominal_harga_akhir') ? 'border-rose-400 bg-rose-50/40' : 'border-slate-200 bg-white') . ' pl-9 pr-3 text-xs text-slate-800 font-mono focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20'"
                />
                @error('nominal_harga_akhir')
                    <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
                <p class="text-[11px] text-slate-500 mt-1">
                    Maksimal <span class="font-mono font-semibold text-slate-700" x-text="'Rp ' + Number(belanjaMaxNominal).toLocaleString('id-ID')">Rp 50.000.000</span> (tidak melebihi Perkiraan Harga paket); selisih hemat otomatis dikembalikan ke pos anggaran.
                </p>
            </div>

            <div class="space-y-3 p-3 rounded-xl bg-slate-50 border border-slate-200/80">
                <div>
                    <label for="modal_nama_vendor_bl" class="block text-xs font-bold text-slate-700 mb-1">
                        Nama Toko / Rekanan Penyedia Belanja Langsung
                    </label>
                    <input
                        type="text"
                        id="modal_nama_vendor_bl"
                        name="nama_vendor"
                        value="{{ old('nama_vendor') }}"
                        list="bl-vendor-list"
                        placeholder="Contoh: Toko Buku &amp; ATK Mitra Kampus"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                    />
                    <datalist id="bl-vendor-list">
                        @foreach($vendors as $v)
                            <option value="{{ $v->nama_vendor }}">{{ $v->nama_vendor }}</option>
                        @endforeach
                    </datalist>
                </div>

                <div>
                    <label for="modal_file_legalitas_bl" class="block text-xs font-bold text-slate-700 mb-1">
                        Unggah Dokumen Legalitas Rekanan (Opsional)
                    </label>
                    <input
                        type="file"
                        id="modal_file_legalitas_bl"
                        name="file_dokumen_legalitas"
                        accept=".pdf,image/*"
                        class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700"
                    />
                    @error('file_dokumen_legalitas')
                        <p class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <div>
                <label for="modal_jadwal_pengiriman_bl" class="block text-xs font-bold text-slate-700 mb-1">
                    Target Tanggal Pengiriman Barang / Jasa
                </label>
                <input
                    type="date"
                    id="modal_jadwal_pengiriman_bl"
                    name="jadwal_pengiriman"
                    value="{{ old('jadwal_pengiriman', date('Y-m-d', strtotime('+7 days'))) }}"
                    class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20"
                >
            </div>

            <div
                @dragover.prevent="isDraggingKwitansi = true"
                @dragleave.prevent="isDraggingKwitansi = false"
                @drop.prevent="onDropKwitansiFile($event)"
            >
                <label for="modal_file_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">
                    Unggah Berkas Kwitansi / Nota Pembelian (PDF/Gambar)
                </label>
                <input
                    type="file"
                    id="modal_file_kwitansi"
                    name="file_kwitansi_belanja"
                    accept=".pdf,image/*"
                    @change="onChangeKwitansiFile($event)"
                    :class="(kwitansiFileError || (!kwitansiTouched && {{ $errors->has('file_kwitansi_belanja') ? 'true' : 'false' }}))
                        ? 'border-rose-400 bg-rose-50/40'
                        : (isDraggingKwitansi ? 'border-teal-500 bg-teal-50/40' : 'border-slate-200 bg-white')"
                    class="w-full rounded-xl border p-2 text-xs text-slate-600 transition file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700"
                >
                @error('file_kwitansi_belanja')
                    <p x-show="!kwitansiTouched" class="text-[11px] text-rose-600 mt-1 font-medium">{{ $message }}</p>
                @enderror
                <p x-show="kwitansiFileError" x-cloak class="text-[11px] text-rose-600 mt-1 font-medium" x-text="kwitansiFileError"></p>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                <button type="button" @click="$dispatch('close-modal', 'modal-belanja-langsung')" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-teal-600 text-xs font-bold text-white hover:bg-teal-700 shadow-sm transition">
                    Simpan Bukti Belanja
                </button>
            </div>
        </form>
    </x-modal>
