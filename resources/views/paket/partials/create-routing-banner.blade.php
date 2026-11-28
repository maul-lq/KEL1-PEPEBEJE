{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk banner reaktif penentu jalur pengadaan (Belanja Langsung,
              Pejabat Pengadaan, atau PPK Mandiri) berdasarkan perkiraan harga (HPS).
--}}
{{--
  Partial Banner Jalur Pengadaan Reaktif (`paket.partials.create-routing-banner`).

  Tujuan: memisahkan blok indikator warna ambang batas HPS dan ringkasan aturannya agar
          halaman registrasi paket tetap di bawah batas panjang ideal.
  Parameter (Scope Alpine `paketCreate`):
    - `routing()` (Function) : mengembalikan `'langsung' | 'pp' | 'ppk' | null`.
  Nilai kembali: Blok HTML banner status jalur pengadaan dinamis.
  Contoh pemanggilan: `@include('paket.partials.create-routing-banner')`
--}}
        {{-- 3. Dynamic Reactive Routing Banner --}}
        <div class="mb-6 rounded-2xl p-4 transition-all duration-300"
             :class="{
                'bg-slate-50 border border-slate-200 text-slate-600': routing() === null,
                'bg-teal-50 border border-teal-200 text-teal-900': routing() === 'langsung',
                'bg-amber-50 border border-amber-200 text-amber-900': routing() === 'pp',
                'bg-purple-50 border border-purple-200 text-purple-900': routing() === 'ppk'
             }"
        >
            <div class="flex items-start gap-3">
                <div class="size-9 rounded-xl flex items-center justify-center shrink-0"
                     :class="{
                        'bg-slate-200 text-slate-600': routing() === null,
                        'bg-teal-600 text-white': routing() === 'langsung',
                        'bg-amber-600 text-white': routing() === 'pp',
                        'bg-purple-600 text-white': routing() === 'ppk'
                     }"
                >
                    <svg class="size-5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                </div>

                <div class="flex-1 min-w-0">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="text-xs font-bold uppercase tracking-wider">Jalur Pengadaan:</span>
                        <template x-if="routing() === 'langsung'">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-teal-100 text-teal-800">
                                &le; Rp 50 Juta &bull; Belanja Langsung
                            </span>
                        </template>
                        <template x-if="routing() === 'pp'">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-amber-100 text-amber-800">
                                &gt; Rp 50 Jt s.d &le; Rp 200 Jt &bull; Pejabat Pengadaan
                            </span>
                        </template>
                        <template x-if="routing() === 'ppk'">
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-bold bg-purple-100 text-purple-800">
                                &gt; Rp 200 Juta &bull; PPK Mandiri
                            </span>
                        </template>
                        <template x-if="routing() === null">
                            <span class="text-xs text-slate-400 italic">Pilih usulan atau isi perkiraan harga untuk menentukan jalur pengadaan</span>
                        </template>
                    </div>

                    <p class="text-xs mt-1 leading-relaxed" x-show="routing() === 'langsung'">
                        <strong>Aturan:</strong> Nilai &le; Rp 50 Juta diproses sebagai Belanja Langsung dengan bukti kwitansi (tanpa kontrak).
                    </p>
                    <p class="text-xs mt-1 leading-relaxed" x-show="routing() === 'pp'">
                        <strong>Aturan:</strong> Nilai 50&ndash;200 Juta ditugaskan ke Pejabat Pengadaan, disetujui PPK, lalu Unit Pengadaan mengunggah dokumen kontrak dan rekanan.
                    </p>
                    <p class="text-xs mt-1 leading-relaxed" x-show="routing() === 'ppk'">
                        <strong>Aturan:</strong> Nilai &gt; Rp 200 Juta ditugaskan ke PPK hingga pelaksanaan belanja tanpa memo Unit Pengadaan.
                    </p>
                </div>
            </div>
        </div>
