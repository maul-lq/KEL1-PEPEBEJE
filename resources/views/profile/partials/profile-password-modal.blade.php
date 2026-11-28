{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade modal Ubah Password pengguna pada halaman profil dengan pembersihan input otomatis saat ditutup.
--}}
<div x-show="passwordModalOpen"
     x-cloak
     x-transition.opacity
     class="fixed inset-0 z-50 flex items-center justify-center bg-black/40 p-4">

    <div @click.away="passwordModalOpen = false"
         x-data="profilePasswordForm"
         class="relative w-full max-w-[596px] rounded-[10px] bg-white p-8 sm:p-10 shadow-2xl">

        <button type="button" @click="passwordModalOpen = false" class="absolute top-6 right-6 text-slate-400 hover:text-black transition-colors">
            <svg class="size-6" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
        </button>

        <div class="flex items-center gap-3 mb-6">
            <svg class="size-7 text-black shrink-0" fill="currentColor" viewBox="0 0 20 20"><path fill-rule="evenodd" d="M5 9V7a5 5 0 0110 0v2a2 2 0 012 2v5a2 2 0 01-2 2H5a2 2 0 01-2-2v-5a2 2 0 012-2zm8-2v2H7V7a3 3 0 016 0z" clip-rule="evenodd"/></svg>
            <h2 class="text-2xl font-semibold text-black">Ubah Password</h2>
        </div>

        @if(session('password_modal_error') && session('error'))
            <div class="mb-5 flex items-center gap-2.5 rounded-lg border border-rose-200 bg-rose-50 p-3.5 text-sm font-semibold text-rose-700">
                <svg class="size-5 shrink-0 text-rose-600" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                <span>{{ session('error') }}</span>
            </div>
        @endif

        <form x-ref="passwordForm" action="{{ route('profile.password.update') }}" method="POST" class="space-y-6">
            @csrf
            @method('PUT')

            <div>
                <label class="block text-lg font-medium text-black mb-2">
                    Password Lama <span class="text-[#ff0000]">*</span>
                </label>
                <div class="relative h-[60px] w-full rounded-[5px] border {{ $errors->has('old_password') ? 'border-rose-400' : 'border-[#d1d1d1]' }} bg-[#f5f5ff]">
                    <input :type="showOld ? 'text' : 'password'"
                           name="old_password"
                           required
                           placeholder="Masukkan password lama"
                           class="size-full bg-transparent pl-7 pr-12 text-lg text-black placeholder:text-[#aaaaaa] outline-none">
                    <button type="button" @click="showOld = !showOld" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700">
                        <svg x-show="!showOld" class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <svg x-show="showOld" x-cloak class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.962 8.962 0 013.98-.863c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m-4.692-4.692a3 3 0 00-4.243-4.243"/></svg>
                    </button>
                </div>
                @error('old_password')
                    <p class="text-xs font-semibold text-rose-600 mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-lg font-medium text-black mb-2">
                    Password Baru <span class="text-[#ff0000]">*</span>
                </label>
                <div class="relative h-[60px] w-full rounded-[5px] border {{ $errors->has('new_password') ? 'border-rose-400' : 'border-[#d1d1d1]' }} bg-[#f5f5ff]">
                    <input :type="showNew ? 'text' : 'password'"
                           name="new_password"
                           required
                           minlength="8"
                           placeholder="Minimal 8 karakter"
                           class="size-full bg-transparent pl-7 pr-12 text-lg text-black placeholder:text-[#aaaaaa] outline-none">
                    <button type="button" @click="showNew = !showNew" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700">
                        <svg x-show="!showNew" class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <svg x-show="showNew" x-cloak class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.962 8.962 0 013.98-.863c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m-4.692-4.692a3 3 0 00-4.243-4.243"/></svg>
                    </button>
                </div>
                @error('new_password')
                    <p class="text-xs font-semibold text-rose-600 mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            <div>
                <label class="block text-lg font-medium text-black mb-2">
                    Konfirmasi Password Baru <span class="text-[#ff0000]">*</span>
                </label>
                <div class="relative h-[60px] w-full rounded-[5px] border {{ $errors->has('confirm_password') ? 'border-rose-400' : 'border-[#d1d1d1]' }} bg-[#f5f5ff]">
                    <input :type="showConfirm ? 'text' : 'password'"
                           name="confirm_password"
                           required
                           placeholder="Ulangi password baru"
                           class="size-full bg-transparent pl-7 pr-12 text-lg text-black placeholder:text-[#aaaaaa] outline-none">
                    <button type="button" @click="showConfirm = !showConfirm" class="absolute right-5 top-1/2 -translate-y-1/2 text-slate-500 hover:text-slate-700">
                        <svg x-show="!showConfirm" class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        <svg x-show="showConfirm" x-cloak class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M13.875 18.825A10.05 10.05 0 0112 19c-4.478 0-8.268-2.943-9.543-7a9.97 9.97 0 011.563-3.029m5.858-5.908a8.962 8.962 0 013.98-.863c4.478 0 8.268 2.943 9.543 7a10.025 10.025 0 01-4.132 5.411m-4.692-4.692a3 3 0 00-4.243-4.243"/></svg>
                    </button>
                </div>
                @error('confirm_password')
                    <p class="text-xs font-semibold text-rose-600 mt-1.5">{{ $message }}</p>
                @enderror
            </div>

            <div class="flex items-center justify-end gap-4 pt-4">
                <button type="button" @click="passwordModalOpen = false" class="h-12 w-[185px] rounded-[10px] border border-[#3b82f6d9] bg-white text-lg font-medium text-blue-500 hover:bg-blue-50 transition-colors">
                    Batal
                </button>
                <button type="submit" class="h-12 w-[248px] rounded-[10px] border border-[#3b82f6d9] bg-blue-500 text-lg font-medium text-white hover:bg-blue-600 transition-colors shadow-sm">
                    Simpan Perubahan
                </button>
            </div>
        </form>
    </div>
</div>
