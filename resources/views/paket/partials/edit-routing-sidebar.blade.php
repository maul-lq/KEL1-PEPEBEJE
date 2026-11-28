{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk kolom kanan halaman perbaikan paket (`paket.edit`) yang
              menampilkan pratinjau jalur pengadaan reaktif, rujukan surat & MAK, dan tombol submit.
--}}
{{--
  Partial Kolom Kanan Pratinjau Jalur & Submit (`paket.partials.edit-routing-sidebar`).

  Tujuan: memisahkan panel samping klasifikasi ambang HPS dan informasi pos anggaran dari
          kolom kiri formulir teknis perbaikan dokumen pengadaan.
  Parameter:
    - `$paket` (PaketPengadaan) : entitas paket yang sedang diperbaiki.
    - `$makObj` (AnggaranMak|null) : pos anggaran terkait permohonan.
    - `$sisaMak` (float) : sisa saldo pagu pos anggaran aktif.
  Nilai kembali: Blok HTML kolom kanan pada grid form `paket.edit`.
  Contoh pemanggilan: `@include('paket.partials.edit-routing-sidebar')`
--}}
            {{-- Kolom Kanan: Preview Gateway BPMN N28 & Berkas Usulan --}}
            <div class="space-y-6">

                {{-- Status Klasifikasi Alur Pengadaan --}}
                <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 space-y-4">
                    <h3 class="text-xs font-bold text-slate-700 uppercase tracking-wider">
                        Jalur Pengadaan Berdasarkan Perkiraan Harga
                    </h3>

                    {{-- Jalur 1: <= 50 Juta --}}
                    <div
                        class="p-4 rounded-xl border transition-all"
                        :class="routing() === 'langsung' ? 'bg-blue-50 border-blue-300 ring-2 ring-[#0969da]/20' : 'bg-slate-50 border-slate-200 opacity-60'"
                    >
                        <div class="flex items-center gap-2">
                            <span class="size-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0"
                                  :class="routing() === 'langsung' ? 'bg-[#0969da] text-white' : 'bg-slate-200 text-slate-600'">
                                1
                            </span>
                            <span class="text-xs font-bold text-slate-800">&le; Rp 50.000.000</span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-2 leading-relaxed">
                            <strong>Belanja Langsung:</strong> Pembelian langsung oleh Unit Pengadaan dengan kwitansi (tanpa PPK).
                        </p>
                    </div>

                    {{-- Jalur 2: 50 s.d. 200 Juta --}}
                    <div
                        class="p-4 rounded-xl border transition-all"
                        :class="routing() === 'pp' ? 'bg-blue-50 border-blue-300 ring-2 ring-[#0969da]/20' : 'bg-slate-50 border-slate-200 opacity-60'"
                    >
                        <div class="flex items-center gap-2">
                            <span class="size-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0"
                                  :class="routing() === 'pp' ? 'bg-[#0969da] text-white' : 'bg-slate-200 text-slate-600'">
                                2
                            </span>
                            <span class="text-xs font-bold text-slate-800">&gt; Rp 50 Jt s.d. Rp 200 Jt</span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-2 leading-relaxed">
                            <strong>Jalur Pejabat Pengadaan:</strong> Ditelaah Pejabat Pengadaan sebelum diteruskan ke PPK.
                        </p>
                    </div>

                    {{-- Jalur 3: > 200 Juta --}}
                    <div
                        class="p-4 rounded-xl border transition-all"
                        :class="routing() === 'ppk' ? 'bg-blue-50 border-blue-300 ring-2 ring-[#0969da]/20' : 'bg-slate-50 border-slate-200 opacity-60'"
                    >
                        <div class="flex items-center gap-2">
                            <span class="size-6 rounded-full text-xs font-bold flex items-center justify-center shrink-0"
                                  :class="routing() === 'ppk' ? 'bg-[#0969da] text-white' : 'bg-slate-200 text-slate-600'">
                                3
                            </span>
                            <span class="text-xs font-bold text-slate-800">&gt; Rp 200.000.000</span>
                        </div>
                        <p class="text-[11px] text-slate-600 mt-2 leading-relaxed">
                            <strong>Jalur PPK:</strong> Langsung diperiksa dan disetujui PPK tanpa Pejabat Pengadaan.
                        </p>
                    </div>
                </div>

                {{-- Informasi Berkas Usulan Permohonan --}}
                <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200/80 space-y-3">
                    <h3 class="text-xs font-bold text-slate-700">Rujukan Surat &amp; Anggaran</h3>
                    <div class="text-xs space-y-2">
                        <div class="flex justify-between py-1 border-b border-slate-100">
                            <span class="text-slate-500">Nomor Surat:</span>
                            <span class="font-mono font-bold text-slate-800">{{ $paket->nomor_surat }}</span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-100">
                            <span class="text-slate-500">Unit Pengusul:</span>
                            <span class="font-medium text-slate-800">{{ $paket->permohonan?->unit?->nama_unit ?? 'Unit Kerja PNJ' }}</span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-100">
                            <span class="text-slate-500">Kode Pos Anggaran:</span>
                            <span class="font-mono font-bold text-[#0969da]">{{ $makObj?->kode_mak ?? '-' }}</span>
                        </div>
                        <div class="flex justify-between py-1 border-b border-slate-100">
                            <span class="text-slate-500">Sisa Pos Anggaran:</span>
                            <span class="font-mono font-bold text-emerald-600">Rp {{ number_format($sisaMak, 0, ',', '.') }}</span>
                        </div>
                    </div>
                </div>

                {{-- Tombol Aksi Simpan & Submit Ulang --}}
                <div class="rounded-2xl bg-white p-5 shadow-sm border border-slate-200/80 space-y-3">
                    <button
                        type="submit"
                        class="w-full h-11 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm hover:shadow transition flex items-center justify-center gap-2"
                    >
                        <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M5 13l4 4L19 7"/></svg>
                        Simpan &amp; Teruskan Ulang Dokumen
                    </button>
                    <a
                        href="{{ route('paket.index') }}"
                        class="w-full h-10 rounded-xl border border-slate-200 bg-white text-xs font-bold text-slate-600 hover:bg-slate-50 transition flex items-center justify-center"
                    >
                        Batal
                    </a>
                </div>

            </div>
