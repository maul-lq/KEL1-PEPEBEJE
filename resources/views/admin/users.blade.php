{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade direktori manajemen pengguna Admin yang merangkai header, filter, tabel, dan modal CRUD dari partial terpisah.
--}}
@extends('layouts.app')

@section('title', 'Manajemen Pengguna - SIM-PBJ PNJ')

{{--
   Seksi Konten Direktori dan Manajemen Pengguna (`@section('content')`).

  Tujuan: Menyediakan CRUD direktori pegawai berbasis modal Alpine (`adminUsers`) melalui komposisi partial
          sehingga setiap modal dan tabel mudah dipelihara tanpa mengubah struktur data controller.
  Parameter (Data dari Controller): `$users`, `$stats`, `$availableRoles`, `$availableUnits`.
  Nilai kembali: Halaman HTML manajemen pengguna dan tiga dialog modal aksinya.
  Contoh pemanggilan: `return view('admin.users', compact('users', 'stats', 'availableRoles', 'availableUnits'));`
--}}
@section('content')
<div class="space-y-6" x-data="adminUsers">

    {{-- 1. HEADER --}}
    <div class="rounded-2xl bg-white p-6 shadow-sm border border-slate-200/80">
        <div class="flex flex-col md:flex-row md:items-center md:justify-between gap-4">
            <div>
                <div class="flex items-center gap-2">
                    <span class="text-xs text-slate-400 font-mono">Kelola Pengguna SIM-PBJ</span>
                </div>
                <h1 class="text-2xl font-bold text-[#213153] mt-1">Manajemen Pengguna</h1>
            </div>

            <div class="flex items-center gap-2.5 shrink-0">
                <a href="{{ route('admin.persetujuan-registrasi.index') }}"
                   class="px-3.5 py-2 rounded-xl border border-amber-300 bg-amber-50 text-xs font-bold text-amber-800 hover:bg-amber-100 transition inline-flex items-center gap-1.5 shadow-sm">
                    <svg class="size-4 text-amber-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M18 9v3m0 0v3m0-3h3m-3 0h-3m-2-5a4 4 0 11-8 0 4 4 0 018 0zM3 20a6 6 0 0112 0v1H3v-1z"/></svg>
                    <span>Antrean Persetujuan ({{ $stats['pending_approval'] }})</span>
                </a>

                <button
                    type="button"
                    @click="addUserModal = true"
                    class="px-4 py-2 rounded-xl bg-[#0969da] text-xs font-bold text-white hover:bg-blue-700 shadow-sm transition inline-flex items-center gap-2"
                >
                    <svg class="size-4" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M12 4v16m8-8H4"/></svg>
                    <span>+ Tambah Pengguna Baru</span>
                </button>
            </div>
        </div>
    </div>

    @if($errors->any())
        <div class="p-4 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1 shadow-sm">
            <div class="font-bold flex items-center gap-1.5">
                <svg class="size-4 text-rose-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 8v4m0 4h.01M21 12a9 9 0 11-18 0 9 9 0 0118 0z"/></svg>
                Terjadi kesalahan validasi data:
            </div>
            <ul class="list-disc list-inside space-y-0.5 pl-5">
                @foreach($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    @include('admin.partials.users-filters')
    @include('admin.partials.users-table')
    @include('admin.partials.users-create-modal')
    @include('admin.partials.users-edit-modal')
    @include('admin.partials.users-delete-modal')

</div>
@endsection
