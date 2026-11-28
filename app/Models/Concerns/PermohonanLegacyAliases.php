<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait accessor dan mutator alias lama pada model PermohonanPengadaan untuk menjaga
 *             kompatibilitas formulir, seeder, dan pengujian dengan penamaan kolom terdahulu.
 */

namespace App\Models\Concerns;

use App\Models\Unit;

/**
 * Menyediakan pemetaan atribut alias historis ke kolom kanonik tabel `permohonan_pengadaan`.
 *
 * Tujuan: memisahkan accessor/mutator kompatibilitas dari logika siklus hidup utama model
 * `PermohonanPengadaan` supaya definisi skema dan relasi model tetap ringkas dibaca.
 *
 * Contoh pemanggilan:
 * `use PermohonanLegacyAliases;` pada class `PermohonanPengadaan`.
 */
trait PermohonanLegacyAliases
{
    /**
     * menyediakan accessor `status` sebagai alias dari kolom `status_permohonan`.
     *
     * @return string|null mengembalikan status permohonan saat ini atau null.
     *
     * Contoh pemanggilan:
     * `$status = $permohonan->status;`
     */
    public function getStatusAttribute(): ?string
    {
        return $this->attributes['status_permohonan'] ?? null;
    }

    /**
     * menyelaraskan assignment atribut `status` ke kolom basis data `status_permohonan`.
     *
     * @param  string|null  $value  menerima kode status permohonan baru.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->status = PermohonanPengadaan::STATUS_DISETUJUI;`
     */
    public function setStatusAttribute(?string $value): void
    {
        $this->attributes['status_permohonan'] = $value;
    }

    /**
     * menyediakan accessor `perihal` sebagai alias dari kolom `judul_pengadaan`.
     *
     * @return string|null mengembalikan judul pengadaan atau null.
     *
     * Contoh pemanggilan:
     * `$judul = $permohonan->perihal;`
     */
    public function getPerihalAttribute(): ?string
    {
        return $this->attributes['judul_pengadaan'] ?? null;
    }

    /**
     * menyelaraskan penulisan `perihal` ke `judul_pengadaan` sekaligus mengisi fallback `tujuan_pengadaan_ringkas` bila masih kosong.
     *
     * @param  string|null  $value  menerima teks perihal/judul pengadaan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->perihal = 'Pengadaan Server Lab Jaringan';`
     */
    public function setPerihalAttribute(?string $value): void
    {
        $this->attributes['judul_pengadaan'] = $value;
        if (empty($this->attributes['tujuan_pengadaan_ringkas'])) {
            $this->attributes['tujuan_pengadaan_ringkas'] = $value;
        }
    }

    /**
     * menyediakan accessor `file_surat_permohonan` yang membaca kolom `file_permohonan`.
     *
     * @return string|null mengembalikan path berkas surat permohonan di storage atau null.
     *
     * Contoh pemanggilan:
     * `$path = $permohonan->file_surat_permohonan;`
     */
    public function getFileSuratPermohonanAttribute(): ?string
    {
        return $this->attributes['file_permohonan'] ?? null;
    }

    /**
     * menyelaraskan penulisan `file_surat_permohonan` ke kolom basis data `file_permohonan`.
     *
     * @param  string|null  $value  menerima path relatif berkas surat usulan pada disk public.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->file_surat_permohonan = 'permohonan/surat-001.pdf';`
     */
    public function setFileSuratPermohonanAttribute(?string $value): void
    {
        $this->attributes['file_permohonan'] = $value;
    }

    /**
     * menyediakan mutator alias `asal_unit` untuk memastikan kolom `kode_unit` selalu terisi unit valid.
     *
     * @param  string|null  $value  menerima nama asal unit dari input lama jika `kode_unit` belum ditentukan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->asal_unit = 'Jurusan Teknik Informatika dan Komputer';`
     */
    public function setAsalUnitAttribute(?string $value): void
    {
        if (empty($this->attributes['kode_unit'])) {
            $unit = Unit::firstOrCreate(
                ['kode_unit' => 'TIK'],
                ['nama_unit' => $value ?? 'Jurusan Teknik Informatika dan Komputer', 'jenis_unit' => 'jurusan']
            );
            $this->attributes['kode_unit'] = $unit->kode_unit;
        }
    }

    /**
     * memetakan alias `tujuan_ringkas` ke kolom `tujuan_pengadaan_ringkas` bila kolom utamanya masih kosong.
     *
     * @param  string|null  $value  menerima ringkasan tujuan pengadaan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->tujuan_ringkas = 'Pembaruan perangkat laboratorium';`
     */
    public function setTujuanRingkasAttribute(?string $value): void
    {
        if (empty($this->attributes['tujuan_pengadaan_ringkas'])) {
            $this->attributes['tujuan_pengadaan_ringkas'] = $value;
        }
    }

    /**
     * memetakan alias `file_pdf_srikandi` ke kolom `file_permohonan` untuk menjaga kompatibilitas form/tes terdahulu.
     *
     * @param  string|null  $value  menerima path file PDF Srikandi.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->file_pdf_srikandi = 'permohonan/srikandi.pdf';`
     */
    public function setFilePdfSrikandiAttribute(?string $value): void
    {
        if (empty($this->attributes['file_permohonan'])) {
            $this->attributes['file_permohonan'] = $value;
        }
    }

    /**
     * menyediakan accessor `anggaran_diajukan` sebagai alias numerik dari kolom `estimasi_total_pagu`.
     *
     * @return mixed mengembalikan nilai estimasi pagu atau 0 jika belum terisi.
     *
     * Contoh pemanggilan:
     * `$pagu = $permohonan->anggaran_diajukan;`
     */
    public function getAnggaranDiajukanAttribute(): mixed
    {
        return $this->attributes['estimasi_total_pagu'] ?? 0;
    }

    /**
     * menyelaraskan penulisan `anggaran_diajukan` langsung ke kolom `estimasi_total_pagu`.
     *
     * @param  mixed  $value  menerima nominal pagu usulan.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->anggaran_diajukan = 45000000;`
     */
    public function setAnggaranDiajukanAttribute(mixed $value): void
    {
        $this->attributes['estimasi_total_pagu'] = $value;
    }
}
