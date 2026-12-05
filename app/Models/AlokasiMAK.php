<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis model AlokasiMAK ini untuk merekam keterkaitan nominal alokasi dana dari rekening MAK ke setiap surat permohonan pengadaan.
 */

namespace App\Models;

use Exception;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Alokasi Mata Anggaran Kegiatan (AlokasiMAK)
 *
 * menggunakan model ini untuk melacak pecahan atau alokasi nominal anggaran dari tabel `anggaran_mak`
 * ke surat usulan di `permohonan_pengadaan` sehingga sinkronisasi pengurangan dan pengembalian sisa pagu tetap akurat.
 *
 * Parameter konstruktor: `$attributes` (opsional, diwarisi dari Eloquent Model).
 * Nilai kembali         : Instance model Eloquent yang terhubung ke tabel `alokasi_mak`.
 *
 * Contoh pemanggilan:
 * `AlokasiMAK::create(['nomor_surat' => $no, 'kode_mak' => $mak, 'nominal_alokasi' => 15000000, 'tanggal_alokasi' => now()]);`
 */
class AlokasiMAK extends Model
{
    use HasFactory;

    /**
     * Nama tabel database yang dihubungkan dengan model ini.
     *
     * @var string
     */
    protected $table = 'alokasi_mak';

    /**
     * Daftar kolom tabel yang diizinkan untuk diisi secara massal (mass assignment).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nomor_surat',
        'kode_mak',
        'nominal_alokasi',
        'tanggal_alokasi',
        'is_locked',
        'tanggal_kunci',
    ];

    /**
     * mengonversi kolom nominal ke desimal presisi 2 digit, flag kunci ke boolean, serta tanggal alokasi/kunci ke Carbon.
     *
     * @return array<string, string> mengembalikan peta tipe cast atribut model.
     *
     * Contoh pemanggilan:
     * `// Dipanggil otomatis oleh Eloquent saat mengakses $alokasi->nominal_alokasi atau $alokasi->is_locked.`
     */
    protected function casts(): array
    {
        return [
            'nominal_alokasi' => 'decimal:2',
            'tanggal_alokasi' => 'datetime',
            'is_locked' => 'boolean',
            'tanggal_kunci' => 'datetime',
        ];
    }

    /**
     * menegakkan penguncian permanen di tingkat model Eloquent agar alokasi MAK yang sudah terkunci oleh SPK tidak bisa diubah, dibuka, atau dihapus.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `// Dijalankan otomatis oleh Eloquent pada event updating dan deleting.`
     */
    protected static function booted(): void
    {
        static::updating(function (AlokasiMAK $alokasi): void {
            // menahan segala perubahan data alokasi maupun upaya membalikkan is_locked ke false begitu dokumen kontrak telah mengunci alokasi ini.
            if ($alokasi->getOriginal('is_locked')) {
                if (! $alokasi->is_locked || $alokasi->isDirty(['nomor_surat', 'kode_mak', 'nominal_alokasi'])) {
                    throw new Exception("Alokasi pos anggaran {$alokasi->kode_mak} untuk surat {$alokasi->nomor_surat} telah dikunci permanen setelah dokumen kontrak terbit.");
                }
            }
        });

        static::deleting(function (AlokasiMAK $alokasi): void {
            // memeriksa nilai asli (getOriginal) maupun nilai aktif agar pengubahan properti in-memory sebelum delete() tidak dapat melewati penguncian permanen.
            if ($alokasi->getOriginal('is_locked') || $alokasi->is_locked) {
                throw new Exception("Alokasi pos anggaran {$alokasi->kode_mak} untuk surat {$alokasi->nomor_surat} tidak dapat dihapus karena telah dikunci permanen.");
            }
        });
    }

    /**
     * mengecek status penguncian permanen baris alokasi MAK dalam bentuk boolean.
     *
     * @return bool mengembalikan true jika alokasi MAK telah dikunci oleh penerbitan kontrak.
     *
     * Contoh pemanggilan:
     * `if ($alokasi->isLocked()) { return back()->withErrors(...); }`
     */
    public function isLocked(): bool
    {
        return (bool) $this->is_locked;
    }

    /**
     * mengunci permanen baris alokasi MAK ini beserta stempel waktu penguncian.
     *
     * @return bool mengembalikan true apabila perubahan status kunci berhasil disimpan.
     *
     * Contoh pemanggilan:
     * `$alokasi->lock();`
     */
    public function lock(): bool
    {
        if ($this->is_locked) {
            return true;
        }

        $this->is_locked = true;
        $this->tanggal_kunci = now();

        return $this->save();
    }

    /**
     * mendefinisikan relasi balik ke permohonan pengadaan agar setiap alokasi dapat ditelusuri ke surat usulannya.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo menuju model PermohonanPengadaan.
     *
     * Contoh pemanggilan:
     * `$surat = $alokasi->permohonan;`
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanPengadaan::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * menghubungkan record alokasi ini ke master MAK sumber dana agar pemulihan saldo dan penguncian MAK mudah ditelusuri.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo menuju model AnggaranMAK.
     *
     * Contoh pemanggilan:
     * `$mak = $alokasi->anggaranMak;`
     */
    public function anggaranMak(): BelongsTo
    {
        return $this->belongsTo(AnggaranMAK::class, 'kode_mak', 'kode_mak');
    }
}
