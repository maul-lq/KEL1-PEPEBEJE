{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal Edit Profil untuk memperbarui nama, email, NIP, nomor HP, jabatan, dan foto profil.
--}}
<div x-show="editModalOpen" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
    <form action="{{ route('profile.update') }}" method="POST" enctype="multipart/form-data"
          x-init="$watch('editModalOpen', open => { if (!open) $el.reset(); })"
          @click.away="editModalOpen = false"
          class="w-full max-w-lg rounded-2xl bg-white p-6 shadow-2xl border border-slate-200">
        @csrf
        @method('PUT')
        <input type="hidden" name="from_edit_modal" value="1">
        <div class="flex items-center justify-between border-b pb-3">
            <h3 class="text-xl font-bold text-gray-800">Edit Profil</h3>
            <button type="button" @click="editModalOpen = false" class="text-gray-400 hover:text-gray-600">&times;</button>
        </div>
        <div class="mt-4 space-y-4 text-left">
            <div>
                <label class="block text-sm font-medium text-gray-700">Nama Lengkap</label>
                <input type="text" name="nama" value="{{ old('nama', $user->nama) }}" required maxlength="150" class="mt-1 w-full rounded-md border border-gray-300 p-2 text-sm outline-none focus:ring-2 focus:ring-[#0088E8]" />
                @error('nama')
                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">Email</label>
                <input type="email" name="email" value="{{ old('email', $user->email) }}" required maxlength="100" class="mt-1 w-full rounded-md border border-gray-300 p-2 text-sm outline-none focus:ring-2 focus:ring-[#0088E8]" />
                @error('email')
                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">NIP</label>
                <input type="text" name="nip" value="{{ old('nip', $user->nip) }}" required maxlength="30" class="mt-1 w-full rounded-md border border-gray-300 p-2 text-sm outline-none focus:ring-2 focus:ring-[#0088E8]" />
                @error('nip')
                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">Nomor HP / WhatsApp</label>
                <input type="text" name="no_hp" value="{{ old('no_hp', $user->no_hp) }}" required maxlength="20" class="mt-1 w-full rounded-md border border-gray-300 p-2 text-sm outline-none focus:ring-2 focus:ring-[#0088E8]" />
                @error('no_hp')
                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">Jabatan</label>
                <input type="text" name="jabatan" value="{{ old('jabatan', $user->jabatan) }}" required maxlength="100" class="mt-1 w-full rounded-md border border-gray-300 p-2 text-sm outline-none focus:ring-2 focus:ring-[#0088E8]" />
                @error('jabatan')
                    <p class="mt-1 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
            <div>
                <label class="block text-sm font-medium text-gray-700">Ganti Foto Profil (Opsional, JPG/PNG Maks. 2MB)</label>
                <input type="file" name="foto_profil" accept="image/*" class="mt-1 w-full text-xs text-slate-500 file:mr-3 file:py-1.5 file:px-3 file:rounded-md file:border-0 file:text-xs file:font-semibold file:bg-blue-50 file:text-blue-700 hover:file:bg-blue-100" />
                @error('foto_profil')
                    <p class="mt-1.5 text-xs font-semibold text-rose-600">{{ $message }}</p>
                @enderror
            </div>
        </div>
        <div class="mt-6 flex justify-end gap-3 border-t pt-4">
            <button type="button" @click="editModalOpen = false" class="rounded-md border border-gray-300 px-4 py-2 text-sm font-medium text-gray-700 hover:bg-gray-50">Batal</button>
            <button type="submit" class="rounded-md bg-[#0088E8] px-4 py-2 text-sm font-medium text-white hover:brightness-95">Simpan Perubahan</button>
        </div>
    </form>
</div>
