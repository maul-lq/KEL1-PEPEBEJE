<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan terpusat untuk menjaga konsistensi matematika saldo pagu MAK (`sisa_pagu_mak`), baris `alokasi_mak`, dan `estimasi_total_pagu` secara atomik dengan row locking.
 */

namespace App\Services\Verifikasi;

use App\Models\AlokasiMAK;
use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use DomainException;

/**
 * Layanan Sinkronisasi Saldo & Alokasi Pos Anggaran MAK (SyncAlokasiMakService)
 *
 * Menyediakan satu sumber kebenaran untuk seluruh operasi penambahan, pengurangan, perpindahan rekening,
 * pengembalian efisiensi, serta pelepasan saldo pos anggaran MAK di seluruh siklus pengadaan agar
 * invarian `pagu_anggaran - sisa_pagu_mak` selalu selaras dengan alokasi aktif tanpa kebocoran saldo.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Hasil ringkasan mutasi saldo MAK atau nominal yang dikembalikan.
 *
 * Contoh pemanggilan:
 * `app(SyncAlokasiMakService::class)->allocateForPermohonan($permohonan, $kodeMak, $nominal, $user->id_user);`
 */
class SyncAlokasiMakService
{
    /**
     * Toleransi pembulatan terkecil (setengah sen) untuk mengabaikan selisih floating-point nol.
     */
    private const EPSILON = 0.005;

