{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal Edit Data Pengguna termasuk pengaturan peran, unit kerja, reset password, dan guard akun aktif Admin.
--}}
<div x-show="editUserModal" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
    <div @click.away="editUserModal = false" class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-base font-bold text-[#213153]">Edit Data Pengguna</h3>
            </div>
            <button type="button" @click="editUserModal = false" class="text-slate-400 hover:text-slate-600">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form :action="'{{ url('admin/users') }}/' + editUser.id_user" method="POST" class="mt-4 space-y-4">
            @csrf
            @method('PUT')

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">NIP (Nomor Induk Pegawai) <span class="text-rose-500">*</span></label>
                    <input type="text" name="nip" x-model="editUser.nip" required
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                    <input type="text" name="nama" x-model="editUser.nama" required
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Username <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" x-model="editUser.username" required
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Alamat Email Dinas <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" x-model="editUser.email" required
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">
                        Reset Kata Sandi <span class="text-[11px] font-normal text-slate-400">(Kosongkan jika tidak diubah)</span>
                    </label>
                    <input type="password" name="password" minlength="6" placeholder="Minimal 6 karakter baru..."
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Jabatan <span class="text-rose-500">*</span></label>
                    <input type="text" name="jabatan" x-model="editUser.jabatan" required
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Peran Pengguna <span class="text-rose-500">*</span></label>
                    <select name="id_role" x-model="editUser.id_role" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                        @foreach($availableRoles as $r)
                            <option value="{{ $r->id }}">
                                {{ $r->label ?? ucfirst(str_replace('_', ' ', $r->nama_role)) }}
                                @if($r->nama_role === 'pp') (Maksimal 1 akun aktif) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Unit Kerja / Jurusan <span class="text-rose-500">*</span></label>
                    <select name="kode_unit" x-model="editUser.kode_unit" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                        <option value="">-- Pilih Unit Kerja / Jurusan --</option>
                        @foreach($availableUnits as $u)
                            <option value="{{ $u->kode_unit }}">
                                {{ $u->nama_unit }} ({{ $u->kode_unit }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp / HP Aktif <span class="text-rose-500">*</span></label>
                <input type="text" name="no_hp" x-model="editUser.no_hp" required
                       class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
            </div>

            <div class="pt-2 border-t border-slate-100 flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
                <div class="space-y-1">
                    <label class="inline-flex items-center gap-2" :class="editUser.id_user == {{ Auth::id() }} ? 'cursor-not-allowed opacity-60' : 'cursor-pointer'">
                        <input type="hidden" name="status_aktif" :value="editUser.id_user == {{ Auth::id() }} ? 1 : 0">
                        <input type="checkbox" name="status_aktif" value="1" x-model="editUser.status_aktif" :disabled="editUser.id_user == {{ Auth::id() }}" class="rounded border-slate-300 text-[#0969da] focus:ring-[#0969da] disabled:bg-slate-100">
                        <span class="text-xs font-bold text-slate-700">Status Akun Aktif (Dapat Login)</span>
                    </label>
                    <p x-show="editUser.id_user == {{ Auth::id() }}" x-cloak class="text-[11px] text-slate-500">
                        Akun yang sedang dipakai masuk tidak dapat dinonaktifkan.
                    </p>
                    <p x-show="editUser.id_user != {{ Auth::id() }} && editUser.status_registrasi && editUser.status_registrasi !== 'disetujui'" x-cloak class="text-[11px] text-slate-500">
                        Pendaftaran akun ini belum disetujui. Aktivasi dilakukan lewat menu Persetujuan Registrasi.
                    </p>
                </div>

                <div class="flex items-center gap-2">
                    <button type="button" @click="editUserModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition">
                        Perbarui Data Pengguna
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
