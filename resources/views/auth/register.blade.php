{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : View Blade formulir pendaftaran akun pegawai baru PNJ yang mengomposisikan partial sidebar dan fields pendaftaran.
--}}
{{--
   Halaman Pendaftaran Akun Baru SIM-PBJ (`auth.register`).

  Tujuan: Mengumpulkan seluruh atribut kepegawaian wajib serta konfirmasi sandi dengan toggle `registerForm`
          sebelum dikirim untuk diverifikasi oleh Administrator.
  Parameter (Session & Error Validation): Daftar error validasi field dan input `old(...)`.
  Nilai kembali: Dokumen HTML lengkap halaman pendaftaran mandiri pegawai baru PNJ.
  Contoh pemanggilan: `return view('auth.register');`
--}}
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Buat Akun Baru - SIM-PBJ</title>

    <!-- Dynamic Favicon -->
    <link rel="icon" type="image/x-icon" href="{{ asset('favicon.ico') }}">

    <!-- Vite Assets (Tailwind CSS, Fontsource, Alpine.js) -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-white">

    <div class="relative flex min-h-screen items-center justify-center overflow-hidden bg-white p-4 font-sans sm:p-8" x-data="registerForm">
        <!-- Background Image -->
        <img
            src="https://api.builder.io/api/v1/image/assets/TEMP/a6a346ae9082d34ec87b3f43d83776d06c5ee139?width=3840"
            alt=""
            class="absolute inset-0 h-full w-full object-cover blur-[1px]"
        />
        <div class="absolute inset-0 bg-white/[0.68]"></div>
        <div class="pointer-events-none absolute -left-40 -top-40 h-[420px] w-[420px] rounded-full bg-[#3B82F6]/30 blur-3xl"></div>
        <div class="pointer-events-none absolute -bottom-48 -right-40 h-[480px] w-[480px] rounded-full bg-[#3B82F6]/30 blur-3xl"></div>

        <!-- Main Card Container -->
        <div class="relative z-10 flex w-full max-w-[1356px] flex-col overflow-hidden rounded-[10px] shadow-[0_0_25px_rgba(0,0,0,0.25)] lg:flex-row">
            @include('auth.partials.register-sidebar')

            <!-- Main Form Content -->
            <main class="flex-1 bg-white/[0.92] p-6 sm:p-10 lg:px-[67px] lg:py-[42px]">
                <div class="mb-2 flex flex-col justify-between gap-2 sm:flex-row sm:items-start">
                    <h1 class="text-3xl lg:text-4xl font-semibold text-black">Pendaftaran Akun Baru</h1>
                    <p class="text-lg font-medium text-[#AAA] sm:pt-1 sm:text-right">
                        Sudah punya akun? <a href="{{ route('login') }}" class="text-[#3B82F6] hover:underline">Masuk</a>
                    </p>
                </div>

                @if ($errors->any())
                    <div class="mt-4 p-4 rounded-lg bg-rose-50 border border-rose-200 text-rose-700 text-sm">
                        <strong class="font-bold">Terjadi kesalahan input:</strong>
                        <ul class="mt-1.5 list-disc list-inside text-xs space-y-1">
                            @foreach ($errors->all() as $error)
                                <li>{{ $error }}</li>
                            @endforeach
                        </ul>
                    </div>
                @endif

                <form
                    action="{{ route('register') }}"
                    method="POST"
                    class="mt-[30px] grid grid-cols-1 gap-x-6 gap-y-[18px] sm:grid-cols-2"
                >
                    @csrf
                    @include('auth.partials.register-fields')

                    <button
                        type="submit"
                        class="mt-[15px] h-[55px] rounded-[5px] bg-[#3B82F6] text-lg font-semibold text-white hover:bg-[#2f6fd8] transition-colors sm:col-span-2 shadow-sm"
                    >
                        Daftar Akun &rarr;
                    </button>
                </form>
            </main>
        </div>
    </div>

</body>
</html>
