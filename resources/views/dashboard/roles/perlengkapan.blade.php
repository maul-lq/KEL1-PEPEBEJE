{{--
  Informasi File

  Penulis   : Rizlrad Fz
  Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
  Ringkasan : Sub-view dasbor ini buat untuk modul Unit Perlengkapan & Pengelola BMN berisi
              KPI barang masuk/BAST/rasio aset, jadwal barang datang, dan riwayat bukti serah terima.
--}}
{{--
   Panel Workspace Dasbor Unit Perlengkapan & BMN (`dashboard.roles.perlengkapan`).

  Tujuan: menggabungkan jadwal kontrak maupun belanja langsung yang barangnya siap diperiksa
          fisik agar petugas Perlengkapan segera menerbitkan BAST bertoken digital.
  Parameter: `$user` (User), `$stats` (array), `$roleData` (array).
  Nilai kembali: Fragmen HTML 4 KPI penerimaan barang dan dua panel jadwal/riwayat BAST.
  Contoh pemanggilan: `@includeIf('dashboard.roles.perlengkapan', [...])`
--}}
@php
    $canViewPenerimaan = $user->hasAnyPermission(['penerimaan.view', 'penerimaan.bast_create', 'penerimaan.bast_sign']);
    $canActBast = $user->hasAnyPermission(['penerimaan.bast_create', 'penerimaan.bast_sign']);
    $penerimaanHref = $canViewPenerimaan ? route('penerimaan.index') : null;
    $bastHref = $canActBast ? route('penerimaan.index') : null;
    $jadwalPengirimanList = $canActBast ? ($roleData['jadwal_pengiriman'] ?? collect()) : collect();
@endphp

<div class="space-y-6">
    {{-- 1. 4-COLUMN FIGMA KPI STAT CARDS --}}
    <div class="grid grid-cols-1 sm:grid-cols-2 xl:grid-cols-4 gap-5">
        <x-figma-stat-card
            title="Menunggu Diterima"
            :value="$stats['belum_diperiksa'] ?? 0"
            subtitle="Barang tiba perlu pemeriksaan"
            variant="action"
            :href="$bastHref"
        />

        <x-figma-stat-card
            title="Kontrak & Kwitansi"
            :value="$stats['spk_masuk'] ?? 0"
            subtitle="Siap pemeriksaan barang"
            variant="active"
            :href="$penerimaanHref"
        />

        <x-figma-stat-card
            title="Serah Terima Terbit"
            :value="$stats['total_bast'] ?? 0"
            subtitle="Bukti terima selesai"
            variant="done"
            :href="$penerimaanHref"
        />

        <x-figma-stat-card
            title="Jenis Aset"
            :value="($stats['belanja_barang'] ?? 0) . ' / ' . ($stats['belanja_modal'] ?? 0)"
            subtitle="Persediaan vs aset tetap"
            variant="bell"
            :href="$penerimaanHref"
        />
    </div>

    {{-- 2. 2-COLUMN FIGMA OPERATION GRID --}}
    <x-figma-workspace
        leftTitle="Perlu Tindakan Anda"
        :leftHref="$bastHref"
        rightTitle="Riwayat Serah Terima"
        :rightHref="$penerimaanHref"
    >
        <x-slot:left>
            @forelse($jadwalPengirimanList as $itemKirim)
                @php
                    $isLangsung = !empty($itemKirim['is_langsung']);
                    $isTidakSesuai = !empty($itemKirim['is_tidak_sesuai']);
                    $batasKirimRaw = $itemKirim['batas_kirim'] ?? null;
                    $batasKirimLabel = (!empty($batasKirimRaw) && strtotime((string) $batasKirimRaw))
                        ? date('d M Y', strtotime((string) $batasKirimRaw))
                        : ($batasKirimRaw ?: '-');
                    $refPrefix = $isLangsung ? 'Belanja Langsung <= 50 Juta' : 'No. Kontrak';
                    $cardHref = ($isTidakSesuai && $bastHref && !empty($itemKirim['id_penerimaan']))
                        ? ($bastHref . '#tindak-lanjut-' . $itemKirim['id_penerimaan'])
                        : $bastHref;
                @endphp
                <x-figma-action-card
                    :index="$loop->index"
                    variant="action"
                    :title="$itemKirim['judul_paket'] ?? 'Paket Pengadaan'"
                    :meta="$refPrefix . ': ' . ($itemKirim['nomor_referensi'] ?? '-') . ($isTidakSesuai ? ' • Diperiksa: ' : ' • Batas: ') . $batasKirimLabel"
                    :submeta="'Rekanan: ' . ($itemKirim['vendor_nama'] ?? 'Penyedia Resmi')"
                    :badge="$itemKirim['badge_label'] ?? 'Siap Periksa'"
                    :badgeClass="$itemKirim['badge_class'] ?? 'bg-[#fff5df] text-[#99660d]'"
                    :href="$cardHref"
                    :buttonLabel="$isTidakSesuai ? 'Tindak Lanjut' : 'Buka'"
                />
            @empty
                <x-figma-empty
                    title="Belum ada barang menunggu pemeriksaan"
                    subtitle=""
                />
            @endforelse
        </x-slot:left>

        <x-slot:right>
            <div class="bg-[#deeeff] rounded-[5px] h-[35px] px-3 flex items-center text-[#4a4a4a] text-[13px] md:text-[14px] font-semibold">
                <div class="w-[22%] shrink-0">No. Bukti Terima</div>
                <div class="w-[24%] shrink-0">Penyedia</div>
                <div class="flex-1 px-2">Nama Paket</div>
                <div class="w-[18%] shrink-0 text-right">Klasifikasi</div>
            </div>

            <div class="divide-y divide-[#d2d2d2]">
                @forelse($roleData['bast_terbaru'] ?? [] as $bast)
                    @php
                        $noBast = $bast->nomor_bast ?? ('BAST-' . $bast->id_penerimaan);
                        $penyedia = $bast->paket->vendor->nama_vendor ?? 'Penyedia';
                        $paketNama = $bast->paket->nama_paket ?? 'Paket Pengadaan';
                        $klasifikasi = $bast->kategori_belanja === 'belanja_modal' ? 'Aset Tetap' : 'Persediaan';
                    @endphp
                    <div class="py-2.5 px-3 flex items-center text-[#4a4a4a] text-[12px] hover:bg-slate-50/80 transition-colors">
                        <div class="w-[22%] shrink-0 font-mono font-semibold truncate" title="{{ $noBast }}">
                            {{ $noBast }}
                        </div>
                        <div class="w-[24%] shrink-0 font-medium truncate" title="{{ $penyedia }}">
                            {{ $penyedia }}
                        </div>
                        <div class="flex-1 px-2 font-medium truncate" title="{{ $paketNama }}">
                            {{ $paketNama }}
                        </div>
                        <div class="w-[18%] shrink-0 font-semibold text-right truncate {{ $bast->kategori_belanja === 'belanja_modal' ? 'text-[#0969da]' : 'text-[#087F79]' }}">
                            {{ $klasifikasi }}
                        </div>
                    </div>
                @empty
                    <div class="py-10 text-center text-xs text-slate-400">
                        Belum ada bukti serah terima barang.
                    </div>
                @endforelse
            </div>
        </x-slot:right>
    </x-figma-workspace>
</div>
