{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal konfirmasi penghapusan akun pengguna oleh Administrator.
--}}
<div x-show="deleteUserModal" x-cloak x-transition.opacity class="fixed inset-0 z-50 flex items-center justify-center bg-black/60 p-4">
    <div @click.away="deleteUserModal = false" class="w-full max-w-md rounded-2xl bg-white p-6 shadow-2xl">
        <div class="flex items-center gap-3 text-rose-600 mb-3">
            <div class="size-10 rounded-full bg-rose-50 flex items-center justify-center shrink-0">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z"/></svg>
            </div>
            <div>
                <h3 class="text-base font-bold text-slate-800">Hapus Akun Pengguna</h3>
                <p class="text-xs text-slate-500">Tindakan ini tidak dapat dibatalkan.</p>
            </div>
        </div>

        <p class="text-xs text-slate-600 leading-relaxed mb-4">
            Apakah Anda yakin ingin menghapus akun pengguna <strong class="text-slate-900" x-text="deleteUser.nama"></strong> (<span class="font-mono text-slate-500" x-text="deleteUser.username"></span>)?
        </p>

        <form :action="'{{ url('admin/users') }}/' + deleteUser.id_user" method="POST" class="flex items-center justify-end gap-2">
            @csrf
            @method('DELETE')
            <button type="button" @click="deleteUserModal = false" class="px-4 py-2 rounded-xl border border-slate-200 text-xs font-bold text-slate-600 hover:bg-slate-50 transition">
                Batal
            </button>
            <button type="submit" class="px-4 py-2 rounded-xl bg-rose-600 text-xs font-bold text-white hover:bg-rose-700 shadow-sm transition">
                Ya, Hapus Pengguna
            </button>
        </form>
    </div>
</div>
