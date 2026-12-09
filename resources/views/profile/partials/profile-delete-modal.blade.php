{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal konfirmasi penghapusan akun permanen dengan konfirmasi kata sandi pemilik akun.
--}}
<div x-show="deleteAccountModalOpen"
     x-cloak
     x-transition.opacity
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">

    <div @click.away="deleteAccountModalOpen = false"
         x-data="profileDeleteForm"
         class="relative w-full max-w-[596px] rounded-[10px] border border-[#e87474] bg-[#fff1f1] p-8 sm:p-10 shadow-2xl">

        <button type="button" @click="deleteAccountModalOpen = false" class="absolute top-6 right-6 text-[#e87474] hover:text-[#ff0000] transition-colors">
            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>

        <div class="flex items-center gap-3 mb-2">
            <svg class="size-7 text-[#ff0000] shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16"/></svg>
            <h2 class="text-2xl font-semibold text-[#ff0000]">Hapus Akun</h2>
        </div>
        <p class="text-[17px] text-[#e87474] mb-6">Tindakan ini tidak dapat dibatalkan.</p>

        @if(session('delete_modal_error') && session('error'))
            <div class="mb-5 flex items-center gap-2.5 rounded-lg border border-rose-200 bg-rose-50 p-3.5 text-sm font-semibold text-rose-700">
                <svg class="size-5 shrink-0 text-rose-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <form x-ref="deleteForm" action="{{ route('profile.destroy') }}" method="POST" class="space-y-6">
            @csrf
            @method('DELETE')

            <div>
                <label class="block text-lg font-medium text-black mb-2">
                    Konfirmasi Password <span class="text-[#ff0000]">*</span>
                </label>
                <div class="relative h-[60px] w-full rounded-[5px] border {{ $errors->has('password_konfirmasi') ? 'border-rose-400' : 'border-[#d1d1d1]' }} bg-[#ffe5e5]">
                    <input :type="showPass ? 'text' : 'password'"
                           name="password_konfirmasi"
                           required
                           placeholder="Masukkan password"
                           class="size-full bg-transparent pl-7 pr-12 text-lg text-black placeholder:text-[#aaaaaa] outline-none">
                    <button type="button" @click="showPass = !showPass" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700">
                        <svg x-show="!showPass" class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <svg x-show="showPass" x-cloak class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.962 8.962 0 013.98-.863c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m-4.692-4.692a3 3 0 00-4.243-4.243"/></svg>
                    </button>
                </div>
                @error('password_konfirmasi')
                    <p class="text-xs font-semibold text-rose-600 mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-4 pt-4">
                <button type="button" @click="deleteAccountModalOpen = false" class="h-12 w-[185px] rounded-[10px] border border-[#e87474] bg-white text-lg font-medium text-[#ff0000] hover:bg-red-50 transition-colors">
                    Batal
                </button>
                <button type="submit" class="h-12 w-[248px] rounded-[10px] border border-[#ff0000] bg-[#ff0000] text-lg font-medium text-white hover:bg-red-700 transition-colors shadow-sm">
                    Hapus Akun
                </button>
            </div>
        </form>
    </div>
</div>
