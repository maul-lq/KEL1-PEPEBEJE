<?php

/**
 * Informasi File
 *
 * Penulis   : DendyRafi, Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis model PermohonanPengadaan ini untuk mengelola surat usulan pengadaan awal, pemecahan (split) MAK/jenis, pelacakan 8 siklus progres, serta penghapusan berjenjang (cascade delete) beserta berkas fisiknya.
 */

namespace App\Models;

use App\Models\Concerns\PermohonanLegacyAliases;
use App\Services\Permohonan\CalculatePermohonanSiklusStep;
use App\Services\Permohonan\CascadeDeletePermohonan;
use App\Services\Permohonan\CheckPermohonanWorkflowPermissions;
use App\Services\Permohonan\NormalizePermohonanMediaLists;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Facades\DB;

/**
 * Model Surat Permohonan Pengadaan (PermohonanPengadaan)
 *
 * menjadikan model ini titik awal alur pengadaan SIM-PBJ, yang menghubungkan unit pengusul, verifikasi berantai
 * (Staf Bidang 2 -> Perencanaan -> Wadir 2 & PPK awal), alokasi/split MAK, hingga pemetaan otomatis posisi tahap 1-8.
 *
 * Parameter konstruktor: `$attributes` (opsional, diwarisi dari Eloquent Model).
 * Nilai kembali         : Instance model Eloquent yang terhubung ke tabel `permohonan_pengadaan` dengan primary key string `nomor_surat`.
 *
 * Contoh pemanggilan:
 * `$permohonan = PermohonanPengadaan::with(['unit', 'verifikasiParalel', 'paketPengadaan'])->findOrFail($nomorSurat);`
 */
class PermohonanPengadaan extends Model
{
    use HasFactory;
    use PermohonanLegacyAliases;

    /**
     * Nama tabel database.
     *
     * @var string
     */
    protected $table = 'permohonan_pengadaan';

    /**
     * Primary key tabel berupa string nomor surat usulan.
     *
     * @var string
     */
    protected $primaryKey = 'nomor_surat';

    /**
     * Kunci utama tidak menggunakan auto-increment.
     *
     * @var bool
     */
    public $incrementing = false;

    /**
     * Tipe data primary key adalah string.
     *
     * @var string
     */
    protected $keyType = 'string';

    /**
     * Penanda internal agar pembersihan kaskade dan pengembalian saldo MAK tidak dieksekusi lebih dari sekali dalam satu siklus hapus.
     */
    protected bool $cascadeCleaned = false;

    /**
     * Konstanta status siklus hidup surat permohonan pengadaan.
     */
    const STATUS_DIAJUKAN = 'diajukan';

    const STATUS_MENUNGGU_BIDANG_2 = 'menunggu_bidang_2';

    const STATUS_CEK_MAK_PERENCANAAN = 'cek_mak_perencanaan';

    const STATUS_MENUNGGU_ACC_WADIR_PPK = 'menunggu_acc_wadir_ppk';

    const STATUS_REVIU_PARALEL = 'reviu_paralel';

    const STATUS_PENDING_ANGGARAN = 'pending_anggaran';

    const STATUS_DISETUJUI = 'disetujui';

    const STATUS_DITOLAK = 'ditolak';

    const STATUS_DIPROSES_PPBJ = 'diproses_ppbj';

    const STATUS_SELESAI = 'selesai';

    const STATUS_DIPECAH_MAK = 'dipecah_mak';

    const STATUS_DIPECAH_PPBJ = 'dipecah_ppbj';

    const STATUS_DIPECAH_SELESAI = 'dipecah_selesai';

    /**
     * Daftar status arsip (revisi lama maupun berkas induk yang telah dibagi habis ke berkas pecahan)
     * agar disembunyikan dari daftar aktif, hitungan KPI dashboard, dan tabel laporan.
     *
     * @var array<int, string>
     */
    const ARCHIVED_STATUSES = [
        'digantikan_oleh_revisi',
        self::STATUS_DIPECAH_MAK,
        self::STATUS_DIPECAH_PPBJ,
        self::STATUS_DIPECAH_SELESAI,
    ];