    /**
     * Menetapkan atau mengubah pos anggaran MAK suatu permohonan secara atomik sekaligus menyelaraskan `estimasi_total_pagu`.
     *
     * Harus dipanggil di dalam `DB::transaction()` agar penguncian baris (`lockForUpdate`) mencegah race condition
     * dan kegagalan kecukupan pagu tidak merusak alokasi rekening lama.
     *
     * @param  PermohonanPengadaan  $permohonan  Entitas permohonan yang dialokasikan.
     * @param  string  $kodeMakBaru  Kode pos anggaran MAK tujuan.
     * @param  float  $nominalBaru  Nominal alokasi baru (minimal > 0).
     * @param  int  $actorId  ID pengguna pelaksana untuk pencatatan AuditLog.
     * @param  string  $aksiAudit  Kode aksi audit pada entitas `anggaran_mak`.
     * @return array{mak: AnggaranMAK, nominal_lama: float, nominal_baru: float, selisih: float} Ringkasan mutasi alokasi MAK.
     *
     * @throws DomainException Apabila rekening tujuan terkunci atau sisa pagu tidak mencukupi.
     *
     * Contoh pemanggilan:
     * `$hasil = $syncMak->allocateForPermohonan($permohonan, 'MAK-01', 150000000, $user->id_user);`
     */
    public function allocateForPermohonan(
        PermohonanPengadaan $permohonan,
        string $kodeMakBaru,
        float $nominalBaru,
        int $actorId,
        string $aksiAudit = 'ALOKASI_MAK_PERMOHONAN'
    ): array {
        $nominalBaru = round($nominalBaru, 2);

        $existingAlokasiList = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
            ->lockForUpdate()
            ->get();

        $kodeMakTerkait = $existingAlokasiList
            ->pluck('kode_mak')
            ->push($kodeMakBaru)
            ->filter()
            ->unique()
            ->sort()
            ->values()
            ->all();

        // mengunci seluruh rekening MAK yang terlibat dalam urutan kode menaik untuk mencegah deadlock saat perpindahan pos anggaran.
        $lockedMaks = AnggaranMAK::whereIn('kode_mak', $kodeMakTerkait)
            ->orderBy('kode_mak')
            ->lockForUpdate()
            ->get()
            ->keyBy('kode_mak');

        /** @var AnggaranMAK|null $makBaru */
        $makBaru = $lockedMaks->get($kodeMakBaru);
        if (! $makBaru) {
            throw new DomainException("Pos anggaran {$kodeMakBaru} tidak ditemukan.");
        }

        // memeriksa status kunci rekening sebelum memutasi alokasi lama agar kegagalan validasi tidak meninggalkan kondisi parsial.
        if ($makBaru->is_locked) {
            throw new DomainException("Pos anggaran {$makBaru->kode_mak} sedang terkunci dan tidak dapat dialokasikan.");
        }

        $alokasiPadaMakBaru = round(
            (float) $existingAlokasiList
                ->where('kode_mak', $kodeMakBaru)
                ->sum(fn (AlokasiMAK $row): float => (float) $row->nominal_alokasi),
            2
        );

        $netDeduction = round($nominalBaru - $alokasiPadaMakBaru, 2);
        $sisaMakBaru = round((float) $makBaru->sisa_pagu_mak, 2);

        // memvalidasi kecukupan sisa pagu sebelum melepas alokasi MAK lama supaya penolakan tidak pernah menghapus alokasi sebelumnya.
        if ($netDeduction > $sisaMakBaru) {
            $saldoTersedia = round($sisaMakBaru + $alokasiPadaMakBaru, 2);
            throw new DomainException(
                'Nominal alokasi melebihi sisa pos anggaran yang tersedia (tersisa Rp '.number_format($saldoTersedia, 0, ',', '.').').'
            );
        }

        // memulihkan penuh saldo pos anggaran lama apabila usulan berpindah ke kode MAK berbeda.
        $alokasiLamaTotal = round(
            (float) $existingAlokasiList->sum(fn (AlokasiMAK $row): float => (float) $row->nominal_alokasi),
            2
        );

        foreach ($existingAlokasiList as $alokasiLama) {
            if ($alokasiLama->kode_mak === $kodeMakBaru) {
                continue;
            }

            $nominalPulih = round((float) $alokasiLama->nominal_alokasi, 2);
            /** @var AnggaranMAK|null $oldMak */
            $oldMak = $lockedMaks->get($alokasiLama->kode_mak);
            if ($oldMak && $nominalPulih >= self::EPSILON) {
                $sisaSebelum = (string) $oldMak->sisa_pagu_mak;
                $oldMak->sisa_pagu_mak = round((float) $oldMak->sisa_pagu_mak + $nominalPulih, 2);
                $oldMak->save();

                AuditLog::catat(
                    $actorId,
                    'PULIHKAN_MAK_PINDAH_REKENING',
                    'anggaran_mak',
                    $oldMak->kode_mak,
                    $sisaSebelum,
                    (string) $oldMak->sisa_pagu_mak,
                    'Pengembalian alokasi Rp '.number_format($nominalPulih, 0, ',', '.')." dari usulan {$permohonan->nomor_surat} karena dialihkan ke {$kodeMakBaru}."
                );
            }

            $alokasiLama->delete();
        }

        // merapikan potensi baris duplikat pada kode MAK tujuan lalu menyimpan tepat satu baris alokasi kanonik.
        $alokasiTujuanRows = $existingAlokasiList->where('kode_mak', $kodeMakBaru)->values();
        if ($alokasiTujuanRows->count() > 1) {
            foreach ($alokasiTujuanRows->slice(1) as $duplikat) {
                $duplikat->delete();
            }
        }

        $barisTujuan = $alokasiTujuanRows->first();
        if ($barisTujuan) {
            $barisTujuan->nominal_alokasi = $nominalBaru;
            $barisTujuan->save();
        } else {
            AlokasiMAK::create([
                'nomor_surat' => $permohonan->nomor_surat,
                'kode_mak' => $kodeMakBaru,
                'nominal_alokasi' => $nominalBaru,
                'tanggal_alokasi' => now(),
            ]);
        }

        if (abs($netDeduction) >= self::EPSILON) {
            $sisaSebelum = (string) $makBaru->sisa_pagu_mak;
            $makBaru->sisa_pagu_mak = round($sisaMakBaru - $netDeduction, 2);
            $makBaru->save();

            AuditLog::catat(
                $actorId,
                $aksiAudit,
                'anggaran_mak',
                $makBaru->kode_mak,
                $sisaSebelum,
                (string) $makBaru->sisa_pagu_mak,
                'Penetapan alokasi MAK usulan '.$permohonan->nomor_surat.' sebesar Rp '.number_format($nominalBaru, 0, ',', '.').'.'
            );
        }

        // menyelaraskan estimasi_total_pagu permohonan dengan nominal alokasi MAK dan membersihkan cache relasi alokasi agar accessor kode_mak langsung akurat.
        $permohonan->estimasi_total_pagu = $nominalBaru;
        $permohonan->unsetRelation('alokasiMak');
        $permohonan->unsetRelation('anggaranMak');

        return [
            'mak' => $makBaru,
            'nominal_lama' => $alokasiLamaTotal,
            'nominal_baru' => $nominalBaru,
            'selisih' => round($nominalBaru - $alokasiLamaTotal, 2),
        ];
    }

