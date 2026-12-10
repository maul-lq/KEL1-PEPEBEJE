<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Trait accessor turunan 1NF/3NF pada model PermohonanPengadaan agar pembacaan kode_unit, kode_mak, dokumen_lampiran, dan memo Perencanaan tetap utuh tanpa kolom redundan.
 */

namespace App\Models\Concerns;

use App\Models\PermohonanDokumen;
use App\Models\VerifikasiParalel;

/**
 * Trait Accessor & Sinkronisasi Atribut Ternormalisasi (PermohonanNormalizedAccessors)
 *
 * Menyediakan akses baca transparan terhadap `kode_unit` (via `users`), `kode_mak` (via `alokasi_mak`),
 * `dokumen_lampiran` (via `permohonan_dokumen`), serta metadata memo Perencanaan (via `verifikasi_paralel`)
 * sehingga seluruh tampilan Blade, laporan, dan layanan tidak perlu menduplikasi kueri atau mengubah tampilan.
 *
 * Parameter konstruktor: Tidak ada (trait).
 * Nilai kembali         : Nilai turunan relasional untuk masing-masing accessor.
 *
 * Contoh pemanggilan:
 * `use PermohonanNormalizedAccessors;` pada class `PermohonanPengadaan`.
 */
trait PermohonanNormalizedAccessors
{
    /**
     * Menurunkan `kode_unit` pengusul melalui relasi akun `user` agar seluruh tampilan dan laporan tetap seragam tanpa kolom redundan.
     *
     * @return string|null Kode unit pengusul atau null bila relasi akun tidak ditemukan.
     *
     * Contoh pemanggilan:
     * `$kodeUnit = $permohonan->kode_unit;`
     */
    public function getKodeUnitAttribute(): ?string
    {
        if ($this->relationLoaded('user')) {
            return $this->getRelation('user')?->kode_unit;
        }

        if ($this->relationLoaded('unit')) {
            return $this->getRelation('unit')?->kode_unit;
        }

        if (empty($this->id_user)) {
            return null;
        }

        return $this->user?->kode_unit;
    }

    /**
     * Menurunkan `kode_mak` aktif dari baris `alokasi_mak` agar seluruh tampilan dan layanan tetap membaca satu sumber kebenaran MAK.
     *
     * @return string|null Kode MAK yang teralokasi atau null bila belum ada alokasi MAK.
     *
     * Contoh pemanggilan:
     * `$kodeMak = $permohonan->kode_mak;`
     */
    public function getKodeMakAttribute(): ?string
    {
        if ($this->relationLoaded('alokasiMak')) {
            return $this->getRelation('alokasiMak')->first()?->kode_mak;
        }

        if ($this->relationLoaded('anggaranMak')) {
            return $this->getRelation('anggaranMak')?->kode_mak;
        }

        if (empty($this->nomor_surat)) {
            return null;
        }

        return $this->alokasiMak()->orderBy('id')->value('kode_mak');
    }

    /**
     * Mengembalikan daftar metadata lampiran dari tabel 1NF `permohonan_dokumen` agar konsumen yang membaca `$permohonan->dokumen_lampiran` tetap kompatibel.
     *
     * @return array<int, array{path: string, original_name: string, mime: string|null, size: int|null}> Daftar metadata berkas lampiran.
     *
     * Contoh pemanggilan:
     * `$items = $permohonan->dokumen_lampiran;`
     */
    public function getDokumenLampiranAttribute(): array
    {
        if (empty($this->nomor_surat)) {
            return [];
        }

        $docs = $this->relationLoaded('dokumen')
            ? $this->getRelation('dokumen')
            : $this->dokumen()->get();

        return $docs->map(fn (PermohonanDokumen $doc): array => $doc->toMetadataArray())->values()->all();
    }

    /**
     * Mengambil nomor memo ketersediaan MAK dari baris `verifikasi_paralel` peran Perencanaan (sumber tunggal memo).
     *
     * @return string|null Nomor memo ketersediaan anggaran atau null bila belum diterbitkan.
     *
     * Contoh pemanggilan:
     * `$nomorMemo = $permohonan->nomor_memo_ketersediaan_mak;`
     */
    public function getNomorMemoKetersediaanMakAttribute(): ?string
    {
        return $this->resolveVerifikasiPerencanaan()?->nomor_memo;
    }

    /**
     * Mengambil path berkas memo ketersediaan MAK dari baris `verifikasi_paralel` peran Perencanaan.
     *
     * @return string|null Path berkas memo di disk public atau null bila tidak ada.
     *
     * Contoh pemanggilan:
     * `$fileMemo = $permohonan->file_memo_ketersediaan_mak;`
     */
    public function getFileMemoKetersediaanMakAttribute(): ?string
    {
        return $this->resolveVerifikasiPerencanaan()?->file_memo;
    }

    /**
     * Mengambil catatan memo ketersediaan MAK dari baris `verifikasi_paralel` peran Perencanaan.
     *
     * @return string|null Catatan ketersediaan anggaran atau null bila belum tersedia.
     *
     * Contoh pemanggilan:
     * `$catatan = $permohonan->catatan_memo_ketersediaan_mak;`
     */
    public function getCatatanMemoKetersediaanMakAttribute(): ?string
    {
        return $this->resolveVerifikasiPerencanaan()?->catatan_alasan;
    }

    /**
     * Menyinkronkan daftar berkas lampiran atomik pada tabel `permohonan_dokumen` untuk surat ini.
     *
     * @param  array<int, array{path: string, original_name?: string|null, mime?: string|null, size?: int|null}|string>  $items  Daftar metadata berkas hasil unggahan atau salinan induk.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$permohonan->syncDokumenLampiran($dokumenList);`
     */
    public function syncDokumenLampiran(array $items): void
    {
        $this->dokumen()->delete();

        $urutan = 1;
        foreach ($items as $doc) {
            $path = is_string($doc) ? $doc : ($doc['path'] ?? null);
            if (empty($path) || ! is_string($path)) {
                continue;
            }

            $originalName = is_array($doc)
                ? (string) ($doc['original_name'] ?? $doc['name'] ?? basename($path))
                : basename($path);
            $rawSize = is_array($doc) ? ($doc['size_bytes'] ?? $doc['size'] ?? null) : null;
            $fileSize = is_numeric($rawSize) ? (int) $rawSize : null;

            $this->dokumen()->create([
                'file_path' => $path,
                'original_name' => $originalName,
                'mime_type' => is_array($doc) ? ($doc['mime'] ?? $doc['type'] ?? null) : null,
                'file_size' => $fileSize,
                'urutan' => $urutan++,
            ]);
        }

        $this->unsetRelation('dokumen');
    }

    /**
     * Mengambil baris verifikasi paralel milik Bagian Perencanaan tanpa memicu kueri tambahan jika relasi sudah eager-loaded.
     *
     * @return VerifikasiParalel|null Baris verifikasi Perencanaan atau null bila belum ada.
     */
    private function resolveVerifikasiPerencanaan(): ?VerifikasiParalel
    {
        if (empty($this->nomor_surat)) {
            return null;
        }

        if ($this->relationLoaded('verifikasiParalel')) {
            return $this->getRelation('verifikasiParalel')
                ->firstWhere('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN);
        }

        return $this->verifikasiParalel()
            ->where('role_verifikator', VerifikasiParalel::ROLE_PERENCANAAN)
            ->first();
    }
}
