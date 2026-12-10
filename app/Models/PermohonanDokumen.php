<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Memodelkan baris atomik lampiran dokumen permohonan pengadaan pada tabel `permohonan_dokumen` sebagai realisasi 1NF.
 */

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Lampiran Dokumen Permohonan Pengadaan (PermohonanDokumen)
 *
 * Menyimpan setiap berkas lampiran surat permohonan (maksimal 5 berkas per usulan) secara atomik
 * dengan metadata nama asli, tipe MIME, ukuran berkas, dan urutan tampilan.
 *
 * Parameter konstruktor: `$attributes` (opsional, diwarisi dari Eloquent Model).
 * Nilai kembali         : Instance model Eloquent yang terhubung ke tabel `permohonan_dokumen`.
 *
 * Contoh pemanggilan:
 * `$dokumen = $permohonan->dokumen()->orderBy('urutan')->get();`
 */
class PermohonanDokumen extends Model
{
    use HasFactory;

    /**
     * Nama tabel database.
     *
     * @var string
     */
    protected $table = 'permohonan_dokumen';

    /**
     * Primary key tabel.
     *
     * @var string
     */
    protected $primaryKey = 'id_dokumen';

    /**
     * Daftar kolom yang dapat diisi melalui mass assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nomor_surat',
        'file_path',
        'original_name',
        'mime_type',
        'file_size',
        'urutan',
    ];

    /**
     * Mengonversi ukuran berkas dan nomor urut ke integer.
     *
     * @return array<string, string> Peta casting tipe data atribut.
     *
     * Contoh pemanggilan:
     * `// Dipanggil otomatis oleh Eloquent saat membaca $doc->file_size atau $doc->urutan.`
     */
    protected function casts(): array
    {
        return [
            'file_size' => 'integer',
            'urutan' => 'integer',
        ];
    }

    /**
     * Menghubungkan baris dokumen lampiran ke surat permohonan pemiliknya.
     *
     * @return BelongsTo Relasi BelongsTo ke model `PermohonanPengadaan`.
     *
     * Contoh pemanggilan:
     * `$permohonan = $dokumen->permohonan;`
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanPengadaan::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * Mengonversi baris relasional menjadi struktur metadata standar yang dikonsumsi helper pratinjau UI.
     *
     * @return array{name: string, original_name: string, path: string, mime: string|null, size: string, size_bytes: int|null} Struktur metadata berkas lampiran.
     *
     * Contoh pemanggilan:
     * `$meta = $dokumen->toMetadataArray();`
     */
    public function toMetadataArray(): array
    {
        $sizeFormatted = 'Berkas';
        if ($this->file_size !== null) {
            $sizeFormatted = ($this->file_size > 1048576)
                ? number_format($this->file_size / 1048576, 1).' MB'
                : number_format($this->file_size / 1024, 0).' KB';
        }

        return [
            'name' => $this->original_name,
            'original_name' => $this->original_name,
            'path' => $this->file_path,
            'mime' => $this->mime_type,
            'size' => $sizeFormatted,
            'size_bytes' => $this->file_size,
        ];
    }
}