    /**
     * Menyesuaikan alokasi MAK yang sudah terikat pada suatu permohonan terhadap nominal baru (Revisi, HPS Paket, Efisiensi Kontrak/Belanja Langsung).
     *
     * Menghitung selisih berdasarkan `alokasi_mak.nominal_alokasi` aktual (bukan `estimasi_total_pagu` yang bisa tertinggal),
     * dan tetap mendukung fixture uji sintetis yang tidak memiliki baris `alokasi_mak`.
     *
     * @param  PermohonanPengadaan  $permohonan  Permohonan pemilik pos anggaran MAK.
     * @param  float  $nominalBaru  Nominal target baru yang akan mengikat pos anggaran.
     * @param  int  $actorId  ID pengguna pelaksana untuk pencatatan AuditLog.
     * @param  string  $aksiAudit  Kode aksi audit pada entitas `anggaran_mak`.
     * @param  string  $keterangan  Uraian singkat alasan perubahan saldo MAK.
     * @param  bool  $blockIncreaseIfLocked  True untuk menolak kenaikan nominal apabila rekening MAK sedang terkunci.
     * @param  string|null  $targetNomorSurat  Nomor surat baru apabila alokasi dipindahkan ke surat revisi baru.
     * @return array{baseline: float, selisih: float, kode_mak: string|null, has_alokasi: bool} Ringkasan selisih yang diterapkan.
     *
     * @throws DomainException Apabila kenaikan nominal melampaui sisa pagu MAK atau MAK dalam kondisi terkunci.
     *
     * Contoh pemanggilan:
     * `$delta = $syncMak->adjustExistingAllocation($permohonan, $hps, $user->id_user, 'PENYESUAIAN_HPS_PAKET', 'Sinkronisasi HPS paket');`
     */
    public function adjustExistingAllocation(
        PermohonanPengadaan $permohonan,
        float $nominalBaru,
        int $actorId,
        string $aksiAudit,
        string $keterangan,
        bool $blockIncreaseIfLocked = true,
        ?string $targetNomorSurat = null
    ): array {
        $nominalBaru = round($nominalBaru, 2);

        $alokasiRows = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $kodeMak = $alokasiRows->first()?->kode_mak;

        if (empty($kodeMak)) {
            $baseline = round((float) ($permohonan->estimasi_total_pagu ?? 0), 2);
            if ($targetNomorSurat === null || $targetNomorSurat === $permohonan->nomor_surat) {
                $permohonan->estimasi_total_pagu = $nominalBaru;
            }

            return [
                'baseline' => $baseline,
                'selisih' => round($nominalBaru - $baseline, 2),
                'kode_mak' => null,
                'has_alokasi' => false,
            ];
        }

        $alokasiRows = $alokasiRows->where('kode_mak', $kodeMak)->values();

        $mak = AnggaranMAK::where('kode_mak', $kodeMak)->lockForUpdate()->first();
        if (! $mak) {
            $baseline = round((float) ($permohonan->estimasi_total_pagu ?? 0), 2);
            if ($targetNomorSurat === null || $targetNomorSurat === $permohonan->nomor_surat) {
                $permohonan->estimasi_total_pagu = $nominalBaru;
            }

            return [
                'baseline' => $baseline,
                'selisih' => round($nominalBaru - $baseline, 2),
                'kode_mak' => $kodeMak,
                'has_alokasi' => false,
            ];
        }

        $hasAlokasi = $alokasiRows->isNotEmpty();
        // memakai nominal aktual pada alokasi_mak sebagai patokan selisih supaya divergensi historis tidak membocorkan saldo MAK.
        $baseline = $hasAlokasi
            ? round((float) $alokasiRows->sum(fn (AlokasiMAK $row): float => (float) $row->nominal_alokasi), 2)
            : round((float) ($permohonan->estimasi_total_pagu ?? 0), 2);

        $selisih = round($nominalBaru - $baseline, 2);
        $sisaSebelumFloat = round((float) $mak->sisa_pagu_mak, 2);

        if ($selisih >= self::EPSILON) {
            if ($blockIncreaseIfLocked && $mak->is_locked) {
                throw new DomainException(
                    "Pos anggaran {$mak->kode_mak} sedang terkunci sehingga tidak dapat menambah alokasi anggaran."
                );
            }

            if ($sisaSebelumFloat < $selisih) {
                throw new DomainException(
                    "Penyesuaian anggaran melebihi sisa pagu pos anggaran {$mak->kode_mak} yang tersedia (tersisa Rp ".number_format($sisaSebelumFloat, 0, ',', '.').').'
                );
            }

            $sisaSebelum = (string) $mak->sisa_pagu_mak;
            $mak->sisa_pagu_mak = round($sisaSebelumFloat - $selisih, 2);
            $mak->save();

            AuditLog::catat(
                $actorId,
                $aksiAudit,
                'anggaran_mak',
                $mak->kode_mak,
                $sisaSebelum,
                (string) $mak->sisa_pagu_mak,
                $keterangan.' (+Rp '.number_format($selisih, 0, ',', '.').' dari '.$permohonan->nomor_surat.').'
            );
        } elseif ($selisih <= -self::EPSILON) {
            $pengembalian = round(abs($selisih), 2);
            $sisaSebelum = (string) $mak->sisa_pagu_mak;
            $mak->sisa_pagu_mak = round($sisaSebelumFloat + $pengembalian, 2);
            $mak->save();

            AuditLog::catat(
                $actorId,
                $aksiAudit,
                'anggaran_mak',
                $mak->kode_mak,
                $sisaSebelum,
                (string) $mak->sisa_pagu_mak,
                $keterangan.' (kembalikan Rp '.number_format($pengembalian, 0, ',', '.').' dari '.$permohonan->nomor_surat.').'
            );
        }

        if ($hasAlokasi) {
            if ($targetNomorSurat !== null && $targetNomorSurat !== $permohonan->nomor_surat) {
                foreach ($alokasiRows as $row) {
                    $row->delete();
                }
                AlokasiMAK::create([
                    'nomor_surat' => $targetNomorSurat,
                    'kode_mak' => $kodeMak,
                    'nominal_alokasi' => $nominalBaru,
                    'tanggal_alokasi' => now(),
                ]);
            } else {
                $primary = $alokasiRows->first();
                foreach ($alokasiRows->slice(1) as $duplikat) {
                    $duplikat->delete();
                }
                $primary->nominal_alokasi = $nominalBaru;
                $primary->save();
            }
        }

        if ($targetNomorSurat === null || $targetNomorSurat === $permohonan->nomor_surat) {
            $permohonan->estimasi_total_pagu = $nominalBaru;
        }

        return [
            'baseline' => $baseline,
            'selisih' => $selisih,
            'kode_mak' => $kodeMak,
            'has_alokasi' => $hasAlokasi,
        ];
    }

