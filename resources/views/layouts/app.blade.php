{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Layout utama aplikasi SIM-PBJ yang merangkai kerangka global dua kolom terdiri
              dari partial sidebar navigasi RBAC (`sidebar`), topbar notifikasi & profil (`topbar`),
              manajer toast/alert (`notifications-and-alerts`), footer, serta modal PDF global.
--}}
{{--
   Template Layout Induk Aplikasi SIM-PBJ (`layouts.app`).

  Tujuan: memusatkan kerangka HTML5 global dengan pemuatan bundel lokal Vite dan mendelegasikan
          bagian sidebar, topbar, serta toast/flash alert ke partial masing-masing.
  Parameter (Blade Sections): `@yield('title')`, `@yield('content')`.
  Nilai kembali: Dokumen HTML5 lengkap dengan slot konten halaman anak di bagian utama.
  Contoh pemanggilan: `@extends('layouts.app')`
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>@yield('title', 'SIM-PBJ Politeknik Negeri Jakarta')</title>

    <!-- Dynamic Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Vite Assets (Tailwind CSS, Fontsource Inter & Iceland, Alpine.js) -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body x-data="appShell"
      data-auth-page="{{ Auth::check() ? '1' : '0' }}"
      data-idle-timeout-ms="{{ Auth::check() ? ((int) config('session.idle_timeout', 15) * 60 * 1000) : 0 }}"
      data-login-url="{{ route('login') }}"
      class="min-h-screen bg-[#F4F8FA] text-gray-800 flex antialiased">

    @auth
    @php
        $allHeaderNotifs = \App\Models\NotifikasiUser::with(['reminder.paket.permohonan', 'user.roleEntity.permissions'])
            ->where('id_user', Auth::id())
            ->where('is_dismissed', false)
            ->latest('id')
            ->take(8)
            ->get();
        $headerNotifPayloads = $allHeaderNotifs->map(fn ($n) => $n->toApiPayload())->values();
        $unreadHeaderCount = \App\Models\NotifikasiUser::where('id_user', Auth::id())
            ->where('is_dismissed', false)
            ->where('is_read', false)
            ->count();
        $menuOn  = 'bg-[#0969da] text-white shadow-lg shadow-[#0969da]/40 font-semibold';
        $menuOff = 'text-slate-300 hover:bg-white/10 hover:text-white';
    @endphp

    @include('layouts.partials.sidebar')
    @endauth

    <!-- 2. KOLOM KANAN: TOP BANNER (FIGMA 484:3391) + KONTEN UTAMA + FOOTER -->
    <div class="flex min-h-screen min-w-0 flex-1 flex-col">

        @include('layouts.partials.topbar')

        <!-- KONTEN UTAMA HALAMAN -->
        <main class="min-w-0 flex-1 p-6 md:p-8">

            @include('layouts.partials.notifications-and-alerts')

            {{-- Injeksi Isi Halaman --}}
            @yield('content')

        </main>

        <!-- FOOTER -->
        <footer class="py-4 px-6 text-center text-xs text-slate-500 border-t border-slate-200/60 bg-white">
            &copy; {{ date('Y') }} <strong>SIM-PBJ Politeknik Negeri Jakarta</strong>. Jl. Prof. Dr. G.A. Siwabessy, Kampus UI Depok 16425.
        </footer>

    </div>

    <!-- Modal Pratinjau Dokumen PDF Global -->
    <x-doc-preview-modal />

</body>
</html>