    /**
     * Kolom-kolom yang dapat diisi melalui mass assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nomor_surat',
        'perihal',
        'judul_pengadaan',
        'tujuan_pengadaan_ringkas',
        'file_permohonan',
        'file_surat_permohonan',
        'file_kak',
        'file_spesifikasi_teknis',
        'dokumen_lampiran',
        'anggaran_diajukan',
        'estimasi_total_pagu',
        'status',
        'status_permohonan',
        'status_anggaran',
        'revisi_ke',
        'tanggal_pengajuan',
        'kode_unit',
        'id_user',
        'nomor_surat_induk_split',
        'tanggal_pemecahan',
        'alasan_pemecahan',
        'nomor_surat_revisi',
        'tanggal_revisi',
        'alasan_revisi',
        'kode_mak',
        'nomor_memo_cek_mak',
        'catatan_memo_cek_mak',
        'file_memo_cek_mak',
        'nomor_memo_ketersediaan_mak',
        'catatan_memo_ketersediaan_mak',
        'file_memo_ketersediaan_mak',
        'id_user_ppk_awal',
        'jenis_pengadaan_split',
    ];

    /**
     * mengonversi kolom pagu ke desimal 2 digit, dokumen_lampiran ke array JSON, dan kolom tanggal ke instance Carbon.
     *
     * @return array<string, string> mengembalikan peta tipe cast atribut model.
     *
     * Contoh pemanggilan:
     * `// Dipanggil otomatis oleh Eloquent saat mengakses $permohonan->dokumen_lampiran atau $permohonan->estimasi_total_pagu.`
     */
    protected function casts(): array
    {
        return [
            'revisi_ke' => 'integer',
            'estimasi_total_pagu' => 'decimal:2',
            'dokumen_lampiran' => 'array',
            'tanggal_pengajuan' => 'datetime',
            'tanggal_pemecahan' => 'datetime',
            'tanggal_revisi' => 'datetime',
        ];
    }

    /**
     * melengkapi nilai default kolom wajib saat pembuatan record dan memastikan file serta relasi anak ikut dibersihkan saat record dihapus.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `// Dijalankan otomatis oleh Eloquent pada event creating dan deleting.`
     */
    protected static function booted(): void
    {
        static::creating(function (PermohonanPengadaan $model) {
            if (empty($model->tujuan_pengadaan_ringkas)) {
                $model->tujuan_pengadaan_ringkas = $model->judul_pengadaan ?? $model->perihal ?? 'Pengadaan barang jasa institusi';
            }
            if (empty($model->file_permohonan)) {
                $model->file_permohonan = 'permohonan/dummy.pdf';
            }
            if (empty($model->status_permohonan)) {
                $model->status_permohonan = self::STATUS_DIAJUKAN;
            }
            // membuat atau mengambil unit TIK default bila seeder/tes membuat permohonan tanpa kode_unit agar FK units tidak gagal.
            if (empty($model->kode_unit)) {
                $unit = Unit::firstOrCreate(
                    ['kode_unit' => 'TIK'],
                    ['nama_unit' => 'Jurusan Teknik Informatika dan Komputer', 'jenis_unit' => 'jurusan']
                );
                $model->kode_unit = $unit->kode_unit;
            }
        });

        static::deleting(function (PermohonanPengadaan $model) {
            // memanggil cleanup di hook deleting juga agar penghapusan langsung via $permohonan->delete() tetap bersih tanpa yatim file/relasi.
            $model->cleanupCascadeRelationsAndFiles();
        });
    }

    /**
     * menghubungkan surat permohonan ke unit kerja pengusulnya.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model Unit.
     */
    public function unit(): BelongsTo
    {
        return $this->belongsTo(Unit::class, 'kode_unit', 'kode_unit');
    }

    /**
     * menghubungkan surat permohonan ke akun pengguna pemohon yang mengajukannya.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model User.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * menghubungkan permohonan ke akun PPK yang dipilih oleh Perencanaan untuk persetujuan awal usulan bersama Wadir 2.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model User (PPK).
     */
    public function ppkAwal(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_ppk_awal', 'id_user');
    }

    /**
     * menghubungkan surat hasil pemecahan (split) kembali ke surat permohonan induknya.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model PermohonanPengadaan induk.
     */
    public function indukSplit(): BelongsTo
    {
        return $this->belongsTo(self::class, 'nomor_surat_induk_split', 'nomor_surat');
    }

    /**
     * mengambil seluruh surat pecahan yang diturunkan dari satu surat permohonan induk.
     *
     * @return HasMany mengembalikan relasi HasMany ke model PermohonanPengadaan anak.
     */
    public function anakSplit(): HasMany
    {
        return $this->hasMany(self::class, 'nomor_surat_induk_split', 'nomor_surat');
    }

