{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menampilkan daftar jadwal pengingat berkala dan jatuh tempo
              pembayaran pada tab `jadwal` di halaman pusat Notifikasi dan Pengingat, beserta
              kontrol pengaturan jadwal khusus pemegang izin `spk.create`.
--}}
{{--
  Partial Tab Jadwal Pengingat Berkala (`notifikasi.partials.index-jadwal-list`).

  Tujuan: memisahkan tampilan daftar reminder terjadwal (status aktif/selesai, penerima,
          frekuensi pengulangan, dan form sunting ringkas khusus PPBJ) dari daftar kotak masuk notifikasi personal.
  Parameter:
    - `$jadwalList` (LengthAwarePaginator<Reminder>) : daftar jadwal pengingat terfilter.
  Nilai kembali: Blok HTML daftar jadwal pengingat beserta paginasinya.
  Contoh pemanggilan: `@include('notifikasi.partials.index-jadwal-list')`
--}}
@php
    $canManageJadwal = Auth::user()?->hasPermission('spk.create') ?? false;
    $reminderTargetOptions = \App\Services\Notifikasi\ManageReminderScheduleService::TARGET_OPTIONS;
@endphp
            <!-- TAB JADWAL PENGINGAT BERKALA & JATUH TEMPO -->
            <div class="divide-y divide-slate-100">
                @forelse($jadwalList as $jadwal)
                    @php
                        $isJadwalAktif = (bool) $jadwal->is_active;
                        $paketJadwal = $jadwal->paket;
                        $refKode = $paketJadwal ? ($paketJadwal->nomor_surat ?: $paketJadwal->nomor_paket) : ($jadwal->nomor_pembayaran ?? '-');
                        $refNama = $paketJadwal?->nama_paket ?? ($jadwal->pembayaran?->nomor_pembayaran ? 'Tagihan '.$jadwal->pembayaran->nomor_pembayaran : 'Pengadaan Terjadwal');
                        $targetLabels = $jadwal->target_penerima_labels;
                        $targetKeys = $jadwal->target_penerima_keys;
                        $isEditingThisRow = (string) old('editing_reminder_id') === (string) $jadwal->id_reminder;
                        $checkedTargets = $isEditingThisRow ? (array) old('reminder_targets', []) : $targetKeys;
                        $selectedDate = $isEditingThisRow
                            ? old('waktu_trigger')
                            : ($jadwal->waktu_trigger ? $jadwal->waktu_trigger->format('Y-m-d') : now()->format('Y-m-d'));
                        $selectedActive = $isEditingThisRow
                            ? (string) old('is_active', $isJadwalAktif ? '1' : '0')
                            : ($isJadwalAktif ? '1' : '0');
                    @endphp
                    <div
                        x-data="{ openEdit: {{ $isEditingThisRow ? 'true' : 'false' }} }"
                        class="p-4 {{ $isJadwalAktif ? 'bg-white' : 'bg-slate-50/70' }} hover:bg-slate-50 transition-colors"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-4">
                            <div class="flex items-start gap-3.5 min-w-0 flex-1">
                                <div class="size-9 rounded-full flex items-center justify-center shrink-0 {{ $isJadwalAktif ? ($jadwal->is_recurring ? 'bg-indigo-600 text-white' : 'bg-amber-500 text-white') : 'bg-slate-300 text-slate-600' }}">
                                    <svg class="size-4" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/>
                                    </svg>
                                </div>

                                <div class="min-w-0 flex-1 space-y-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <h3 class="text-xs sm:text-sm font-semibold text-[#213153]">
                                            {{ $jadwal->judul_alert }}
                                        </h3>
                                        <span class="rounded-md px-2 py-0.5 text-[10px] font-semibold {{ $jadwal->is_recurring ? 'bg-indigo-100 text-indigo-700' : 'bg-amber-100 text-amber-800' }}">
                                            {{ $jadwal->frekuensi_label }}
                                        </span>
                                        <span class="rounded-md px-2 py-0.5 text-[10px] font-semibold {{ $isJadwalAktif ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                            {{ $isJadwalAktif ? 'Aktif' : 'Selesai / Nonaktif' }}
                                        </span>
                                    </div>

                                    <p class="text-[11px] font-mono text-slate-500">
                                        {{ $refKode }} · {{ $refNama }}
                                    </p>
                                    <p class="text-[11px] text-slate-600 leading-relaxed">
                                        {{ $jadwal->pesan_alert }}
                                    </p>

                                    @if($targetLabels !== [])
                                        <div class="flex flex-wrap items-center gap-1.5 pt-0.5">
                                            <span class="text-[10px] font-medium text-slate-400">Penerima:</span>
                                            @foreach($targetLabels as $labelPenerima)
                                                <span class="rounded-md bg-slate-100 px-2 py-0.5 text-[10px] font-semibold text-slate-700">
                                                    {{ $labelPenerima }}
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </div>
                            </div>

                            <div class="flex flex-col items-end gap-1.5 shrink-0 text-right">
                                <span class="text-[11px] font-semibold text-[#213153]">
                                    {{ $isJadwalAktif ? 'Jadwal berikutnya:' : 'Terjadwal pada:' }}
                                    {{ $jadwal->waktu_trigger ? $jadwal->waktu_trigger->translatedFormat('d M Y, H:i') : '-' }}
                                </span>
                                @if($jadwal->last_triggered_at)
                                    <span class="text-[10px] text-slate-400">
                                        Terakhir dikirim: {{ $jadwal->last_triggered_at->translatedFormat('d M Y, H:i') }}
                                    </span>
                                @else
                                    <span class="text-[10px] text-slate-400">
                                        {{ $jadwal->kategori_jadwal_label }} · Menunggu tanggal pemicu
                                    </span>
                                @endif

                                @if($canManageJadwal)
                                    <button
                                        type="button"
                                        @click="openEdit = !openEdit"
                                        class="mt-1 inline-flex items-center gap-1 rounded-lg border border-slate-200 bg-white px-2.5 py-1 text-[11px] font-semibold text-[#213153] hover:border-[#0969da] hover:text-[#0969da] transition cursor-pointer"
                                    >
                                        <span x-text="openEdit ? 'Tutup' : 'Atur'">Atur</span>
                                    </button>
                                @endif
                            </div>
                        </div>

                        @if($canManageJadwal)
                            <form
                                x-show="openEdit"
                                x-cloak
                                action="{{ route('notifikasi.jadwal.update', $jadwal->id_reminder) }}"
                                method="POST"
                                class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 space-y-3"
                            >
                                @csrf
                                @method('PATCH')
                                <input type="hidden" name="editing_reminder_id" value="{{ $jadwal->id_reminder }}">

                                <div class="grid grid-cols-1 md:grid-cols-2 gap-3">
                                    <div>
                                        <label for="waktu_trigger_{{ $jadwal->id_reminder }}" class="block text-[11px] font-bold text-slate-700 mb-1">
                                            Tanggal Pemicu
                                        </label>
                                        <input
                                            type="date"
                                            id="waktu_trigger_{{ $jadwal->id_reminder }}"
                                            name="waktu_trigger"
                                            value="{{ $selectedDate }}"
                                            required
                                            class="w-full h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                                        />
                                    </div>

                                    <div>
                                        <label for="is_active_{{ $jadwal->id_reminder }}" class="block text-[11px] font-bold text-slate-700 mb-1">
                                            Status
                                        </label>
                                        <select
                                            id="is_active_{{ $jadwal->id_reminder }}"
                                            name="is_active"
                                            class="w-full h-9 rounded-lg border border-slate-200 bg-white px-3 text-xs text-slate-800 focus:border-[#0969da] focus:ring-2 focus:ring-[#0969da]/20"
                                        >
                                            <option value="1" {{ $selectedActive === '1' ? 'selected' : '' }}>Aktif</option>
                                            <option value="0" {{ $selectedActive === '0' ? 'selected' : '' }}>Nonaktif</option>
                                        </select>
                                    </div>
                                </div>

                                <div class="space-y-1.5">
                                    <span class="block text-[11px] font-bold text-slate-700">Penerima Pengingat Jadwal</span>
                                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-2">
                                        @foreach($reminderTargetOptions as $targetKey => $targetMeta)
                                            <label class="flex items-center gap-2 rounded-lg border border-slate-200 bg-white px-2.5 py-1.5 text-xs text-slate-700 cursor-pointer hover:border-[#0969da]/50">
                                                <input
                                                    type="checkbox"
                                                    name="reminder_targets[]"
                                                    value="{{ $targetKey }}"
                                                    {{ in_array($targetKey, $checkedTargets, true) ? 'checked' : '' }}
                                                    class="rounded border-slate-300 text-[#0969da] focus:ring-[#0969da]/30"
                                                />
                                                <span>{{ $targetMeta['label'] }}</span>
                                            </label>
                                        @endforeach
                                    </div>
                                    @if($isEditingThisRow && $errors->has('reminder_targets'))
                                        <p class="text-[11px] text-rose-600 font-medium">{{ $errors->first('reminder_targets') }}</p>
                                    @endif
                                </div>

                                <div class="flex items-center justify-end gap-2 pt-1">
                                    <button
                                        type="button"
                                        @click="openEdit = false"
                                        class="h-8 px-3 rounded-lg border border-slate-200 bg-white text-xs font-semibold text-slate-600 hover:bg-slate-100 transition cursor-pointer"
                                    >
                                        Batal
                                    </button>
                                    <button
                                        type="submit"
                                        class="h-8 px-4 rounded-lg bg-[#0969da] text-xs font-semibold text-white hover:bg-blue-700 transition cursor-pointer"
                                    >
                                        Simpan
                                    </button>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="p-12 text-center">
                        <svg class="size-10 text-slate-300 mx-auto mb-2.5" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4l3 3m6-3a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                        <h3 class="text-sm font-bold text-[#213153]">Belum Ada Jadwal Pengingat</h3>
                        <p class="text-xs text-slate-400 mt-1 max-w-md mx-auto">
                            Jadwal pengingat dibuat secara otomatis saat kontrak, belanja langsung, atau tagihan pembayaran dicatat di sistem.
                        </p>
                    </div>
                @endforelse
            </div>

            @if($jadwalList->hasPages())
                <div class="px-4 py-3 bg-slate-50/60 border-t border-slate-100 flex items-center justify-between">
                    <div class="text-xs text-slate-500">
                        Menampilkan {{ $jadwalList->firstItem() }} - {{ $jadwalList->lastItem() }} dari {{ $jadwalList->total() }} jadwal
                    </div>
                    <div>
                        {{ $jadwalList->links() }}
                    </div>
                </div>
            @endif
