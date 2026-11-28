{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk blok notifikasi real-time global (banner izin notifikasi
              browser dan tumpukan toast mengambang dari `desktopNotificationManager`) serta
              alert pesan flash sesi (`success`, `error`, `status`, `info`).
--}}
{{--
  Partial Manajer Toast Notifikasi & Flash Alert (`layouts.partials.notifications-and-alerts`).

  Tujuan: memisahkan widget toast in-app dan pesan flash sesi global dari struktur HTML dasar
          agar area `<main>` di `layouts/app.blade.php` terbaca bersih.
  Parameter: Membaca `Auth::id()` dan session flash keys (`success`, `error`, `status`, `info`).
  Nilai kembali: Markup HTML blok `desktopNotificationManager` beserta pesan flash sesi.
  Contoh pemanggilan: `@include('layouts.partials.notifications-and-alerts')`
--}}
            {{-- Manajer Notifikasi Real-Time In-App & Browser --}}
            @auth
            <div x-data="desktopNotificationManager"
                 data-user-id="{{ Auth::id() }}"
                 @simpbj-request-browser-permission.window="requestPermission()">

                <div x-show="showBanner"
                     x-cloak
                     x-transition
                     class="mb-6 flex flex-wrap items-center justify-between gap-4 rounded-xl bg-gradient-to-r from-[#213153] to-[#0969da] p-4 text-white shadow-md">
                    <div class="flex items-center gap-3">
                        <div class="flex size-10 shrink-0 items-center justify-center rounded-lg bg-white/15 backdrop-blur-sm">
                            <svg class="size-5 text-white" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9" />
                            </svg>
                        </div>
                        <div>
                            <h4 class="text-sm font-semibold">Aktifkan Notifikasi Browser</h4>
                            <p class="text-xs text-blue-100">Terima pengingat jadwal pengiriman dan persetujuan pengadaan secara langsung.</p>
                        </div>
                    </div>
                    <div class="flex items-center gap-2">
                        <button @click="requestPermission()"
                                type="button"
                                class="rounded-lg bg-white px-4 py-2 text-xs font-bold text-[#213153] shadow-sm hover:bg-blue-50 transition-colors cursor-pointer">
                            Aktifkan Notifikasi
                        </button>
                        <button @click="dismissBanner()"
                                type="button"
                                class="rounded-lg p-2 text-white/80 hover:bg-white/10 hover:text-white transition-colors cursor-pointer"
                                title="Tutup banner">
                            <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                        </button>
                    </div>
                </div>

                {{-- Toast Alert In-App Mengambang untuk Notifikasi Baru --}}
                <div x-show="inAppToasts.length > 0"
                     x-cloak
                     aria-live="polite"
                     class="fixed bottom-5 right-5 z-50 flex w-[calc(100vw-2rem)] max-w-sm flex-col gap-3 pointer-events-none">
                    <template x-for="toast in inAppToasts" :key="toast.id">
                        <div class="pointer-events-auto rounded-xl border border-slate-200 bg-white p-4 shadow-xl ring-1 ring-black/5">
                            <div class="flex items-start justify-between gap-3">
                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex items-center gap-2">
                                        <span class="inline-flex items-center rounded-md bg-blue-100 px-2 py-0.5 text-[10px] font-bold text-[#0969da]" x-text="toast.badge"></span>
                                        <span class="text-[11px] text-slate-400">Baru saja</span>
                                    </div>
                                    <h4 class="text-sm font-bold text-[#213153] leading-snug" x-text="toast.judul"></h4>
                                    <p class="text-xs text-slate-600 line-clamp-2 leading-relaxed" x-text="toast.pesan"></p>
                                    <a :href="toast.action_url"
                                       class="mt-1.5 inline-flex items-center gap-1 text-xs font-semibold text-[#0969da] hover:underline">
                                        <span x-text="toast.action_label"></span>
                                    </a>
                                </div>
                                <button type="button"
                                        @click="dismissToast(toast.id)"
                                        class="rounded-lg p-1 text-slate-400 hover:bg-slate-100 hover:text-slate-600 cursor-pointer"
                                        title="Tutup peringatan">
                                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12"/></svg>
                                </button>
                            </div>
                        </div>
                    </template>
                </div>
            </div>
            @endauth

            <!-- Session Alerts Global -->
            @if(session('success'))
                <div data-flash-alert class="mb-6 flex items-center justify-between gap-3 p-4 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-sm font-medium shadow-sm">
                    <div class="flex items-center gap-3 min-w-0">
                        <svg class="size-5 text-emerald-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 12l2 2 4-4m6 2a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>{{ session('success') }}</span>
                    </div>
                    <button type="button" onclick="this.closest('[data-flash-alert]')?.remove()" class="text-emerald-600 hover:text-emerald-900 p-1 rounded cursor-pointer" title="Tutup">✕</button>
                </div>
            @endif

            @if(session('error') && !session('password_modal_error') && !session('delete_modal_error'))
                <div data-flash-alert class="mb-6 flex items-center justify-between gap-3 p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-sm font-medium shadow-sm">
                    <div class="flex items-center gap-3 min-w-0">
                        <svg class="size-5 text-rose-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>{{ session('error') }}</span>
                    </div>
                    <button type="button" onclick="this.closest('[data-flash-alert]')?.remove()" class="text-rose-600 hover:text-rose-900 p-1 rounded cursor-pointer" title="Tutup">✕</button>
                </div>
            @endif

            @if(session('status') || session('info'))
                <div data-flash-alert class="mb-6 flex items-center justify-between gap-3 p-4 rounded-xl bg-blue-50 border border-blue-200 text-blue-800 text-sm font-medium shadow-sm">
                    <div class="flex items-center gap-3 min-w-0">
                        <svg class="size-5 text-blue-600 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 16h-1v-4h-1m1-4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <span>{{ session('status') ?? session('info') }}</span>
                    </div>
                    <button type="button" onclick="this.closest('[data-flash-alert]')?.remove()" class="text-blue-600 hover:text-blue-900 p-1 rounded cursor-pointer" title="Tutup">✕</button>
                </div>
            @endif