    /**
     * menautkan surat versi revisi ke nomor surat versi sebelumnya untuk membentuk rantai riwayat revisi.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model PermohonanPengadaan asal revisi.
     */
    public function suratAsalRevisi(): BelongsTo
    {
        return $this->belongsTo(self::class, 'nomor_surat_revisi', 'nomor_surat');
    }

    /**
     * mengambil daftar surat versi revisi terbaru yang lahir dari surat usulan ini.
     *
     * @return HasMany mengembalikan relasi HasMany ke model PermohonanPengadaan turunan revisi.
     */
    public function suratHasilRevisi(): HasMany
    {
        return $this->hasMany(self::class, 'nomor_surat_revisi', 'nomor_surat');
    }

    /**
     * menghubungkan surat permohonan ke rekening MAK utama pembiayanya.
     *
     * @return BelongsTo mengembalikan relasi BelongsTo ke model AnggaranMAK.
     */
    public function anggaranMak(): BelongsTo
    {
        return $this->belongsTo(AnggaranMAK::class, 'kode_mak', 'kode_mak');
    }

    /**
     * menghubungkan surat permohonan ke seluruh catatan keputusan verifikasi awal (Bidang 2, Perencanaan, Wadir 2, PPK).
     *
     * @return HasMany mengembalikan relasi HasMany ke model VerifikasiParalel.
     */
    public function verifikasiParalel(): HasMany
    {
        return $this->hasMany(VerifikasiParalel::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * menghubungkan surat permohonan ke daftar alokasi MAK guna melacak pembebanan dan pengembalian saldo anggaran.
     *
     * @return HasMany mengembalikan relasi HasMany ke model AlokasiMAK.
     */
    public function alokasiMak(): HasMany
    {
        return $this->hasMany(AlokasiMAK::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * menghubungkan surat permohonan ke paket-paket pengadaan yang didaftarkan oleh PPBJ dari usulan ini.
     *
     * @return HasMany mengembalikan relasi HasMany ke model PaketPengadaan.
     */
    public function paketPengadaan(): HasMany
    {
        return $this->hasMany(PaketPengadaan::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * menyediakan relasi tunggal ke paket pengadaan utama untuk mempermudah pembacaan status tanpa iterasi koleksi.
     *
     * @return HasOne mengembalikan relasi HasOne ke model PaketPengadaan.
     */
    public function paket(): HasOne
    {
        return $this->hasOne(PaketPengadaan::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * mengecek apakah permohonan ini adalah surat hasil revisi dari usulan sebelumnya.
     *
     * @return bool mengembalikan true jika `nomor_surat_revisi` terisi.
     */
    public function isRevisi(): bool
    {
        return ! empty($this->nomor_surat_revisi);
    }

    /**
     * mengecek apakah permohonan ini berasal dari pemecahan surat induk (split MAK atau split jenis).
     *
     * @return bool mengembalikan true jika `nomor_surat_induk_split` terisi.
     *
     * Contoh pemanggilan:
     * `if ($permohonan->isSplit()) { ... }`
     */
    public function isSplit(): bool
    {
        return ! empty($this->nomor_surat_induk_split);
    }

    /**
     * mengecek apakah berkas ini merupakan berkas induk yang sudah diarsipkan karena seluruh pagunya dipecah ke berkas anak.
     *
     * @return bool mengembalikan true bila status berada pada status arsip pemecahan.
     *
     * Contoh pemanggilan:
     * `if ($permohonan->isArchivedSplitParent()) { ... }`
     */
    public function isArchivedSplitParent(): bool
    {
        return in_array((string) $this->status_permohonan, [
            self::STATUS_DIPECAH_MAK,
            self::STATUS_DIPECAH_PPBJ,
            self::STATUS_DIPECAH_SELESAI,
        ], true);
    }

    /**
     * menyaring baris arsip revisi maupun berkas induk terpecah dari daftar aktif, dashboard, dan laporan agar tidak terhitung ganda.
     *
     * @param  Builder  $query  Query builder PermohonanPengadaan.
     * @return Builder Query builder yang hanya menyertakan usulan aktif.
     *
     * Contoh pemanggilan:
     * `PermohonanPengadaan::withoutArchived()->get();`
     */
    public function scopeWithoutArchived(Builder $query): Builder
    {
        return $query->whereNotIn('status_permohonan', self::ARCHIVED_STATUSES);
    }

    /**
     * memeriksa apakah permohonan telah berstatus `disetujui` secara penuh.
     *
     * @return bool mengembalikan true bila `status_permohonan` bernilai `disetujui`.
     */
    public function isApproved(): bool
    {
        return $this->status_permohonan === self::STATUS_DISETUJUI;
    }

    /**
     * memeriksa apakah permohonan ditolak pada fase verifikasi awal.
     *
     * @return bool mengembalikan true bila `status_permohonan` bernilai `ditolak`.
     */
    public function isRejected(): bool
    {
        return $this->status_permohonan === self::STATUS_DITOLAK;
    }

    /**
     * memeriksa apakah permohonan sedang ditahan sambil menunggu ketersediaan dana MAK.
     *
     * @return bool mengembalikan true bila `status_permohonan` bernilai `pending_anggaran`.
     */
    public function isPendingAnggaran(): bool
    {
        return $this->status_permohonan === self::STATUS_PENDING_ANGGARAN;
    }

    /**
     * menentukan apakah pemegang izin `anggaran.mak_alokasi` atau `permohonan.split_mak` masih berhak menetapkan/memecah pos anggaran pada surat ini.
     *
     * @return bool mengembalikan true hanya pada tahap pra-persetujuan pimpinan, usulan hasil revisi pengusul, atau saat anggaran ditahan sementara.
     */
    public function canAllocateMakByPerencanaan(): bool
    {
        return CheckPermohonanWorkflowPermissions::canAllocateMakByPerencanaan($this);
    }

    /**
     * menentukan apakah pemegang izin `verifikasi.wadir_2_decide` masih dapat memberi keputusan disposisi awal pada surat ini.
     *
     * @return bool mengembalikan true hanya saat surat berada di antrean persetujuan paralel dan Wadir II belum menyetujui.
     */
    public function canDecideByWadir2(): bool
    {
        return CheckPermohonanWorkflowPermissions::canDecideByWadir2($this);
    }

    /**
     * menentukan apakah pemegang izin `verifikasi.ppk_approve` masih dapat memberi persetujuan awal pada surat ini.
     *
     * @param  int|null  $userId  memeriksa kecocokan dengan `id_user_ppk_awal` bila ID pengguna diberikan.
     * @return bool mengembalikan true hanya bila PPK ditugaskan pada surat ini, surat di tahap persetujuan awal, dan PPK belum menyetujui.
     */
    public function canDecideByPpkAwal(?int $userId = null): bool
    {
        return CheckPermohonanWorkflowPermissions::canDecideByPpkAwal($this, $userId);
    }

    /**
     * menghitung posisi tahap siklus pengadaan (1 sampai 8) dari status teraktual di rantai relasi paket, BAST, dan pembayaran.
     *
     * @return int mengembalikan bilangan bulat 1..8 yang menggerakkan komponen stepper 8 siklus di UI tracking.
     */
    public function hitungTahapSiklus(): int
    {
        return CalculatePermohonanSiklusStep::hitung($this);
    }

    /**
     * mengecek apakah usulan sudah memperoleh penetapan MAK, keputusan verifikasi non-menunggu, atau paket pengadaan.
     *
     * @return bool mengembalikan true jika anggaran MAK, keputusan verifikator, atau paket sudah terbentuk.
     */
    public function hasMakOrVerificationProgress(): bool
    {
        return CalculatePermohonanSiklusStep::hasMakOrVerificationProgress($this);
    }

    /**
     * mengecek apakah permohonan masih berada di tahap pengajuan awal sebelum penetapan pos anggaran MAK.
     *
     * @return bool mengembalikan true bila status masih awal dan belum ada penetapan MAK atau keputusan verifikasi.
     */
    public function isDiajukanPraMak(): bool
    {
        return CalculatePermohonanSiklusStep::isDiajukanPraMak($this);
    }

    /**
     * mengecek apakah permohonan pengadaan telah selesai sepenuhnya hingga tahap akhir.
     *
     * @return bool mengembalikan true bila status permohonan menandakan pengadaan tuntas.
     */
    public function isSelesaiStatus(): bool
    {
        return CalculatePermohonanSiklusStep::isSelesaiStatus($this);
    }

    /**
     * menentukan apakah pemilik permohonan tanpa izin admin boleh menghapus permohonannya sendiri.
     *
     * @return bool mengembalikan true jika status permohonan berada di Diajukan (pra-MAK) atau Selesai.
     */
    public function canBeDeletedByOwner(): bool
    {
        return CalculatePermohonanSiklusStep::canBeDeletedByOwner($this);
    }

    /**
     * menyediakan accessor `current_tahap` agar nomor tahap siklus tersedia langsung saat model diserialisasi ke JSON tracking SPA.
     *
     * @return int mengembalikan nomor tahap siklus 1..8.
     */
    public function getCurrentTahapAttribute(): int
    {
        return $this->hitungTahapSiklus();
    }

    /**
     * membatasi query permohonan murni berdasarkan permission RBAC agar pengguna tanpa izin baca seluruh unit hanya melihat surat miliknya sendiri.
     *
     * @param  Builder  $query  menerima query builder Eloquent PermohonanPengadaan.
     * @param  User  $user  memeriksa izin `permohonan.view_all` serta izin kepemilikan permohonan.
     * @return Builder mengembalikan query yang telah disaring berdasarkan hak akses dan kepemilikan `id_user`.
     */
    public function scopeForUser($query, User $user)
    {
        if ($user->hasPermission('permohonan.view_all')) {
            return $query;
        }

        if ($user->hasAnyPermission(['permohonan.view_own', 'permohonan.create', 'permohonan.revisi', 'permohonan.delete'])) {
            return $query->where('id_user', $user->id_user);
        }

        // menahan seluruh baris bila pengguna tidak memiliki izin membaca permohonan sendiri maupun semua unit.
        return $query->whereRaw('1 = 0');
    }

    /**
     * menghapus permohonan beserta seluruh turunan relasi, pengembalian saldo MAK, dan berkas fisiknya secara atomik di dalam transaksi database.
     *
     * @return void Tidak mengembalikan nilai.
     */
    public function cascadeDelete(): void
    {
        DB::transaction(function () {
            $this->cleanupCascadeRelationsAndFiles();
            $this->delete();
        });
    }

    /**
     * membersihkan seluruh entitas anak dari hilir ke hulu (pembayaran -> BAST -> SPK -> paket -> verifikasi -> alokasi MAK) beserta file fisiknya sebelum baris induk dihapus.
     *
     * @return void Tidak mengembalikan nilai.
     */
    public function cleanupCascadeRelationsAndFiles(): void
    {
        // memakai guard $cascadeCleaned karena metode ini bisa dipanggil dari cascadeDelete() lalu terpicu lagi oleh event deleting model.
        if ($this->cascadeCleaned) {
            return;
        }
        $this->cascadeCleaned = true;

        CascadeDeletePermohonan::cleanupRelationsAndFiles($this);
    }

    /**
     * menormalkan daftar dokumen lampiran (baik dari kolom JSON `dokumen_lampiran` maupun 3 kolom file lawas) menjadi format seragam untuk modal pratinjau.
     *
     * @return array<int, array{name: string, path: string, url: string, type: string, colorClass: string, size: string, label: string}> mengembalikan array daftar lampiran lengkap dengan kelas warna badge tipe berkas.
     */
    public function getDokumenLampiranListAttribute(): array
    {
        return NormalizePermohonanMediaLists::dokumenLampiran($this);
    }

    /**
     * mengumpulkan seluruh foto dokumentasi fisik barang dari paket terkait agar dapat ditampilkan pada mode layar penuh tracking permohonan.
     *
     * @return array<int, array{url: string, path: string, keterangan: string|null, nomor_bast: string|null, tanggal: string|null}> mengembalikan daftar foto dokumentasi barang lengkap dengan nomor BAST.
     */
    public function getFotoDokumentasiBarangListAttribute(): array
    {
        return NormalizePermohonanMediaLists::fotoDokumentasiBarang($this);
    }

    /**
     * mengumpulkan seluruh bukti keuangan (kwitansi belanja langsung, bukti transfer SP2D, kwitansi termin, dan invoice) untuk halaman detail permohonan.
     *
     * @return array<int, array{url: string, path: string, label: string, nomor: string|null, nominal: float|null, tanggal: string|null, tipe: string}> mengembalikan daftar bukti pembayaran yang terurut per paket dan termin.
     */
    public function getBuktiPembayaranListAttribute(): array
    {
        return NormalizePermohonanMediaLists::buktiPembayaran($this);
    }
}
