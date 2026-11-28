{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan daftar jadwal pengingat berkala dan jatuh tempo
              pembayaran pada tab `jadwal` di halaman pusat Notifikasi dan Pengingat.
--}}
{{--
  Partial Tab Jadwal Pengingat Berkala (`notifikasi.partials.index-jadwal-list`).

  Tujuan: memisahkan tampilan daftar reminder terjadwal read-only (status aktif/selesai dan
          frekuensi pengulangan) dari daftar kotak masuk notifikasi personal.
  Parameter:
    - `$jadwalList` (LengthAwarePaginator<Reminder>) : daftar jadwal pengingat terfilter.
  Nilai kembali: Blok HTML daftar jadwal pengingat beserta paginasinya.
  Contoh pemanggilan: `@include('notifikasi.partials.index-jadwal-list')`
--}}
            <!-- TAB READ-ONLY JADWAL PENGINGAT BERKALA & JATUH TEMPO -->
            <div class="divide-y divide-slate-100">
                @forelse($jadwalList as $jadwal)
                    @php
                        $isJadwalAktif = (bool) $jadwal->is_active;
                        $paketJadwal = $jadwal->paket;
                        $refKode = $paketJadwal ? ($paketJadwal->nomor_surat ?: $paketJadwal->nomor_paket) : ($jadwal->nomor_pembayaran ?? '-');
                        $refNama = $paketJadwal?->nama_paket ?? ($jadwal->pembayaran?->nomor_pembayaran ? 'Tagihan '.$jadwal->pembayaran->nomor_pembayaran : 'Pengadaan Terjadwal');
                    @endphp
                    <div class="p-4 flex flex-wrap items-center justify-between gap-4 {{ $isJadwalAktif ? 'bg-white' : 'bg-slate-50/70' }} hover:bg-slate-50 transition-colors">
                        <div class="flex items-start gap-3.5 min-w-0 flex-1">
                            <div class="size-9 rounded-full flex items-center justify-center shrink-0 {{ $isJadwalAktif ? ($jadwal->is_recurring ? 'bg-indigo-600 text-white' : 'bg-amber-500 text-white') : 'bg-slate-300 text-slate-600' }}">
                                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                </svg>
                            </div>

                            <div class="min-w-0 flex-1 space-y-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <h3 class="text-xs sm:text-sm font-semibold text-[#213153]">
                                        {{ $jadwal->judul_alert }}
                                    </h3>
                                    <span class="rounded-md px-2 py-0.5 text-[10px] font-semibold {{ $jadwal->is_recurring ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-800' }}">
                                        {{ $jadwal->frekuensi_label }}
                                    </span>
                                    <span class="rounded-md px-2 py-0.5 text-[10px] font-semibold {{ $isJadwalAktif ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                        {{ $isJadwalAktif ? 'Aktif' : 'Selesai / Nonaktif' }}
                                    </span>
                                </div>

                                <p class="text-[11px] font-mono text-slate-500">
                                    {{ $refKode }} · {{ $refNama }}
                                </p>
                                <p class="text-[11px] text-slate-600 leading-relaxed">
                                    {{ $jadwal->pesan_alert }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-col items-end gap-1 shrink-0 text-right">
                            <span class="text-[11px] font-semibold text-[#213153]">
                                {{ $isJadwalAktif ? 'Jadwal berikutnya:' : 'Terjadwal pada:' }}
                                {{ $jadwal->waktu_trigger ? $jadwal->waktu_trigger->translatedFormat('d M Y, H:i') : '-' }}
                            </span>
                            @if($jadwal->last_triggered_at)
                                <span class="text-[10px] text-slate-400">
                                    Terakhir dikirim: {{ $jadwal->last_triggered_at->translatedFormat('d M Y, H:i') }}
                                </span>
                            @else
                                <span class="text-[10px] text-slate-400">
                                    {{ $jadwal->kategori_jadwal_label }} · Menunggu tanggal pemicu
                                </span>
                            @endif
                        </div>
                    </div>
                @empty
                    <div class="p-12 text-center">
                        <svg class="size-10 text-slate-300 mx-auto mb-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <h3 class="text-sm font-bold text-[#213153]">Belum Ada Jadwal Pengingat</h3>
                        <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">
                            Jadwal pengingat dibuat secara otomatis saat kontrak, belanja langsung, atau tagihan pembayaran dicatat di sistem.
                        </p>
                    </div>
                @endforelse
            </div>

            @if($jadwalList->hasPages())
                <div class="px-4 py-3 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between">
                    <div class="text-xs text-slate-500">
                        Menampilkan {{ $jadwalList->firstItem() }} - {{ $jadwalList->lastItem() }} dari {{ $jadwalList->total() }} jadwal
                    </div>
                    <div>
                        {{ $jadwalList->links() }}
                    </div>
                </div>
            @endif
