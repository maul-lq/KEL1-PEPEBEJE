{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan ringkasan dokumen turunan tahap 5–8 (Kontrak/Kwitansi,
              Serah Terima Barang, Pencairan Dana), berita acara reviu PP/PPK, dan riwayat mutasi PPK.
--}}
{{--
  Partial Dokumen Siklus Lanjutan & Jejak Audit (`paket.partials.show-siklus-and-audit`).

  Tujuan: memisahkan bagian 5–7 detail paket agar pembaca dapat langsung melihat status kontrak,
          BAST, pembayaran, catatan reviu, dan alih tugas PPK secara terstruktur.
  Parameter:
    - `$paket` (PaketPengadaan) : entitas paket lengkap dengan relasi siklus dan audit PPK.
    - `$isBelanjaLangsung` (bool) : penanda jalur <= Rp 50 juta agar panel kontrak menyesuaikan ke kwitansi.
  Nilai kembali: Blok HTML tiga seksi dokumen siklus, berita acara reviu, dan riwayat mutasi PPK.
  Contoh pemanggilan: `@include('paket.partials.show-siklus-and-audit')`
--}}
    {{-- 5. Dokumen Turunan Siklus Berikutnya (SPK, BAST, Pembayaran) --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <h3 class="text-sm font-bold text-[#213153] mb-4">Dokumen Rangkaian Siklus Pengadaan</h3>
        <div class="grid grid-cols-1 md:grid-cols-3 gap-4">

            {{-- Dokumen Perikatan / Kwitansi --}}
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between">
                <div>
                    @if($isBelanjaLangsung)
                        <span class="text-[10px] font-bold uppercase tracking-wider text-teal-600">Tahap 5: Belanja Langsung (Kwitansi)</span>
                        <h4 class="text-sm font-bold text-slate-800 mt-1">
                            {{ $paket->nomor_kwitansi_belanja ?? 'Belum Ada Kwitansi' }}
                        </h4>
                        <p class="text-xs text-slate-500 mt-1">
                            Realisasi: Rp {{ number_format($paket->nominal_harga_akhir ?: $paket->nilai_hps, 0, ',', '.') }}
                        </p>
                        @if($paket->file_kwitansi_belanja)
                            <a href="{{ asset('storage/' . $paket->file_kwitansi_belanja) }}" target="_blank" class="text-[11px] text-teal-700 underline mt-1 block font-semibold">
                                Unduh Kwitansi Pembelian (PDF/Foto)
                            </a>
                        @endif
                    @else
                        <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tahap 5: Dokumen Kontrak</span>
                        <h4 class="text-sm font-bold text-slate-800 mt-1">
                            {{ $paket->kontrakSpk->nomor_spk ?? 'Belum Diterbitkan' }}
                        </h4>
                        @if($paket->kontrakSpk)
                            <p class="text-xs text-slate-500 mt-1">Tipe: {{ strtoupper($paket->kontrakSpk->tipe_dokumen ?? 'SPK') }} &bull; Nilai: Rp {{ number_format($paket->kontrakSpk->nilai_kontrak, 0, ',', '.') }}</p>
                        @else
                            <p class="text-xs text-slate-400 mt-1">Menunggu reviu teknis atau penerbitan kontrak.</p>
                        @endif
                    @endif
                </div>
                <div class="mt-4 pt-3 border-t border-slate-200/60">
                    @if(! $isBelanjaLangsung)
                        <a href="{{ route('kontrak.index') }}" class="text-xs font-bold text-[#0969da] hover:underline">
                            Buka Modul Kontrak &rarr;
                        </a>
                    @else
                        <span class="text-xs text-slate-400">Kwitansi sah Belanja Langsung</span>
                    @endif
                </div>
            </div>

            {{-- Dokumen Serah Terima --}}
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tahap 7: Serah Terima Barang</span>
                    @php
                        $bast = $paket->penerimaanBarang->first();
                    @endphp
                    <h4 class="text-sm font-bold text-slate-800 mt-1">
                        {{ $bast->nomor_bast ?? 'Belum Diperiksa' }}
                    </h4>
                    @if($bast)
                        <p class="text-xs text-slate-500 mt-1">Status: {{ strtoupper($bast->kondisi_barang ?? 'Diterima') }}</p>
                    @else
                        <p class="text-xs text-slate-400 mt-1">Menunggu barang dikirim rekanan &amp; diperiksa Perlengkapan.</p>
                    @endif
                </div>
                <div class="mt-4 pt-3 border-t border-slate-200/60">
                    <a href="{{ route('penerimaan.index') }}" class="text-xs font-bold text-[#0969da] hover:underline">
                        Buka Modul Penerimaan &rarr;
                    </a>
                </div>
            </div>

            {{-- Dokumen Pembayaran --}}
            <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 flex flex-col justify-between">
                <div>
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Tahap 8: Pencairan Dana</span>
                    @php
                        $bayar = $paket->pembayaran->first();
                    @endphp
                    <h4 class="text-sm font-bold text-slate-800 mt-1">
                        {{ $bayar->nomor_pembayaran ?? 'Belum Diajukan' }}
                    </h4>
                    @if($bayar)
                        <p class="text-xs text-slate-500 mt-1">Status: {{ strtoupper($bayar->status_pembayaran ?? 'Diproses') }}</p>
                    @else
                        <p class="text-xs text-slate-400 mt-1">Menunggu serah terima selesai untuk pengajuan bayar.</p>
                    @endif
                </div>
                <div class="mt-4 pt-3 border-t border-slate-200/60">
                    <a href="{{ route('pembayaran.index') }}" class="text-xs font-bold text-[#0969da] hover:underline">
                        Buka Modul Pembayaran &rarr;
                    </a>
                </div>
            </div>

        </div>
    </div>

    {{-- 6. Berita Acara Telaah & Persetujuan Dokumen Pengadaan (BPMN Fase 2 - N30, N33, N35, N36) --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80 space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-slate-100">
            <div>
                <h3 class="text-sm font-bold text-[#213153] flex items-center gap-2">
                    <svg class="size-4 text-[#0969da]" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z"/></svg>
                    <span>Berita Acara Telaah &amp; Persetujuan Dokumen Pengadaan</span>
                    <span class="text-xs font-normal text-slate-400 font-mono">(Pejabat Pengadaan &amp; PPK)</span>
                </h3>
            </div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-blue-50 text-[#0969da] border border-blue-200 font-mono">
                    Putaran Aktif #{{ $paket->putaranReviuAktif() }}
                </span>
                <span class="px-2.5 py-1 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                    {{ $paket->reviuDokumen->count() }} Catatan Reviu
                </span>
            </div>
        </div>

        @php
            $reviuTerakhirShow = $paket->reviuDokumen->sortBy('putaran_ke')->last();
            $sedangMenungguReviuUlang = $reviuTerakhirShow
                && $reviuTerakhirShow->status_reviu === 'perlu_perbaikan'
                && in_array($paket->status_paket, ['terdaftar', 'reviu_dokumen', 'menunggu_approval_ppk'], true);
        @endphp
        @if($sedangMenungguReviuUlang)
            <div class="p-3.5 rounded-xl border border-blue-200 bg-blue-50/70 text-xs text-blue-900 flex items-center justify-between gap-3">
                <span>
                    <strong>Putaran #{{ $paket->putaranReviuAktif() }} (Menunggu Telaah Ulang):</strong>
                    Dokumen perbaikan telah dikirim ulang oleh Unit Pengadaan ke antrean penelaah terkait.
                </span>
                @if($paket->file_dokumen_pengadaan)
                    <a href="{{ asset('storage/' . $paket->file_dokumen_pengadaan) }}" target="_blank" class="font-bold text-[#0969da] hover:underline shrink-0">
                        Lihat Berkas Revisi &rarr;
                    </a>
                @endif
            </div>
        @endif

        @if($paket->reviuDokumen->isEmpty())
            <div class="text-center py-6 text-xs text-slate-400 bg-slate-50 rounded-xl border border-dashed border-slate-200">
                Belum ada catatan reviu atau persetujuan dokumen pengadaan yang tercatat pada paket ini.
            </div>
        @else
            <div class="space-y-3">
                @foreach($paket->reviuDokumen as $rd)
                    <div class="p-4 rounded-xl border border-slate-200 bg-slate-50/50 space-y-2">
                        <div class="flex items-center justify-between">
                            <div class="flex items-center gap-2">
                                <span class="font-mono font-bold text-xs text-[#0969da]">Putaran #{{ $rd->putaran_ke }}</span>
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $rd->role_reviewer === 'ppk' ? 'bg-purple-100 text-purple-800' : 'bg-blue-100 text-blue-800' }}">
                                    {{ strtoupper($rd->role_reviewer) }}
                                </span>
                                <span class="text-xs font-semibold text-slate-700">&bull; {{ $rd->user->nama ?? '-' }}</span>
                            </div>
                            <x-status-badge :status="$rd->status_reviu" size="sm" />
                        </div>
                        <div class="rounded-lg bg-white p-3 border border-slate-200/80 text-xs text-slate-700 leading-relaxed">
                            <span class="font-bold text-slate-800 block mb-0.5">Catatan / Berita Acara Rekomendasi:</span>
                            {{ $rd->catatan_perbaikan ?: 'Dokumen pengadaan disetujui tanpa catatan perbaikan tambahan.' }}
                        </div>
                        <div class="text-[10px] text-slate-400 text-right">
                            {{ $rd->tanggal_reviu ? \Carbon\Carbon::parse($rd->tanggal_reviu)->format('d/m/Y H:i') : '-' }}
                        </div>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    {{-- 7. Riwayat Penugasan & Mutasi PPK Paket Ini --}}
    @if($paket->riwayatPpk && $paket->riwayatPpk->isNotEmpty())
        <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
            <h3 class="text-sm font-bold text-[#213153] mb-3">Riwayat Pengalihan Tugas PPK (Paket Ini)</h3>
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase">
                            <th class="px-4 py-2.5">Waktu</th>
                            <th class="px-4 py-2.5">PPK Lama</th>
                            <th class="px-4 py-2.5">PPK Baru</th>
                            <th class="px-4 py-2.5">Ditetapkan Oleh</th>
                            <th class="px-4 py-2.5">Alasan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($paket->riwayatPpk as $rw)
                            <tr>
                                <td class="px-4 py-3 font-mono text-slate-500">
                                    {{ $rw->tanggal_penugasan ? \Carbon\Carbon::parse($rw->tanggal_penugasan)->format('d/m/Y H:i') : '-' }}
                                </td>
                                <td class="px-4 py-3 text-slate-600">{{ $rw->ppkLama->nama ?? 'Awal' }}</td>
                                <td class="px-4 py-3 font-semibold text-emerald-700">{{ $rw->ppkBaru->nama ?? '-' }}</td>
                                <td class="px-4 py-3 text-slate-700">{{ $rw->user->nama ?? ($rw->userPenetap->nama ?? 'Sistem') }}</td>
                                <td class="px-4 py-3 text-slate-600">{{ $rw->alasan_pengalihan ?? ($rw->alasan_perubahan ?? '-') }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @endif
