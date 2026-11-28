{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan log riwayat perubahan dan pengalihan penugasan
              PPK pada paket pengadaan beserta pembuat keputusan dan alasannya.
--}}
{{--
  Partial Tabel Riwayat Mutasi & Penugasan PPK.

  Tujuan: menyajikan jejak audit alih tugas PPK secara kronologis tanpa menumpuk di berkas induk.
  Parameter:
    - `$riwayatPenugasan` (Collection<AuditLogSistem>) : rekaman mutasi penugasan PPK.
    - `$ppkUsers` (Collection<User>) : daftar akun PPK untuk memetakan nama dari ID pengguna.
  Nilai kembali: Blok HTML tabel riwayat mutasi penugasan PPK.
  Contoh pemanggilan: `@include('paket.partials.index-mutasi-ppk')`
--}}
    <div class="rounded-2xl bg-white shadow-sm border border-slate-200/80 overflow-hidden">
        <div class="px-6 py-4 border-b border-slate-100 flex items-center justify-between bg-slate-50/50">
            <div>
                <h3 class="text-sm font-bold text-[#213153]">Riwayat Mutasi &amp; Penugasan PPK</h3>
            </div>
            <span class="text-xs font-bold text-slate-400 font-mono">{{ $riwayatPenugasan->count() }} Transaksi</span>
        </div>

        @if($riwayatPenugasan->isEmpty())
            <div class="text-center py-8 px-4 text-slate-400 text-xs">
                Belum ada catatan riwayat mutasi penugasan PPK.
            </div>
        @else
            {{-- mengindeks akun PPK per ID agar resolusi nama PPK lama dan baru berjalan O(1) per baris log. --}}
            @php $ppkUsersMap = $ppkUsers->keyBy('id_user'); @endphp
            <div class="overflow-x-auto">
                <table class="w-full text-left text-xs border-collapse">
                    <thead>
                        <tr class="bg-slate-50/75 border-b border-slate-100 text-[11px] font-bold text-slate-500 uppercase tracking-wider">
                            <th class="px-5 py-3">Waktu Penugasan</th>
                            <th class="px-5 py-3">Paket Pengadaan</th>
                            <th class="px-5 py-3">PPK Sebelumnya</th>
                            <th class="px-5 py-3">PPK Baru</th>
                            <th class="px-5 py-3">Ditetapkan Oleh</th>
                            <th class="px-5 py-3">Alasan Pengalihan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($riwayatPenugasan as $rw)
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="px-5 py-3.5 font-mono text-slate-500 text-[11px]">
                                    {{ $rw->waktu_log ? $rw->waktu_log->format('d/m/Y H:i') : ($rw->created_at ? $rw->created_at->format('d/m/Y H:i') : '-') }}
                                </td>
                                <td class="px-5 py-3.5 font-mono font-bold text-slate-800">
                                    {{ $rw->id_entitas }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-600">
                                    {{ $ppkUsersMap[$rw->nilai_lama]->nama ?? ($rw->nilai_lama ? 'PPK ID #'.$rw->nilai_lama : 'Penugasan Awal') }}
                                </td>
                                <td class="px-5 py-3.5 font-semibold text-emerald-700">
                                    &rarr; {{ $ppkUsersMap[$rw->nilai_baru]->nama ?? ($rw->nilai_baru ? 'PPK ID #'.$rw->nilai_baru : '-') }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-700">
                                    {{ $rw->user->nama ?? 'Sistem' }}
                                </td>
                                <td class="px-5 py-3.5 text-slate-600 text-[11px] max-w-xs">
                                    {{ $rw->alasan ?? '-' }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @endif
    </div>
