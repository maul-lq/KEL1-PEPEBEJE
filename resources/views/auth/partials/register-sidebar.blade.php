{{--
  Informasi File

  Penulis   : DendyRafi, Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0)
  Ringkasan : Partial Blade panel identitas kiri pada halaman pendaftaran akun baru SIM-PBJ.
--}}
<aside class="flex flex-col items-start justify-between gap-10 bg-[radial-gradient(203%_267%_at_187%_-91%,rgba(35,76,144,0.85)_0%,rgba(59,130,246,0.85)_100%)] p-8 text-white lg:w-[485px] lg:shrink-0 lg:px-[52px] lg:pb-[16px] lg:pt-[95px]">
    <div class="flex w-full flex-col">
        <div class="flex items-center gap-3">
            <img
                src="{{ asset('favicon.ico') }}"
                alt="Logo SIM-PBJ"
                class="size-[77px] shrink-0 object-contain"
            />
            <span class="text-[28px] font-medium">SIM-PBJ</span>
        </div>
        <h2 class="mt-[43px] max-w-[382px] text-[30px] font-medium leading-snug">
            Aplikasi administratif Politeknik Negeri Jakarta
        </h2>
        <p class="mt-6 max-w-[382px] text-lg font-medium leading-[30px]">
            Sistem pengadaan barang dan jasa Politeknik Negeri Jakarta
        </p>
    </div>
    <p class="w-full text-center text-xs font-medium leading-[30px] text-white/50 lg:mt-[200px]">
        &copy; {{ date('Y') }} SIM-PBJ Politeknik Negeri Jakarta
    </p>
</aside>
