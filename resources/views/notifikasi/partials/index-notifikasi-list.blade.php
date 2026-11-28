{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan daftar notifikasi personal pengguna lengkap dengan
              pewarnaan ikon status, badge kategori, tombol deep-link RBAC, dan menu tandai baca/hapus.
--}}
{{--
  Partial Daftar Notifikasi Personal (`notifikasi.partials.index-notifikasi-list`).

  Tujuan: memisahkan loop item kotak masuk notifikasi beserta dropdown aksi `dropdownMenu`
          dari bilah filter atas dan tab jadwal pengingat.
  Parameter:
    - `$notifikasiList` (LengthAwarePaginator<NotifikasiUser>) : daftar notifikasi milik pengguna.
  Nilai kembali: Blok HTML daftar notifikasi beserta paginasi server Laravel.
  Contoh pemanggilan: `@include('notifikasi.partials.index-notifikasi-list')`
--}}
            <!-- LIST DAFTAR NOTIFIKASI REAL DARI DATABASE -->
            <div class="divide-y divide-slate-100">
                @forelse($notifikasiList as $notif)
                    @php
                        $isUnread = !$notif->is_read;
                        $badge = $notif->jenis_badge;
                        $judul = $notif->judul;
                        $pesan = $notif->pesan;
                        $referensi = $notif->referensi_teks;
                        $actionUrl = $notif->action_url;
                        $actionLabel = $notif->action_label;

                        $lowerJudul = strtolower($judul);
                        $lowerPesan = strtolower($pesan);

                        // menentukan warna ikon dan badge kategori berdasarkan status persetujuan, penolakan/revisi, atau pengingat tenggat.
                        if (str_contains($lowerJudul, 'disetujui') || str_contains($lowerJudul, 'setuju') || str_contains($lowerPesan, 'disetujui')) {
                            $iconBg = 'bg-emerald-500 shadow-emerald-500/30';
                            $badgeClass = 'bg-emerald-100 text-emerald-700';
                            $iconSvg = 'M5 13l4 4L19 7';
                        } elseif (str_contains($lowerJudul, 'tolak') || str_contains($lowerJudul, 'revisi') || str_contains($lowerPesan, 'ditolak') || str_contains($lowerPesan, 'revisi') || $badge === 'Perlu Tindakan') {
                            $iconBg = 'bg-rose-600 shadow-rose-600/30';
                            $badgeClass = 'bg-rose-100 text-rose-700';
                            $iconSvg = 'M12 9v2m0 4h.01m-6.938 4h13.856c1.54 0 2.502-1.667 1.732-3L13.732 4c-.77-1.333-2.694-1.333-3.464 0L3.34 16c-.77 1.333.192 3 1.732 3z';
                        } elseif (in_array($badge, ['Pengingat', 'Pengingat Berkala'], true) || str_contains($lowerJudul, 'pengingat') || str_contains($lowerJudul, 'jatuh tempo') || str_contains($lowerJudul, 'batas')) {
                            $iconBg = 'bg-amber-400 shadow-amber-400/30';
                            $badgeClass = 'bg-amber-100 text-amber-700';
                            $iconSvg = 'M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9';
                        } else {
                            $iconBg = 'bg-[#0969da] shadow-blue-500/30';
                            $badgeClass = 'bg-blue-100 text-[#0969da]';
                            $iconSvg = 'M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z';
                        }
                    @endphp

                    <div class="p-3.5 sm:p-4 flex items-center justify-between gap-4 transition-all hover:bg-[#e6f0ff]/60 {{ $isUnread ? 'bg-[#f0f6ff]/80' : 'bg-white' }}">

                        <div class="flex items-center gap-3.5 min-w-0 flex-1">
                            <!-- Icon Kategori -->
                            <div class="{{ $iconBg }} size-9 rounded-full flex items-center justify-center text-white shrink-0 shadow-sm">
                                <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="{{ $iconSvg }}"/>
                                </svg>
                            </div>

                            <!-- Dot Penanda Belum Dibaca -->
                            @if($isUnread)
                                <span class="size-2 rounded-full shrink-0 bg-[#0969da]" title="Belum dibaca"></span>
                            @else
                                <span class="size-2 rounded-full shrink-0 bg-transparent"></span>
                            @endif

                            <!-- Konten Teks -->
                            <div class="space-y-0.5 min-w-0 flex-1">
                                <h3 class="text-xs sm:text-sm text-[#213153] leading-snug {{ $isUnread ? 'font-semibold' : 'font-medium' }}">
                                    {{ $judul }}
                                </h3>
                                <p class="text-[11px] text-slate-500 truncate font-mono">
                                    {{ $referensi }}
                                </p>
                                <p class="text-[11px] text-slate-500 line-clamp-2 leading-relaxed">
                                    {{ $pesan }}
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-3 shrink-0">
                            <span class="hidden sm:inline-flex rounded-md px-2.5 py-0.5 text-[10px] font-semibold {{ $badgeClass }}">
                                {{ $badge }}
                            </span>

                            <span class="text-[10px] text-slate-400 font-normal whitespace-nowrap" title="{{ $notif->created_at ? $notif->created_at->format('d/m/Y H:i:s') : '' }}">
                                {{ $notif->created_at ? $notif->created_at->diffForHumans() : 'Baru saja' }}
                            </span>

                            @if(!empty($actionUrl))
                                <a href="{{ $actionUrl }}"
                                   class="inline-flex items-center gap-1 rounded-xl border border-blue-200 bg-white px-3 py-1.5 text-xs font-semibold text-[#0969da] hover:bg-blue-50 transition-colors shadow-sm">
                                    <span>{{ $actionLabel ?: 'Buka Rincian' }}</span>
                                    <svg class="size-3" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2.5" d="M14 5l7 7m0 0l-7 7m7-7H3"/></svg>
                                </a>
                            @endif

                            <!-- Menu Titik Tiga Dropdown -->
                            <div class="relative" x-data="dropdownMenu" @click.outside="close()">
                                <button type="button" @click="open = !open" class="p-1 text-slate-400 hover:text-slate-600 transition-colors cursor-pointer">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 5v.01M12 12v.01M12 19v.01M12 6a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2zm0 7a1 1 0 110-2 1 1 0 010 2z"/></svg>
                                </button>
                                <div x-show="open" x-cloak x-transition
                                     class="absolute right-0 z-20 mt-1 w-44 rounded-xl border border-slate-200 bg-white py-1 shadow-lg text-xs">
                                    @if($isUnread)
                                        <form action="{{ route('notifikasi.read', $notif->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="w-full px-3 py-2 text-left text-slate-600 hover:bg-slate-50 transition-colors cursor-pointer">
                                                Tandai sudah dibaca
                                            </button>
                                        </form>
                                    @endif
                                    <form action="{{ route('notifikasi.dismiss', $notif->id) }}" method="POST">
                                        @csrf
                                        <button type="submit" class="w-full px-3 py-2 text-left text-rose-600 hover:bg-rose-50 transition-colors cursor-pointer">
                                            Hapus notifikasi
                                        </button>
                                    </form>
                                </div>
                            </div>
                        </div>
                    </div>
                @empty
                    <div class="p-12 text-center">
                        <svg class="size-10 text-slate-300 mx-auto mb-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 17h5l-1.405-1.405A2.032 2.032 0 0118 14.158V11a6.002 6.002 0 00-4-5.659V5a2 2 0 10-4 0v.341C7.67 6.165 6 8.388 6 11v3.159c0 .538-.214 1.055-.595 1.436L4 17h5m6 0v1a3 3 0 11-6 0v-1m6 0H9"/></svg>
                        <h3 class="text-sm font-bold text-[#213153]">Tidak Ada Notifikasi</h3>
                        <p class="text-xs text-slate-400 mt-1 max-w-sm mx-auto">
                            Saat ini tidak ada notifikasi atau pengingat yang cocok dengan kriteria filter akun Anda.
                        </p>
                    </div>
                @endforelse
            </div>

            <!-- PAGINASI SERVER LARAVEL -->
            @if($notifikasiList->hasPages())
                <div class="px-4 py-3 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between">
                    <div class="text-xs text-slate-500">
                        Menampilkan {{ $notifikasiList->firstItem() }} - {{ $notifikasiList->lastItem() }} dari {{ $notifikasiList->total() }} notifikasi
                    </div>
                    <div>
                        {{ $notifikasiList->links() }}
                    </div>
                </div>
            @endif
