{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade halaman Profil yang mengorkestrasi partial kartu biodata, kartu keamanan/pengingat, dan ketiga modal profil.
--}}
@extends('layouts.app')

@section('title', 'Profil - SIM-PBJ')

{{--
   Seksi Konten Halaman Profil Pengguna (`profile.index`).

  Tujuan: Menyematkan sinyal pembuka modal otomatis via `data-*-modal-open` dan merangkai seluruh partial profil agar mudah dikelola.
  Parameter (Data dari Controller): `$user` (User login beserta relasi unit & role).
  Nilai kembali: Halaman HTML profil pegawai dan tiga dialog modal pengelolaan akun.
  Contoh pemanggilan: `return view('profile.index', compact('user'));`
--}}
@section('content')

<div x-data="profilePage"
     data-edit-modal-open="{{ (old('from_edit_modal') === '1' && ($errors->has('nama') || $errors->has('email') || $errors->has('nip') || $errors->has('no_hp') || $errors->has('jabatan') || $errors->has('foto_profil'))) ? '1' : '0' }}"
     data-password-modal-open="{{ ($errors->has('old_password') || $errors->has('new_password') || $errors->has('confirm_password') || session('password_modal_error')) ? '1' : '0' }}"
     data-delete-modal-open="{{ (session('delete_modal_error') || $errors->has('password_konfirmasi')) ? '1' : '0' }}"
     class="mx-auto max-w-[1750px]">

    {{-- PERINGATAN VALIDASI PROFIL & UNGGAH FOTO --}}
    @if($errors->hasAny(['nama', 'email', 'nip', 'no_hp', 'jabatan', 'foto_profil', 'file_upload']))
        <div class="mb-6 rounded-xl border border-rose-200 bg-rose-50 p-4 text-rose-800 shadow-sm">
            <ul class="list-disc list-inside space-y-1 text-sm font-medium">
                @foreach(['nama', 'email', 'nip', 'no_hp', 'jabatan', 'foto_profil', 'file_upload'] as $profileField)
                    @foreach($errors->get($profileField) as $fieldError)
                        <li>{{ $fieldError }}</li>
                    @endforeach
                @endforeach
            </ul>
        </div>
    @endif

    {{-- HEADER HALAMAN --}}
    <div class="flex flex-wrap items-start justify-between gap-4">
        <div>
            <h1 class="text-[40px] font-semibold leading-tight text-black">Profil Saya</h1>
        </div>

        @if($user->hasPermission('admin.role_manage') && Route::has('admin.roles.index'))
            <a href="{{ route('admin.roles.index') }}"
               class="inline-flex h-11 items-center gap-2 rounded-lg bg-[#0969da] px-5 text-sm font-semibold text-white shadow-sm transition-colors hover:bg-blue-700">
                <svg class="size-5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" d="M9 12l2 2 4-4m5.618-4.016A11.955 11.955 0 0112 2.944a11.955 11.955 0 01-8.618 3.04A12.02 12.02 0 003 9c0 5.591 3.824 10.29 9 11.622 5.176-1.332 9-6.03 9-11.622 0-1.042-.133-2.052-.382-3.016z"/></svg>
                Peran &amp; Hak Akses
            </a>
        @endif
    </div>

    {{-- GRID KONTEN UTAMA --}}
    <div class="mt-10 grid items-start gap-[42px] xl:grid-cols-[1082fr_631fr]">
        @include('profile.partials.profile-info-card')
        @include('profile.partials.profile-security-cards')
    </div>

    @include('profile.partials.profile-edit-modal')
    @include('profile.partials.profile-password-modal')
    @include('profile.partials.profile-delete-modal')

</div>
@endsection
