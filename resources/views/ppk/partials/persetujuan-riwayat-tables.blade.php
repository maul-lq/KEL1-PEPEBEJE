{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan dua tabel riwayat keputusan PPK tahap 4
              (dokumen disetujui PPK dan dokumen dikembalikan ke Unit Pengadaan).
--}}
{{--
  Partial Tabel Riwayat Putusan Dokumen PPK (`ppk.partials.persetujuan-riwayat-tables`).

  Tujuan: memisahkan tabel riwayat putusan historis PPK dari daftar kartu antrean aktif.
  Parameter:
    - `$riwayatDisetujui` (Collection<PaketPengadaan>) : daftar paket yang telah disetujui PPK.
    - `$riwayatDitolak` (Collection<PaketPengadaan>) : daftar paket yang dikembalikan untuk perbaikan.
  Nilai kembali: Blok HTML dua kartu tabel riwayat keputusan PPK.
  Contoh pemanggilan: `@include('ppk.partials.persetujuan-riwayat-tables')`
--}}
    <!-- 5. RIWAYAT DOKUMEN YANG TELAH DIPUTUSKAN OLEH PPK -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 items-start pt-4">

        <!-- Riwayat Disetujui -->
        <div class="rounded-2xl bg-white p-6 shadow-xs border border-slate-200/80 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="size-2 rounded-full bg-emerald-500"></span>
                    <h3 class="text-sm font-bold text-[#213153]">Riwayat Dokumen Disetujui PPK</h3>
                </div>
                <span class="text-xs font-mono font-bold text-emerald-700">{{ $riwayatDisetujui->count() }} Paket</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-100">
                            <th class="px-3 py-2.5">Nomor Paket</th>
                            <th class="px-3 py-2.5">Nama Paket</th>
                            <th class="px-3 py-2.5">Perkiraan Harga</th>
                            <th class="px-3 py-2.5 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($riwayatDisetujui as $rSetuju)
                            <tr class="hover:bg-slate-50/50">
                                <td class="px-3 py-2.5 font-mono font-bold text-[#087F79]">{{ $rSetuju->nomor_paket }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold">{{ $rSetuju->nama_paket }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $rSetuju->permohonan->unit->nama_unit ?? '-' }}</div>
                                </td>
                                <td class="px-3 py-2.5 font-mono">Rp {{ number_format($rSetuju->nilai_hps, 0, ',', '.') }}</td>
                                <td class="px-3 py-2.5 text-center">
                                    <x-status-badge :status="$rSetuju->status_paket" size="sm" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-4 text-center text-slate-400 italic">Belum ada riwayat dokumen yang disetujui.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Riwayat Dikembalikan / Perlu Perbaikan -->
        <div class="rounded-2xl bg-white p-6 shadow-xs border border-slate-200/80 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100">
                <div class="flex items-center gap-2">
                    <span class="size-2 rounded-full bg-rose-500"></span>
                    <h3 class="text-sm font-bold text-[#213153]">Riwayat Dokumen Dikembalikan ke Unit Pengadaan</h3>
                </div>
                <span class="text-xs font-mono font-bold text-rose-700">{{ $riwayatDitolak->count() }} Paket</span>
            </div>

            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead>
                        <tr class="bg-slate-50 text-slate-600 font-semibold border-b border-slate-100">
                            <th class="px-3 py-2.5">Nomor Paket</th>
                            <th class="px-3 py-2.5">Nama Paket</th>
                            <th class="px-3 py-2.5">Catatan Perbaikan PPK</th>
                            <th class="px-3 py-2.5 text-center">Status</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 text-slate-700">
                        @forelse($riwayatDitolak as $rTolak)
                            <tr class="hover:bg-slate-50/50">
                                <td class="px-3 py-2.5 font-mono font-bold text-rose-700">{{ $rTolak->nomor_paket }}</td>
                                <td class="px-3 py-2.5">
                                    <div class="font-semibold">{{ $rTolak->nama_paket }}</div>
                                    <div class="text-[10px] text-slate-400">{{ $rTolak->permohonan->unit->nama_unit ?? '-' }}</div>
                                </td>
                                <td class="px-3 py-2.5 text-[11px] text-slate-600 max-w-xs truncate" title="{{ $rTolak->catatan_verifikasi_pp }}">
                                    {{ $rTolak->catatan_verifikasi_pp ?: '-' }}
                                </td>
                                <td class="px-3 py-2.5 text-center">
                                    <x-status-badge status="perlu_perbaikan" size="sm" />
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="px-3 py-4 text-center text-slate-400 italic">Belum ada riwayat dokumen yang dikembalikan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>
