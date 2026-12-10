{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal Tambah Pengguna Baru untuk Administrator.
--}}
<div x-show="addUserModal" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
    <div @click.away="addUserModal = false" class="w-full max-w-2xl rounded-2xl bg-white p-6 shadow-2xl max-h-[90vh] overflow-y-auto">
        <div class="flex items-center justify-between border-b border-slate-100 pb-3">
            <div>
                <h3 class="text-base font-bold text-[#213153]">Tambah Pengguna Baru</h3>
            </div>
            <button type="button" @click="addUserModal = false" class="text-slate-400 hover:text-slate-600">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
            </button>
        </div>

        <form action="{{ route('admin.users.store') }}" method="POST" class="mt-4 space-y-4">
            @csrf

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">NIP (Nomor Induk Pegawai) <span class="text-rose-500">*</span></label>
                    <input type="text" name="nip" value="{{ old('nip') }}" required placeholder="Contoh: 198501012015041001"
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Nama Lengkap <span class="text-rose-500">*</span></label>
                    <input type="text" name="nama" value="{{ old('nama') }}" required placeholder="Contoh: Dr. Ir. Budi Santoso, M.T."
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Username <span class="text-rose-500">*</span></label>
                    <input type="text" name="username" value="{{ old('username') }}" required placeholder="Contoh: budi_santoso"
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 font-mono focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Alamat Email Dinas <span class="text-rose-500">*</span></label>
                    <input type="email" name="email" value="{{ old('email') }}" required placeholder="Contoh: budi.santoso@pnj.ac.id"
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Kata Sandi Awal <span class="text-rose-500">*</span></label>
                    <input type="password" name="password" required minlength="6" placeholder="Minimal 6 karakter..."
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Jabatan Fungsional/Struktural <span class="text-rose-500">*</span></label>
                    <input type="text" name="jabatan" value="{{ old('jabatan') }}" required placeholder="Contoh: Dosen / Ketua Laboratorium"
                           class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Peran Pengguna <span class="text-rose-500">*</span></label>
                    <select name="id_role" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                        <option value="">-- Pilih Peran Pengguna --</option>
                        @foreach($availableRoles as $r)
                            <option value="{{ $r->id }}" {{ old('id_role') == $r->id ? 'selected' : '' }}>
                                {{ $r->label ?? ucfirst(str_replace('_', ' ', $r->nama_role)) }}
                                @if($r->nama_role === 'pp') (Maksimal 1 akun aktif) @endif
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-bold text-slate-700 mb-1">Unit Kerja / Jurusan <span class="text-rose-500">*</span></label>
                    <select name="kode_unit" required class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
                        <option value="">-- Pilih Unit Kerja / Jurusan --</option>
                        @foreach($availableUnits as $u)
                            <option value="{{ $u->kode_unit }}" {{ old('kode_unit') == $u->kode_unit ? 'selected' : '' }}>
                                {{ $u->nama_unit }} ({{ $u->kode_unit }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>

            <div>
                <label class="block text-xs font-bold text-slate-700 mb-1">Nomor WhatsApp / HP Aktif <span class="text-rose-500">*</span></label>
                <input type="text" name="no_hp" value="{{ old('no_hp') }}" required placeholder="Contoh: 081234567890"
                       class="w-full h-10 rounded-xl border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-1 focus:ring-[#0969da]">
            </div>

            <div class="pt-2 border-t border-slate-100 flex items-center justify-between">
                <label class="inline-flex items-center gap-2 cursor-pointer">
                    <input type="hidden" name="status_aktif" value="0">
                    <input type="checkbox" name="status_aktif" value="1" checked class="rounded border-slate-300 text-[#0969da] focus:ring-[#0969da]">
                    <span class="text-xs font-bold text-slate-700">Akun Langsung Aktif (Dapat Login)</span>
                </label>

                <div class="flex items-center gap-2">
                    <button type="button" @click="addUserModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                        Batal
                    </button>
                    <button type="submit" class="px-4 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition">
                        Simpan Pengguna
                    </button>
                </div>
            </div>
        </form>
    </div>
</div>