    /**
     * Mengembalikan selisih efisiensi pencairan SP2D (ketika `nominal_cair < nominal_pengajuan`) ke `sisa_pagu_mak`.
     *
     * Mengurangi `alokasi_mak` dan `permohonan.estimasi_total_pagu` sebesar nominal yang sama agar pagu teralokasi
     * mencerminkan realisasi bersih pasca-transfer tanpa mengubah plafon legal `kontrak_spk.nilai_kontrak` untuk termin berikutnya.
     *
     * @param  PermohonanPengadaan  $permohonan  Permohonan sumber pos anggaran.
     * @param  float  $nominalEfisiensi  Selisih positif (`nominal_pengajuan - nominal_cair`).
     * @param  int  $actorId  ID petugas Keuangan pelaksana SP2D.
     * @param  string  $aksiAudit  Kode aksi audit pada entitas `anggaran_mak`.
     * @param  string  $keterangan  Catatan konteks transaksi SP2D.
     * @return float Nominal efisiensi yang benar-benar dikembalikan ke MAK.
     *
     * Contoh pemanggilan:
     * `$dikembalikan = $syncMak->refundEfisiensiNominal($permohonan, 5000000, $user->id_user, 'EFISIENSI_PENCAIRAN_SP2D', 'Selisih SP2D');`
     */
    public function refundEfisiensiNominal(
        PermohonanPengadaan $permohonan,
        float $nominalEfisiensi,
        int $actorId,
        string $aksiAudit,
        string $keterangan
    ): float {
        $nominalEfisiensi = round($nominalEfisiensi, 2);
        if ($nominalEfisiensi < self::EPSILON) {
            return 0.0;
        }

        $alokasiRows = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
            ->orderBy('id')
            ->lockForUpdate()
            ->get();

        $kodeMak = $alokasiRows->first()?->kode_mak;
        if (empty($kodeMak)) {
            return 0.0;
        }

        $alokasiRows = $alokasiRows->where('kode_mak', $kodeMak)->values();
        $mak = AnggaranMAK::where('kode_mak', $kodeMak)->lockForUpdate()->first();
        if (! $mak) {
            return 0.0;
        }

        $hasAlokasi = $alokasiRows->isNotEmpty();
        $alokasiSaatIni = $hasAlokasi
            ? round((float) $alokasiRows->sum(fn (AlokasiMAK $row): float => (float) $row->nominal_alokasi), 2)
            : round((float) ($permohonan->estimasi_total_pagu ?? 0), 2);

        // membatasi nominal pengembalian maksimal sebesar saldo alokasi aktif agar alokasi tidak pernah jatuh ke negatif.
        $dikembalikan = min($nominalEfisiensi, max(0.0, $alokasiSaatIni));
        if ($dikembalikan < self::EPSILON) {
            return 0.0;
        }

        $sisaSebelum = (string) $mak->sisa_pagu_mak;
        $mak->sisa_pagu_mak = round((float) $mak->sisa_pagu_mak + $dikembalikan, 2);
        $mak->save();

        if ($hasAlokasi) {
            $primary = $alokasiRows->first();
            foreach ($alokasiRows->slice(1) as $duplikat) {
                $duplikat->delete();
            }
            $primary->nominal_alokasi = max(0.0, round($alokasiSaatIni - $dikembalikan, 2));
            $primary->save();
        }

        $permohonan->estimasi_total_pagu = max(0.0, round((float) $permohonan->estimasi_total_pagu - $dikembalikan, 2));
        $permohonan->save();

        AuditLog::catat(
            $actorId,
            $aksiAudit,
            'anggaran_mak',
            $mak->kode_mak,
            $sisaSebelum,
            (string) $mak->sisa_pagu_mak,
            $keterangan.' (kembalikan Rp '.number_format($dikembalikan, 0, ',', '.').' dari '.$permohonan->nomor_surat.').'
        );

        return $dikembalikan;
    }

