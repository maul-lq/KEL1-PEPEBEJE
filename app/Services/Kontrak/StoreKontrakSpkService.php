<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pengunggahan dokumen perikatan tunggal (SPK/Surat Pesanan/Surat Kontrak) paket > Rp50jt, penetapan vendor, pengembalian efisiensi ke MAK, serta reminder kontrak.
 */

namespace App\Services\Kontrak;

use App\Models\AuditLog;
use App\Models\KontrakSPK;
use App\Models\PaketPengadaan;
use App\Models\User;
use App\Models\Vendor;
use App\Rules\DokumenUploadRule;
use App\Services\Notifikasi\ManageReminderScheduleService;
use App\Services\PengadaanNotificationService;
use App\Services\PengadaanRoutingService;
use Carbon\Carbon;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

/**
 * Layanan Penerbitan & Pengunggahan Dokumen Kontrak/SPK
 *
 * Menegakkan aturan 1 dokumen perikatan per paket > Rp50 juta, melarang kontrak pada Belanja Langsung <= Rp50 juta,
 * membatasi nilai kontrak tidak melebihi HPS, mengembalikan selisih efisiensi anggaran ke MAK, serta membangkitkan reminder.
 *
 * Parameter konstruktor: `PengadaanNotificationService $notificationService` — pengirim notifikasi terbit kontrak.
 * Nilai kembali         : `RedirectResponse` ke halaman kontrak dengan pesan konfirmasi dan efisiensi anggaran.
 *
 * Contoh pemanggilan:
 * `return app(StoreKontrakSpkService::class)->handle($request, Auth::user());`
 */
class StoreKontrakSpkService
{
    /**
     * Menyuntikkan layanan notifikasi pengadaan saat kontrak resmi diterbitkan.
     *
     * @param  PengadaanNotificationService  $notificationService  Layanan pengirim notifikasi PBJ.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$service = app(StoreKontrakSpkService::class);`
     */
    public function __construct(
        public PengadaanNotificationService $notificationService
    ) {}

