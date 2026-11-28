{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk Panel 8 Riwayat Pencairan Dana & Unduh Bukti Transfer SP2D
              pada halaman pembayaran.
--}}
{{--
  Partial Tabel Riwayat Pencairan Dana (`pembayaran.partials.index-riwayat-pencairan`).

  Tujuan: menampilkan log transaksi bank yang telah dicairkan beserta tombol unduh PDF bukti
          transfer sesuai izin `dokumen.unduh_pdf`.
  Parameter:
    - `$transaksiList` (LengthAwarePaginator<TransaksiKeuangan>) : daftar transaksi pencairan dana.
  Nilai kembali: Blok HTML tabel riwayat pencairan dana beserta paginasi.
  Contoh pemanggilan: `@include('pembayaran.partials.index-riwayat-pencairan')`
--}}
    <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="text-sm font-bold text-[#213153]">Riwayat Pencairan Dana</h3>
            </div>
            <span class="text-xs font-bold text-slate-400 font-mono">{{ $transaksiList->total() }} Transaksi</span>
        </div>

        @if($transaksiList->isEmpty())
            <div class="text-center py-8 text-xs text-slate-400">Belum ada riwayat pencairan dana.</div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-5 py-3">Nomor Transaksi Bank</th>
                            <th class="px-5 py-3">Nomor Perintah Bayar</th>
                            <th class="px-5 py-3">Paket Pengadaan</th>
                            <th class="px-5 py-3">Tanggal Cair</th>
                            <th class="px-5 py-3">Nominal Cair</th>
                            <th class="px-5 py-3">Status</th>
                            <th class="px-5 py-3 text-center">Unduh Bukti</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($transaksiList as $t)
                            <tr class="hover:bg-slate-50/50 transition">
                                <td class="px-5 py-3.5 font-mono font-bold text-[#0969da]">{{ $t->nomor_transaksi_bank }}</td>
                                <td class="px-5 py-3.5 font-mono">{{ $t->nomor_pembayaran }}</td>
                                <td class="px-5 py-3.5">{{ $t->pembayaran->nomor_paket ?? '-' }}</td>
                                <td class="px-5 py-3.5">{{ $t->tanggal_transfer ? \Carbon\Carbon::parse($t->tanggal_transfer)->format('d/m/Y') : '-' }}</td>
                                <td class="px-5 py-3.5 font-mono font-bold text-emerald-600">Rp {{ number_format($t->nominal_transfer, 0, ',', '.') }}</td>
                                <td class="px-5 py-3.5">
                                    <x-status-badge status="sp2d_lunas" size="sm" />
                                </td>
                                <td class="px-5 py-3.5 text-center">
                                    @if(Auth::user()?->hasPermission('dokumen.unduh_pdf'))
                                        <a
                                            href="{{ route('dokumen.pdf', ['jenis' => 'transfer', 'id' => $t->nomor_transaksi_bank]) }}"
                                            target="_blank"
                                            class="inline-flex items-center gap-1 px-3 py-1 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-700 hover:bg-slate-50 transition"
                                        >
                                            <svg class="size-3.5 text-rose-500" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M4 4a2 2 0 012-2h4.586A2 2 0 0112 2.586L15.414 6A2 2 0 0116 7.414V16a2 2 0 01-2 2H6a2 2 0 01-2-2V4zm2 6a1 1 0 011-1h6a1 1 0 110 2H7a1 1 0 01-1-1zm1 3a1 1 0 100 2h6a1 1 0 100-2H7z" clip-rule="evenodd"/></svg>
                                            PDF Bukti
                                        </a>
                                    @else
                                        <span class="text-[11px] text-slate-400">-</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="px-6 py-4 border-t border-slate-100">
                {{ $transaksiList->links() }}
            </div>
        @endif
    </div>
