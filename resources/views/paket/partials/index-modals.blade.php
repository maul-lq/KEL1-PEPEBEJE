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
          `modal-belanja-langsung`) agar tidak membebani pembacaan tabel utama.
  Parameter:
    - `$permohonanDisetujui` (Collection<PermohonanPengadaan>) : pilihan surat induk pemecahan jenis.
    - `$paketList` (LengthAwarePaginator<PaketPengadaan>) : daftar paket untuk modal alih tugas PPK.
    - `$ppkUsers` (Collection<User>) : pilihan akun PPK pengganti.
    - `$vendors` (Collection<Vendor>) : saran rekanan pada modal belanja langsung.
  Nilai kembali: Blok HTML tiga komponen `<x-modal>` di dalam ruang lingkup `paketIndexPage`.
  Contoh pemanggilan: `@include('paket.partials.index-modals')`
--}}
    {{-- Modal: Pecah Jenis Pengadaan --}}
    <x-modal id="modal-split-jenis" title="Pecah Jenis Pengadaan" subtitle="Pisahkan usulan berdasarkan Barang, Jasa, atau Konstruksi" maxWidth="2xl">
        <form action="{{ route('paket.split-jenis') }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <label for="modal_nomor_surat_induk" class="block text-xs font-bold text-slate-700 mb-1">
                    Pilih Surat Permohonan Induk <span class="text-rose-500">*</span>
                </label>
                <select id="modal_nomor_surat_induk" name="nomor_surat_induk" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                    <option value="">-- Pilih Berkas Permohonan Induk Disetujui --</option>
                    @foreach($permohonanDisetujui as $p)
                        <option value="{{ $p->nomor_surat }}">
                            [{{ $p->nomor_surat }}] {{ $p->perihal }} (Pagu: Rp {{ number_format($p->anggaran_diajukan ?? $p->estimasi_total_pagu, 0, ',', '.') }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
                <div>
                    <label for="modal_nomor_surat_baru" class="block text-xs font-bold text-slate-700 mb-1">
                        Nomor Surat Baru <span class="text-rose-500">*</span>
                    </label>
                    <input type="text" id="modal_nomor_surat_baru" name="nomor_surat_baru" required placeholder="Contoh: 123/PNJ/2026.PBJ.1" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                </div>

                <div>
                    <label for="modal_jenis_pengadaan_split" class="block text-xs font-bold text-slate-700 mb-1">
                        Jenis Pengadaan Pecahan <span class="text-rose-500">*</span>
                    </label>
                    <select id="modal_jenis_pengadaan_split" name="jenis_pengadaan_split" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                        <option value="barang">Pengadaan Barang</option>
                        <option value="jasa">Pengadaan Jasa Lainnya</option>
                        <option value="konstruksi">Pekerjaan Konstruksi</option>
                        <option value="jasa_konsultansi">Jasa Konsultansi</option>
                    </select>
                </div>
            </div>

            <div>
                <label for="modal_judul_pengadaan" class="block text-xs font-bold text-slate-700 mb-1">
                    Judul Pengadaan Paket Hasil Pemecahan <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="modal_judul_pengadaan" name="judul_pengadaan" required placeholder="Contoh: Pengadaan Komputer Server AI (Pecahan Barang)" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
            </div>

            <div>
                <label for="modal_estimasi_total_pagu" class="block text-xs font-bold text-slate-700 mb-1">
                    Nominal Pagu Pecahan (Rupiah) <span class="text-rose-500">*</span>
                </label>
                <input type="number" id="modal_estimasi_total_pagu" name="estimasi_total_pagu" step="0.01" min="1" required placeholder="Contoh: 45000000" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
            </div>

            <div>
                <label for="modal_alasan_pemecahan" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan Pemecahan Jenis Pengadaan <span class="text-rose-500">*</span>
                </label>
                <textarea id="modal_alasan_pemecahan" name="alasan_pemecahan" rows="3" required placeholder="Jelaskan kebutuhan pemisahan jenis pengadaan (misal: pemisahan belanja modal komputer server dan belanja jasa instalasi jaringan)..." class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"></textarea>
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                <button type="button" @click="$dispatch('close-modal', 'modal-split-jenis')" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition">
                    Proses Pemecahan Berkas
                </button>
            </div>
        </form>
    </x-modal>

    {{-- Modal: Alih Tugas Penugasan PPK --}}
    <x-modal id="modal-reassign-ppk" title="Alih Tugas Penugasan PPK" subtitle="Pengalihan paket pengadaan ke PPK pengganti" maxWidth="lg">
        <form action="{{ route('paket.reassign-ppk') }}" method="POST" class="space-y-4">
            @csrf

            <div>
                <label for="modal_kode_paket" class="block text-xs font-bold text-slate-700 mb-1">
                    Pilih Paket Pengadaan <span class="text-rose-500">*</span>
                </label>
                <select id="modal_kode_paket" name="kode_paket" x-model="selectedPaket" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                    <option value="">-- Pilih Paket Pengadaan --</option>
                    @foreach($paketList as $pkt)
                        <option value="{{ $pkt->nomor_paket }}">
                            [{{ $pkt->kode_paket ?? $pkt->nomor_paket }}] {{ $pkt->nama_paket }} (PPK saat ini: {{ $pkt->ppkUser->nama ?? 'Belum Ditugaskan' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="modal_id_user_ppk_baru" class="block text-xs font-bold text-slate-700 mb-1">
                    Pilih Akun PPK Pengganti <span class="text-rose-500">*</span>
                </label>
                <select id="modal_id_user_ppk_baru" name="id_user_ppk_baru" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20">
                    <option value="">-- Pilih PPK Aktif --</option>
                    @foreach($ppkUsers as $ppk)
                        <option value="{{ $ppk->id_user }}">
                            {{ $ppk->nama }} &bull; {{ $ppk->jabatan ?? 'Pejabat Pembuat Komitmen' }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="modal_alasan_pengalihan" class="block text-xs font-bold text-slate-700 mb-1">
                    Alasan Perubahan / Alih Tugas Penugasan PPK <span class="text-rose-500">*</span>
                </label>
                <textarea id="modal_alasan_pengalihan" name="alasan_pengalihan" rows="3" required placeholder="Tuliskan alasan resmi alih tugas (misal: rotasi tugas dinas, beban kerja paket, atau penugasan surat perintah pimpinan)..." class="w-full rounded-xl border border-slate-200 bg-white p-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"></textarea>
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
    <x-modal id="modal-belanja-langsung" title=" Belanja Langsung" subtitle="Pembelian langsung dengan bukti kwitansi tanpa kontrak kerja" maxWidth="lg">
        <form action="{{ route('paket.belanja-langsung') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <input type="hidden" name="nomor_paket" x-model="selectedPaket">

            <div>
                <label for="modal_nomor_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">
                    Nomor Kwitansi Pembelian Langsung <span class="text-rose-500">*</span>
                </label>
                <input type="text" id="modal_nomor_kwitansi" name="nomor_kwitansi_belanja" required value="KWT/PL/{{ date('Ymd') }}/{{ rand(100, 999) }}" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
            </div>

            <div>
                <label for="modal_nominal_harga_akhir" class="block text-xs font-bold text-slate-700 mb-1">
                    Nominal Harga Akhir Realisasi (Rupiah)
                </label>
                {{-- mempertahankan batas atas HTML `max="50000000"` karena jalur belanja langsung dilarang melewati ambang Rp 50 juta. --}}
                <input type="number" id="modal_nominal_harga_akhir" name="nominal_harga_akhir" step="0.01" min="1" max="50000000" placeholder="Kosongkan jika sama dengan perkiraan harga" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
                <p class="text-[11px] text-slate-500 mt-1">
                    Maksimal Rp 50.000.000 dan tidak melebihi Perkiraan Harga paket; selisih hemat otomatis dikembalikan ke pos anggaran.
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
                </div>
            </div>

            <div>
                <label for="modal_jadwal_pengiriman_bl" class="block text-xs font-bold text-slate-700 mb-1">
                    Target Tanggal Pengiriman Barang / Jasa
                </label>
                <input type="date" id="modal_jadwal_pengiriman_bl" name="jadwal_pengiriman" value="{{ date('Y-m-d', strtotime('+7 days')) }}" class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-teal-500 focus:ring-2 focus:ring-teal-500/20">
            </div>

            <div>
                <label for="modal_file_kwitansi" class="block text-xs font-bold text-slate-700 mb-1">
                    Unggah Berkas Kwitansi / Nota Pembelian (PDF/Gambar)
                </label>
                <input type="file" id="modal_file_kwitansi" name="file_kwitansi_belanja" accept=".pdf,image/*" class="w-full text-xs text-slate-600 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-teal-50 file:text-teal-700">
            </div>

            <div class="flex items-center justify-end gap-2.5 pt-3 border-t border-slate-100">
                <button type="button" @click="$dispatch('close-modal', 'modal-belanja-langsung')" class="px-4 py-2 rounded-xl border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-50 transition">
                    Batal
                </button>
                <button type="submit" class="px-5 py-2 rounded-xl bg-teal-600 text-xs font-bold text-white hover:bg-teal-700 shadow-sm transition">
                    Simpan Belanja Langsung
                </button>
            </div>
        </form>
    </x-modal>
