{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade untuk menu navigasi vertikal berbasis RBAC di dalam bilah sisi
              aplikasi (Admin, Permohonan, Verifikasi Paralel, Paket, Kontrak, Penerimaan,
              Pembayaran, Laporan, Notifikasi, dan Profil).
--}}
{{--
  Partial Menu Navigasi Sidebar (`layouts.partials.sidebar-menu`).

  Tujuan: menyaring setiap tautan menu menggunakan permission RBAC dinamis agar tidak ada peran
          yang di-hardcode dan badge hitung antrean (Registrasi, PPK Awal, PPK Dokumen, Notifikasi)
          selalu mutakhir.
  Parameter:
    - `$u` (User) : pengguna aktif yang sedang login.
    - `$unreadHeaderCount` (int) : jumlah notifikasi belum dibaca.
    - `$menuOn` (string), `$menuOff` (string) : kelas gaya item menu aktif dan pasif.
  Nilai kembali: Elemen `<nav>` berisi seluruh menu vertikal responsif.
  Contoh pemanggilan: `@include('layouts.partials.sidebar-menu')`
--}}
    <!-- Menu Navigation Stack (Scrollable jika menu banyak) -->
    <nav class="relative z-10 flex w-full flex-1 flex-col gap-3 overflow-y-auto overflow-x-hidden px-1">

        <!-- 1. DASHBOARD (All Roles) -->
        @php $aDash = request()->routeIs('dashboard'); @endphp
        <a href="{{ route('dashboard') }}"
           title="Dashboard"
           class="flex h-[49px] w-full items-center gap-4 rounded-[10px] px-4 transition-all {{ $aDash ? $menuOn : $menuOff }}">
            <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <path d="M4 10.2 12 3.8l8 6.4V19a1.5 1.5 0 0 1-1.5 1.5H15v-4.5a1 1 0 0 0-1-1h-4a1 1 0 0 0-1 1v4.5H5.5A1.5 1.5 0 0 1 4 19z" fill="{{ $aDash ? 'currentColor' : 'none' }}"/>
            </svg>
            <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Dashboard</span>
        </a>

        @php
            $u = Auth::user();
        @endphp

        <!-- 2. ADMIN MODULES: RBAC & User Management (Berbasis Permission RBAC) -->
        @if($u->hasAnyPermission(['admin.approval_registrasi', 'admin.user_manage', 'admin.role_manage']))
            @if($u->hasPermission('admin.approval_registrasi'))
                @php
                    $pendingRegistrasiCount = \App\Models\User::where('status_registrasi', \App\Models\User::STATUS_REGISTRASI_MENUNGGU)->count();
                    $aReg = request()->routeIs('admin.persetujuan-registrasi.*');
                @endphp
                <a href="{{ route('admin.persetujuan-registrasi.index') }}"
                   title="Persetujuan Registrasi"
                   class="relative flex h-[49px] w-full items-center justify-between rounded-[10px] px-4 transition-all {{ $aReg ? $menuOn : $menuOff }}">
                    <div class="flex min-w-0 items-center gap-4">
                        <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z" />
                        </svg>
                        <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Persetujuan Registrasi</span>
                    </div>
                    @if($pendingRegistrasiCount > 0)
                        <span x-show="!sidebarExpanded" class="absolute top-2 right-2 flex size-2">
                            <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-amber-400 opacity-75"></span>
                            <span class="relative inline-flex rounded-full size-2 bg-amber-500"></span>
                        </span>
                        <span x-show="sidebarExpanded" x-cloak class="rounded-full bg-amber-500/20 px-2 py-0.5 text-[10px] font-bold text-amber-300">
                            {{ $pendingRegistrasiCount }}
                        </span>
                    @endif
                </a>
            @endif

            @if($u->hasPermission('admin.user_manage'))
                @php $aUsr = request()->routeIs('admin.users.*'); @endphp
                <a href="{{ route('admin.users.index') }}"
                   title="Manajemen Pengguna"
                   class="flex h-[49px] w-full items-center gap-4 rounded-[10px] px-4 transition-all {{ $aUsr ? $menuOn : $menuOff }}">
                    <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0M15 7a3 3 0 11-6 0 3 3 0 016 0zm6 3a2 2 0 11-4 0 2 2 0 014 0zM7 10a2 2 0 11-4 0 2 2 0 014 0z" />
                    </svg>
                    <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Manajemen Pengguna</span>
                </a>
            @endif

            @if($u->hasPermission('admin.role_manage'))
                @php $aRole = request()->routeIs('admin.roles.*'); @endphp
                <a href="{{ route('admin.roles.index') }}"
                   title="Peran &amp; Hak Akses"
                   class="flex h-[49px] w-full items-center gap-4 rounded-[10px] px-4 transition-all {{ $aRole ? $menuOn : $menuOff }}">
                    <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 6V4m0 2a2 2 0 100 4m0-4a2 2 0 110 4m-6 8a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4m6 6v10m6-2a2 2 0 100-4m0 4a2 2 0 110-4m0 4v2m0-6V4" />
                    </svg>
                    <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Peran &amp; Hak Akses</span>
                </a>
            @endif
        @endif

        <!-- 3. PERMOHONAN PENGAJUAN (Berbasis Permission RBAC) -->
        @if($u->hasAnyPermission(['permohonan.create', 'permohonan.view_own', 'permohonan.view_all', 'permohonan.delete']))
            @php
                $aUserPerm = request()->routeIs('permohonan.*');
                // menukar label menu menjadi Kelola / Hapus Pengajuan apabila operator hanya diberi hak hapus tanpa hak buat.
                $permMenuLabel = ($u->hasPermission('permohonan.delete') && ! $u->hasPermission('permohonan.create'))
                    ? 'Kelola / Hapus Pengajuan'
                    : 'Permohonan Pengadaan';
                $permMenuUrl = $u->hasAnyPermission(['permohonan.view_own', 'permohonan.view_all'])
                    ? route('permohonan.index')
                    : route('permohonan.create');
            @endphp
            <a href="{{ $permMenuUrl }}"
               title="{{ $permMenuLabel }}"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aUserPerm ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    @if($u->hasPermission('permohonan.delete') && ! $u->hasPermission('permohonan.create'))
                        <path stroke-linecap="round" stroke-linejoin="round" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                    @else
                        <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                    @endif
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">{{ $permMenuLabel }}</span>
            </a>
        @endif

        <!-- 4. STAFF BIDANG 2: Pemantauan Berkas Masuk (Baca-Saja) -->
        @if($u->hasPermission('verifikasi.bidang_2_view'))
            @php $aBidang2 = request()->routeIs('verifikasi.bidang-2*'); @endphp
            <a href="{{ route('verifikasi.bidang-2') }}"
               title="Pemantauan Berkas Masuk"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aBidang2 ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Pemantauan Berkas</span>
            </a>
        @endif

        <!-- 5. WADIR 2: Persetujuan Eksekutif & Disposisi -->
        @if($u->hasAnyPermission(['verifikasi.wadir_2_view', 'verifikasi.wadir_2_decide']))
            @php $aWadir2 = request()->routeIs('verifikasi.wadir-2*'); @endphp
            <a href="{{ route('verifikasi.wadir-2') }}"
               title="Persetujuan Eksekutif Wadir II"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aWadir2 ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Persetujuan Eksekutif</span>
            </a>
        @endif

        <!-- 6. PERENCANAAN: Alokasi & Penguncian Anggaran -->
        @if($u->hasAnyPermission(['anggaran.mak_view', 'anggaran.mak_manage', 'anggaran.mak_alokasi', 'anggaran.mak_lock', 'permohonan.split_mak']))
            @php $aPerencanaan = request()->routeIs('verifikasi.perencanaan*'); @endphp
            <a href="{{ route('verifikasi.perencanaan') }}"
               title="Verifikasi Anggaran"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPerencanaan ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 8c-1.657 0-3 .895-3 2s1.343 2 3 2 3 .895 3 2-1.343 2-3 2m0-8c1.11 0 2.08.402 2.599 1M12 8V7m0 1v8m0 0v1m0-1c-1.11 0-2.08-.402-2.599-1M21 12a9 9 0 11-18 0 9 9 0 0118 0z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Verifikasi Anggaran</span>
            </a>
        @endif

        <!-- 7. PPK: Persetujuan Awal Usulan PPK -->
        @if($u->hasPermission('verifikasi.ppk_approve'))
            @php
                $ppkAntreanCount = isset($stats['antrean_persetujuan_awal'])
                    ? $stats['antrean_persetujuan_awal']
                    : \App\Models\PermohonanPengadaan::where('id_user_ppk_awal', Auth::id())
                        ->whereIn('status_permohonan', [
                            \App\Models\PermohonanPengadaan::STATUS_MENUNGGU_ACC_WADIR_PPK,
                            \App\Models\PermohonanPengadaan::STATUS_REVIU_PARALEL,
                        ])
                        ->whereDoesntHave('verifikasiParalel', function ($q) {
                            $q->where('role_verifikator', \App\Models\VerifikasiParalel::ROLE_PPK)
                                ->where('status_keputusan', 'disetujui');
                        })
                        ->count();
                $aPPKVerif = request()->routeIs('verifikasi.ppk*');
            @endphp
            <a href="{{ route('verifikasi.ppk') }}"
               title="Persetujuan Awal Usulan PPK"
               class="relative flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPPKVerif ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Persetujuan Awal Usulan</span>
                @if($ppkAntreanCount > 0)
                    <span x-show="!sidebarExpanded" class="absolute top-2 right-2 flex size-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-cyan-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full size-2.5 bg-cyan-400"></span>
                    </span>
                    <span x-show="sidebarExpanded" x-cloak class="ml-auto rounded-full bg-cyan-400/20 px-2 py-0.5 text-[10px] font-bold text-cyan-300">
                        {{ $ppkAntreanCount }}
                    </span>
                @endif
            </a>
        @endif

        <!-- 8. PPBJ: Manajemen Paket Pengadaan -->
        @if($u->hasAnyPermission(['paket.create', 'paket.view_all', 'paket.reassign_ppk', 'permohonan.split_jenis']))
            @php $aPaket = request()->routeIs('paket.*'); @endphp
            <a href="{{ route('paket.index') }}"
               title="Paket Pengadaan"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPaket ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M20 7l-8-4-8 4m16 0l-8 4m8-4v10l-8 4m0-10L4 7m8 4v10M4 7v10l8 4" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Paket Pengadaan</span>
            </a>
        @endif

        <!-- 9. PANTAU PEJABAT PENGADAAN -->
        @if($u->canMonitorPp())
            @php $aMonitorPP = request()->routeIs('monitor-pp.*'); @endphp
            <a href="{{ route('monitor-pp.index') }}"
               title="Pantau Pejabat Pengadaan"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aMonitorPP ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Pantau Pejabat Pengadaan</span>
            </a>
        @endif

        <!-- 10. PP: Reviu & Negosiasi Harga -->
        @if($u->hasPermission('reviu.pp'))
            @php $aPPKontrak = request()->routeIs('kontrak.*') && (! $u->hasAnyPermission(['spk.create', 'reviu.ppk']) || request('tab') === 'reviu'); @endphp
            <a href="{{ route('kontrak.index', ['tab' => 'reviu']) }}"
               title="Reviu & Negosiasi Harga"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPPKontrak ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Reviu &amp; Negosiasi Harga</span>
            </a>
        @endif

        <!-- 10.B. PPK: Persetujuan Dokumen Pengadaan -->
        @if($u->hasPermission('reviu.ppk'))
            @php
                // menyertakan seluruh jalur paket termasuk Belanja Langsung <= 50 juta agar sinkron dengan antrean /reviu-pengadaan/ppk.
                $ppkPaketCount = \App\Models\PaketPengadaan::where('id_user_ppk', $u->id_user)
                    ->where('status_paket', \App\Models\PaketPengadaan::STATUS_MENUNGGU_APPROVAL_PPK)
                    ->count();
                $aPPKDokumen = request()->routeIs('ppk.persetujuan-dokumen*');
            @endphp
            <a href="{{ route('ppk.persetujuan-dokumen.index') }}"
               title="Persetujuan Dokumen Pengadaan"
               class="relative flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPPKDokumen ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2m-6 9l2 2 4-4" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Persetujuan Dokumen</span>
                @if($ppkPaketCount > 0)
                    <span x-show="!sidebarExpanded" class="absolute top-2 right-2 flex size-2.5">
                        <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-teal-400 opacity-75"></span>
                        <span class="relative inline-flex rounded-full size-2.5 bg-teal-400"></span>
                    </span>
                    <span x-show="sidebarExpanded" x-cloak class="ml-auto rounded-full bg-teal-400/20 px-2 py-0.5 text-[10px] font-bold text-teal-300">
                        {{ $ppkPaketCount }}
                    </span>
                @endif
            </a>
        @endif

        <!-- 11. KONTRAK PENGADAAN / DOKUMEN PERIKATAN -->
        @if($u->hasAnyPermission(['spk.create', 'reviu.ppk']))
            @php $aKontrakSPK = request()->routeIs('kontrak.*') && (! $u->hasPermission('reviu.pp') || request('tab') !== 'reviu'); @endphp
            <a href="{{ route('kontrak.index') }}"
               title="Dokumen &amp; Kontrak Pengadaan"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aKontrakSPK ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 12h6m-6 4h6m2 5H7a2 2 0 01-2-2V5a2 2 0 012-2h5.586a1 1 0 01.707.293l5.414 5.414a1 1 0 01.293.707V19a2 2 0 01-2 2z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Kontrak Pengadaan</span>
            </a>
        @endif

        <!-- 12. PERLENGKAPAN: Penerimaan & Serah Terima Barang -->
        @if($u->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign']))
            @php $aPerlengkapan = request()->routeIs('penerimaan.*'); @endphp
            <a href="{{ route('penerimaan.index') }}"
               title="Penerimaan &amp; Serah Terima Barang"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aPerlengkapan ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 8h14M5 8a2 2 0 110-4h14a2 2 0 110 4M5 8v10a2 2 0 002 2h10a2 2 0 002-2V8m-9 4h4" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Penerimaan Barang</span>
            </a>
        @endif

        <!-- 13. TAGIHAN & PEMBAYARAN -->
        @if($u->hasAnyPermission(['pembayaran.pencairan_sp2d', 'pembayaran.memo_wadir2', 'pembayaran.memo_ppk', 'pembayaran.spp_terbitkan', 'pembayaran.pengajuan']))
            @php $aKeuangan = request()->routeIs('pembayaran.*'); @endphp
            <a href="{{ route('pembayaran.index') }}"
               title="Tagihan &amp; Pembayaran"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aKeuangan ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" fill="none" stroke="currentColor" stroke-width="1.6" viewBox="0 0 24 24">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M17 9V7a2 2 0 00-2-2H5a2 2 0 00-2 2v6a2 2 0 002 2h2m2 4h10a2 2 0 002-2v-6a2 2 0 00-2-2H9a2 2 0 00-2 2v6a2 2 0 002 2zm7-5a2 2 0 11-4 0 2 2 0 014 0z" />
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Tagihan &amp; Pembayaran</span>
            </a>
        @endif

        <!-- 12. RIWAYAT & LAPORAN (Berbasis Permission RBAC) -->
        @if($u->hasAnyPermission(['monitoring.view', 'laporan.rekapitulasi', 'audit_log.view']))
            @php $aLaporan = request()->routeIs('laporan.*', 'monitoring.*'); @endphp
            <a href="{{ route('laporan.index') }}"
               title="Riwayat & Laporan"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aLaporan ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <path d="M3 3v18h18"/>
                    <path d="M18 17V9"/>
                    <path d="M13 17V5"/>
                    <path d="M8 17v-3"/>
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Riwayat &amp; Laporan</span>
            </a>
        @endif

        <!-- 14. NOTIFIKASI & REMINDER (All Roles) -->
        @php
            $aNotif = request()->routeIs('notifikasi.*');
            $unreadCount = $unreadHeaderCount ?? 0;
        @endphp
        <a href="{{ route('notifikasi.index') }}"
           title="Notifikasi & Reminder"
           class="relative flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aNotif ? $menuOn : $menuOff }}">
            <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                <path d="M6 10a6 6 0 1 1 12 0c0 3.2 1 4.7 2 5.8a.6.6 0 0 1-.45 1H4.45a.6.6 0 0 1-.45-1C5 14.7 6 13.2 6 10z" fill="{{ $aNotif ? 'currentColor' : 'none' }}"/>
                <path d="M10 20a2 2 0 0 0 4 0"/>
            </svg>
            <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Notifikasi &amp; Reminder</span>
            @if($unreadCount > 0)
                <span x-show="!sidebarExpanded" class="absolute top-2 right-2 flex size-2.5">
                    <span class="animate-ping absolute inline-flex h-full w-full rounded-full bg-cyan-400 opacity-75"></span>
                    <span class="relative inline-flex rounded-full size-2.5 bg-cyan-400"></span>
                </span>
                <span x-show="sidebarExpanded" x-cloak class="ml-auto rounded-full bg-cyan-400/20 px-2 py-0.5 text-[10px] font-bold text-cyan-300">
                    {{ $unreadCount }}
                </span>
            @endif
        </a>

        <!-- Garis Pembatas Bawah -->
        <div class="mx-1 my-1 h-px bg-white/15 w-full"></div>

        <!-- 15. PROFIL (All Roles) -->
        @php $aProf = request()->routeIs('profile.*'); @endphp
        <div class="w-full">
            <a href="{{ route('profile.index') }}"
               title="Profil"
               class="flex h-[49px] items-center gap-4 rounded-[10px] px-4 transition-all w-full {{ $aProf ? $menuOn : $menuOff }}">
                <svg class="size-5 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round">
                    <circle cx="12" cy="8" r="3.5" fill="{{ $aProf ? 'currentColor' : 'none' }}"/>
                    <path d="M5 20v-.5c0-2.6 3.1-4.5 7-4.5s7 1.9 7 4.5v.5z" fill="{{ $aProf ? 'currentColor' : 'none' }}"/>
                </svg>
                <span x-show="sidebarExpanded" x-cloak class="whitespace-nowrap text-sm">Profil</span>
            </a>
        </div>
    </nav>