    /**
     * Melepaskan seluruh baris `alokasi_mak` suatu permohonan dan mengembalikan porsi yang belum dicairkan ke `sisa_pagu_mak`.
     *
     * Digunakan oleh penahanan anggaran (`holdBudget`), pemecahan MAK (`SplitPermohonanMakService`), serta
     * penghapusan permohonan (`CascadeDeletePermohonan`) dengan dukungan pengurangan porsi yang sudah cair SP2D.
     *
     * @param  PermohonanPengadaan  $permohonan  Permohonan yang dilepaskan alokasinya.
     * @param  int  $actorId  ID pengguna pelaksana untuk pencatatan AuditLog.
     * @param  string  $aksiAudit  Kode aksi audit pada entitas `anggaran_mak`.
     * @param  string  $keterangan  Alasan pelepasan alokasi MAK.
     * @param  float  $nonRefundableAmount  Nominal yang sudah cair SP2D dan tidak boleh dikembalikan ke MAK.
     * @return float Total nominal saldo MAK yang dipulihkan.
     *
     * Contoh pemanggilan:
     * `$pulih = $syncMak->releaseAllForPermohonan($permohonan, $userId, 'PULIHKAN_MAK_TAHAN', 'Anggaran ditahan');`
     */
    public function releaseAllForPermohonan(
        PermohonanPengadaan $permohonan,
        int $actorId,
        string $aksiAudit,
        string $keterangan,
        float $nonRefundableAmount = 0.0
    ): float {
        $alokasiList = AlokasiMAK::where('nomor_surat', $permohonan->nomor_surat)
            ->orderBy('kode_mak')
            ->lockForUpdate()
            ->get();

        if ($alokasiList->isEmpty()) {
            return 0.0;
        }

        $kodeMakList = $alokasiList->pluck('kode_mak')->filter()->unique()->sort()->values()->all();
        $lockedMaks = AnggaranMAK::whereIn('kode_mak', $kodeMakList)
            ->orderBy('kode_mak')
            ->lockForUpdate()
            ->get()
            ->keyBy('kode_mak');

        $sisaTidakDikembalikan = max(0.0, round($nonRefundableAmount, 2));
        $totalDipulihkan = 0.0;

        foreach ($alokasiList as $alokasi) {
            $nominalAlokasi = round((float) $alokasi->nominal_alokasi, 2);
            $terpakaiSp2d = min($nominalAlokasi, $sisaTidakDikembalikan);
            $sisaTidakDikembalikan = round($sisaTidakDikembalikan - $terpakaiSp2d, 2);
            $nominalPulih = round($nominalAlokasi - $terpakaiSp2d, 2);

            /** @var AnggaranMAK|null $mak */
            $mak = $lockedMaks->get($alokasi->kode_mak);
            if ($mak && $nominalPulih >= self::EPSILON) {
                $sisaSebelum = (string) $mak->sisa_pagu_mak;
                $mak->sisa_pagu_mak = round((float) $mak->sisa_pagu_mak + $nominalPulih, 2);
                $mak->save();

                AuditLog::catat(
                    $actorId,
                    $aksiAudit,
                    'anggaran_mak',
                    $mak->kode_mak,
                    $sisaSebelum,
                    (string) $mak->sisa_pagu_mak,
                    $keterangan.' (kembalikan Rp '.number_format($nominalPulih, 0, ',', '.').' dari '.$permohonan->nomor_surat.').'
                );

                $totalDipulihkan = round($totalDipulihkan + $nominalPulih, 2);
            }

            $alokasi->delete();
        }

        $permohonan->unsetRelation('alokasiMak');
        $permohonan->unsetRelation('anggaranMak');

        return $totalDipulihkan;
    }
}
