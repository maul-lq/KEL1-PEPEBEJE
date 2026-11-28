{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade tabel daftar akun pengguna beserta badge peran, status registrasi, tombol edit/hapus, dan paginasi.
--}}
<div class="rounded-2xl border border-slate-200/80 bg-white shadow-sm overflow-hidden">
    <div class="overflow-x-auto">
        <table class="w-full text-left text-xs">
            <thead>
                <tr class="bg-[#ddeeff] text-[#213153] font-bold border-b border-blue-100">
                    <th class="px-4 py-3.5">Nama &amp; NIP</th>
                    <th class="px-4 py-3.5">Username &amp; Email</th>
                    <th class="px-4 py-3.5">Peran / Role</th>
                    <th class="px-4 py-3.5">Unit Kerja &amp; Jabatan</th>
                    <th class="px-4 py-3.5 text-center">Status</th>
                    <th class="px-4 py-3.5 text-right">Aksi</th>
                </tr>
            </thead>
            <tbody class="divide-y divide-slate-100 font-medium text-slate-600">
                @forelse($users as $user)
                    <tr class="hover:bg-slate-50/80 transition-colors">
                        <td class="px-4 py-3.5">
                            <div class="flex items-center gap-3">
                                <div class="size-8 rounded-full bg-[#213153] text-white flex items-center justify-center text-xs font-bold shrink-0">
                                    {{ strtoupper(substr($user->nama, 0, 1)) }}
                                </div>
                                <div>
                                    <div class="font-bold text-[#213153]">{{ $user->nama }}</div>
                                    <div class="text-[11px] text-slate-400 font-mono">NIP: {{ $user->nip ?? '-' }}</div>
                                </div>
                            </div>
                        </td>

                        <td class="px-4 py-3.5">
                            <div class="font-mono text-slate-700 font-semibold">{{ $user->username }}</div>
                            <div class="text-[11px] text-slate-500">{{ $user->email }}</div>
                            <div class="text-[10px] text-slate-400">Telp: {{ $user->no_hp ?? '-' }}</div>
                        </td>

                        <td class="px-4 py-3.5">
                            @php $roleSlug = $user->roleEntity?->nama_role ?? ''; @endphp
                            <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold
                                @if($roleSlug === 'admin') bg-rose-50 text-rose-700 border border-rose-200
                                @elseif($roleSlug === 'ppk') bg-indigo-50 text-indigo-700 border border-indigo-200
                                @elseif($roleSlug === 'pp') bg-purple-50 text-purple-700 border border-purple-200
                                @elseif($roleSlug === 'ppbj') bg-blue-50 text-[#0969da] border border-blue-200
                                @elseif(str_contains($roleSlug, 'wadir')) bg-teal-50 text-teal-700 border border-teal-200
                                @else bg-slate-100 text-slate-700 border border-slate-200
                                @endif">
                                {{ $user->roleEntity?->label ?? 'Pengguna' }}
                            </span>
                        </td>

                        <td class="px-4 py-3.5">
                            <div class="font-semibold text-slate-800">{{ $user->unit->nama_unit ?? $user->kode_unit ?? '-' }}</div>
                            <div class="text-[11px] text-slate-500">{{ $user->jabatan ?? '-' }}</div>
                        </td>

                        <td class="px-4 py-3.5 text-center">
                            <div class="inline-flex flex-col items-center gap-1">
                                @if($user->status_aktif)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 text-emerald-700 border border-emerald-200">
                                        ● Aktif
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 text-slate-600 border border-slate-200">
                                        ○ Nonaktif
                                    </span>
                                @endif

                                @if($user->status_registrasi === 'menunggu_persetujuan')
                                    <span class="text-[9px] font-bold text-amber-600 bg-amber-50 px-1.5 py-0.2 rounded border border-amber-200">
                                        Menunggu Persetujuan
                                    </span>
                                @elseif($user->status_registrasi === 'ditolak')
                                    <span class="text-[9px] font-bold text-rose-600 bg-rose-50 px-1.5 py-0.2 rounded border border-rose-200">
                                        Registrasi Ditolak
                                    </span>
                                @endif
                            </div>
                        </td>

                        <td class="px-4 py-3.5 text-right">
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button
                                    type="button"
                                    @click="openEdit({{ json_encode($user) }})"
                                    class="px-2.5 py-1 rounded-lg bg-blue-50 text-[#0969da] hover:bg-blue-100 text-xs font-bold transition flex items-center gap-1"
                                    title="Edit Data Pengguna"
                                >
                                    <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15.232 5.232l3.536 3.536m-2.036-5.036a2.5 2.5 0 113.536 3.536L6.5 21.036H3v-3.572L16.732 3.732z"/></svg>
                                    <span>Edit</span>
                                </button>

                                @if($user->id_user !== Auth::id())
                                    <button
                                        type="button"
                                        @click="openDelete({{ json_encode($user) }})"
                                        class="px-2.5 py-1 rounded-lg bg-rose-50 text-rose-600 hover:bg-rose-100 text-xs font-bold transition flex items-center gap-1"
                                        title="Hapus Pengguna"
                                    >
                                        <svg class="size-3.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
                                        <span>Hapus</span>
                                    </button>
                                @else
                                    <span class="text-[10px] text-slate-400 italic px-2 py-1">Akun Anda</span>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="6" class="px-4 py-12 text-center text-slate-400">
                            <svg class="size-9 text-slate-300 mx-auto mb-2" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4.354a4 4 0 110 5.292M15 21H3v-1a6 6 0 0112 0v1zm0 0h6v-1a6 6 0 00-9-5.197M13 7a4 4 0 11-8 0 4 4 0 018 0z"/></svg>
                            <p class="text-xs font-medium">Tidak ada pengguna yang sesuai dengan kriteria pencarian.</p>
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    @if($users->hasPages())
        <div class="p-4 border-t border-slate-100 bg-slate-50/50">
            {{ $users->links() }}
        </div>
    @endif
</div>