    /**
     * Memvalidasi, menyimpan satu dokumen perikatan terpilih, mengembalikan efisiensi MAK, dan membangkitkan pengingat pengiriman.
     *
     * @param  Request  $request  Payload unggah dokumen kontrak, vendor, nilai akhir, tanggal, dan sifat kontrak.
     * @param  User  $user  Pengguna PPBJ pemegang izin `spk.create`.
     * @return RedirectResponse Redirect ke `kontrak.index` atau kembali dengan error validasi aturan bisnis.
     *
     * Contoh pemanggilan:
     * `return $storeService->handle($request, Auth::user());`
     */
    public function handle(Request $request, User $user): RedirectResponse
    {
        $validated = $request->validate([
            'kode_paket' => ['required'],
            'nama_vendor' => ['required', 'string', 'max:255'],
            'file_dokumen_legalitas' => ['nullable', DokumenUploadRule::pdfOrImage()],
            'tipe_dokumen' => ['nullable', 'string', 'in:spk,surat_pesanan,surat_kontrak,SPK,Kontrak,Surat Pesanan,Surat Kontrak'],
            'nomor_kontrak_spk' => ['required', 'string', 'max:100', 'unique:kontrak_spk,nomor_spk'],
            'nilai_kontrak' => ['required', 'numeric', 'min:1'],
            'tanggal_mulai' => ['required', 'date'],
            'tanggal_selesai' => ['required', 'date', 'after_or_equal:tanggal_mulai'],
            'file_spk' => [
                'required',
                // mewajibkan berkas kontrak perikatan murni berformat PDF (menolak Word, gambar, maupun berkas lain yang diganti nama).
                DokumenUploadRule::strictPdfClosure('Berkas SPK/Kontrak harus berupa dokumen resmi berformat PDF.'),
            ],
            'sifat_kontrak' => ['nullable', 'string'],
            'jadwal_pengiriman' => ['nullable', 'date'],
            // mewajibkan minimal 1 penerima jika formulir UI mengirimkan penanda konfigurasi, namun tetap memberi default aman bagi request tanpa field ini.
            'reminder_targets' => [
                Rule::requiredIf($request->boolean('reminder_targets_configured')),
                'array',
                'min:1',
            ],
            'reminder_targets.*' => ['string', 'in:ppbj,keuangan,ppk,perlengkapan'],
        ], [
            'nama_vendor.required' => 'Nama Vendor pemenang wajib diisi sebelum mengunggah dokumen kontrak.',
            'file_spk.required' => 'Berkas SPK/Kontrak resmi berformat PDF wajib diunggah.',
            'reminder_targets.required' => 'Pilih minimal satu penerima pengingat jadwal.',
            'reminder_targets.min' => 'Pilih minimal satu penerima pengingat jadwal.',
        ]);

        $paket = PaketPengadaan::with('permohonan')->where('nomor_paket', $validated['kode_paket'])->firstOrFail();

        // menolak penerbitan Kontrak/SPK pada paket <= Rp50 juta karena jalur Belanja Langsung cukup memakai Kwitansi tanpa kontrak.
        $hpsLama = (float) $paket->nilai_hps;
        if ($paket->jalur_routing === PaketPengadaan::ROUTING_LANGSUNG || $hpsLama <= 50000000) {
            return back()->withErrors([
                'kode_paket' => 'Paket hingga Rp 50.000.000 termasuk Belanja Langsung (cukup menggunakan Kwitansi tanpa kontrak).',
            ])->withInput();
        }

        // mewajibkan status paket sudah lolos persetujuan PPK sebelum PPBJ menerbitkan dokumen perikatan agar tidak melompati kendali anggaran PPK.
        if (! in_array($paket->status_paket, [
            PaketPengadaan::STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ,
            PaketPengadaan::STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP,
            'disetujui',
            'spk_terbit',
        ], true)) {
            return back()->withErrors([
                'kode_paket' => 'Dokumen paket ini belum disetujui PPK. Unit Pengadaan baru dapat menerbitkan dokumen kontrak setelah disetujui PPK.',
            ])->withInput();
        }

        // membatasi maksimal 1 dokumen perikatan per paket (tidak boleh ada SPK sekaligus Surat Kontrak untuk satu paket).
        if (KontrakSPK::where('nomor_paket', $paket->nomor_paket)->exists()) {
            return back()->withErrors([
                'kode_paket' => 'Paket ini sudah memiliki dokumen kontrak. Setiap paket hanya menggunakan satu jenis dokumen kontrak.',
            ])->withInput();
        }

        $nilaiKontrak = round((float) $validated['nilai_kontrak'], 2);
        $hpsLama = round($hpsLama, 2);

        // menjaga konsistensi jalur pengadaan: paket jalur >50jt tidak boleh menerbitkan kontrak <= Rp50 juta karena nominal <=50jt merupakan jalur Belanja Langsung.
        if ($nilaiKontrak <= 50000000) {
            return back()->withErrors([
                'nilai_kontrak' => 'Nilai Kontrak Akhir pada paket jalur di atas Rp 50.000.000 harus lebih besar dari Rp 50.000.000 agar konsisten dengan jalur pengadaan.',
            ])->withInput();
        }

        // menolak nilai kontrak yang melebihi HPS karena pagu MAK tidak boleh terlampaui secara sepihak di tahap perikatan.
        if ($nilaiKontrak > $hpsLama) {
            return back()->withErrors([
                'nilai_kontrak' => 'Nilai Kontrak Akhir (Rp '.number_format($nilaiKontrak, 0, ',', '.').') tidak boleh melebihi Perkiraan Harga paket (Rp '.number_format($hpsLama, 0, ',', '.').').',
            ])->withInput();
        }

        $legalitasPath = $request->hasFile('file_dokumen_legalitas')
            ? $request->file('file_dokumen_legalitas')->store('vendor_legalitas', 'public')
            : null;

        $tipeInput = Str::lower(str_replace(' ', '_', $validated['tipe_dokumen'] ?? 'spk'));
        $tipeDokumen = match ($tipeInput) {
            'surat_pesanan' => KontrakSPK::DOKUMEN_SURAT_PESANAN,
            'kontrak', 'surat_kontrak' => KontrakSPK::DOKUMEN_SURAT_KONTRAK,
            default => KontrakSPK::DOKUMEN_SPK,
        };

        $sifatInput = Str::lower(str_replace(' ', '_', $validated['sifat_kontrak'] ?? 'lump_sum'));
        $sifatKontrak = match ($sifatInput) {
            'harga_satuan' => KontrakSPK::TIPE_HARGA_SATUAN,
            'sekali_selesai' => KontrakSPK::TIPE_SEKALI_SELESAI,
            'termin_bulanan' => KontrakSPK::TIPE_TERMIN_BULANAN,
            'kontrak_tahunan' => KontrakSPK::TIPE_KONTRAK_TAHUNAN,
            default => KontrakSPK::TIPE_LUMPSUM,
        };

        $fileSpkPath = $request->file('file_spk')->store('spk', 'public');

        $namaVendor = trim($validated['nama_vendor']);
        $selectedTargetKeys = ! empty($validated['reminder_targets'])
            ? array_values(array_unique($validated['reminder_targets']))
            : ManageReminderScheduleService::DEFAULT_KONTRAK_TARGET_KEYS;
        $targetPermissions = ManageReminderScheduleService::targetKeysToPermissions($selectedTargetKeys);

        $isRecurringKontrak = in_array($sifatKontrak, [
            KontrakSPK::TIPE_TERMIN_BULANAN,
            KontrakSPK::TIPE_KONTRAK_TAHUNAN,
        ], true);
        // menghitung jadwal awal non-null sesuai constraint kolom: kontrak berkala tanpa jadwal eksplisit mulai pada tanggal_mulai + 1 bulan (maksimal tanggal_selesai).
        $jadwalPengiriman = $validated['jadwal_pengiriman'] ?? null;
        if (empty($jadwalPengiriman)) {
            if ($isRecurringKontrak) {
                $awalBulanan = Carbon::parse($validated['tanggal_mulai'])->addMonthsNoOverflow(1);
                $batasSelesai = Carbon::parse($validated['tanggal_selesai']);
                $jadwalPengiriman = $awalBulanan->gt($batasSelesai)
                    ? $batasSelesai->toDateString()
                    : $awalBulanan->toDateString();
            } else {
                $jadwalPengiriman = $validated['tanggal_selesai'];
            }
        }

        try {
            $hasil = DB::transaction(function () use (
                $validated,
                $user,
                $namaVendor,
                $legalitasPath,
                $tipeDokumen,
                $sifatKontrak,
                $jadwalPengiriman,
                $nilaiKontrak,
                $fileSpkPath
            ): array {
                // mengunci baris paket agar dua permintaan paralel tidak dapat menerbitkan 2 dokumen perikatan atau mengembalikan efisiensi MAK ganda.
                $lockedPaket = PaketPengadaan::with('permohonan')
                    ->where('nomor_paket', $validated['kode_paket'])
                    ->lockForUpdate()
                    ->firstOrFail();

                if (KontrakSPK::where('nomor_paket', $lockedPaket->nomor_paket)->exists()) {
                    throw new DomainException('Paket ini sudah memiliki dokumen kontrak. Setiap paket hanya menggunakan satu jenis dokumen kontrak.');
                }

                $hpsTerkunci = round((float) $lockedPaket->nilai_hps, 2);
                if ($nilaiKontrak > $hpsTerkunci) {
                    throw new DomainException('Nilai Kontrak Akhir (Rp '.number_format($nilaiKontrak, 0, ',', '.').') tidak boleh melebihi Perkiraan Harga paket (Rp '.number_format($hpsTerkunci, 0, ',', '.').').');
                }

                $vendor = Vendor::firstOrCreate(
                    ['nama_vendor' => $namaVendor],
                    ['file_dokumen_legalitas' => $legalitasPath]
                );
                if ($legalitasPath && $vendor->file_dokumen_legalitas !== $legalitasPath) {
                    $vendor->file_dokumen_legalitas = $legalitasPath;
                    $vendor->save();
                }

                $createdKontrak = KontrakSPK::create([
                    'nomor_spk' => $validated['nomor_kontrak_spk'],
                    'nomor_paket' => $lockedPaket->nomor_paket,
                    'id_user' => $user->id_user,
                    'tipe_dokumen' => $tipeDokumen,
                    'sifat_kontrak' => $sifatKontrak,
                    'status_spk' => 'aktif',
                    'tanggal_spk' => now(),
                    'tanggal_mulai' => $validated['tanggal_mulai'],
                    'tanggal_selesai' => $validated['tanggal_selesai'],
                    'jadwal_pengiriman' => $jadwalPengiriman,
                    'nilai_kontrak' => $nilaiKontrak,
                    'file_spk' => $fileSpkPath,
                ]);

                $lockedPaket->id_vendor = $vendor->id;
                $lockedPaket->nominal_harga_akhir = $nilaiKontrak;
                $lockedPaket->status_paket = 'spk_terbit';

                $efisiensi = PengadaanRoutingService::terapkanEfisiensiAnggaranAkhir(
                    $lockedPaket,
                    $hpsTerkunci,
                    $nilaiKontrak,
                    $user->id_user
                );

                $lockedPaket->save();

                return [
                    'kontrak' => $createdKontrak,
                    'paket' => $lockedPaket,
                    'hps_lama' => $hpsTerkunci,
                    'efisiensi' => $efisiensi,
                ];
            });
        } catch (DomainException $exception) {
            if ($fileSpkPath && Storage::disk('public')->exists($fileSpkPath)) {
                Storage::disk('public')->delete($fileSpkPath);
            }
            if ($legalitasPath && Storage::disk('public')->exists($legalitasPath)) {
                Storage::disk('public')->delete($legalitasPath);
            }

            return back()->withErrors([
                'nilai_kontrak' => $exception->getMessage(),
            ])->withInput();
        }

        /** @var KontrakSPK $kontrak */
        $kontrak = $hasil['kontrak'];
        $paket = $hasil['paket'];
        $hpsLama = $hasil['hps_lama'];
        $selisihEfisiensi = $hasil['efisiensi'];

        $paket->refresh();

        PengadaanRoutingService::generateReminders($paket, $kontrak, $targetPermissions);

        $infoEfisiensi = $selisihEfisiensi > 0
            ? ' (HPS disesuaikan dari Rp '.number_format($hpsLama, 0, ',', '.').' menjadi Rp '.number_format($nilaiKontrak, 0, ',', '.').'; efisiensi Rp '.number_format($selisihEfisiensi, 0, ',', '.').' dikembalikan ke MAK)'
            : '';

        AuditLog::catat(
            $user->id_user,
            'UPLOAD_DOKUMEN_PERIKATAN_TUNGGAL',
            'kontrak_spk',
            $kontrak->nomor_spk,
            null,
            'aktif',
            "Unggah dokumen perikatan terpilih ({$tipeDokumen}) nomor {$kontrak->nomor_spk} nilai Rp ".number_format($kontrak->nilai_kontrak, 0, ',', '.').$infoEfisiensi
        );

        $this->notificationService->notifyPenerbitanKontrak($kontrak);

        $labelJenisKontrak = match ($tipeDokumen) {
            KontrakSPK::DOKUMEN_SURAT_PESANAN => 'Surat Pesanan',
            KontrakSPK::DOKUMEN_SPK => 'Kontrak Kerja',
            KontrakSPK::DOKUMEN_SURAT_KONTRAK => 'Surat Kontrak',
            default => strtoupper(str_replace('_', ' ', $tipeDokumen)),
        };

        return redirect()->route('kontrak.index')->with(
            'success',
            "Dokumen kontrak ({$labelJenisKontrak}) nomor {$kontrak->nomor_spk} berhasil diunggah beserta Pengingat Jatuh Tempo dan tembusan ke Perlengkapan & Keuangan.".$infoEfisiensi
        );
    }
}
