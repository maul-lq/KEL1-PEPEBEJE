<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Model PaketPengadaan sebagai poros operasional paket pengadaan, auto-routing nominal 3 jalur, sinkronisasi atribut kembar, dan trait scope RBAC.
 */

namespace App\Models;

use App\Models\Concerns\PaketLegacyAliases;
use App\Models\Concerns\PaketRbacScope;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Model Paket Pengadaan (PaketPengadaan)
 *
 * Memusatkan skema atribut, event sinkronisasi nilai perkiraan/negosiasi & pewarisan PPK awal, penentuan jalur
 * (`<=50jt`, `50-200jt`, `>200jt`), relasi Eloquent, serta isolasi berkas melalui trait `PaketRbacScope`.
 *
 * Parameter konstruktor: `$attributes` (opsional, diwarisi dari Eloquent Model).
 * Nilai kembali         : Instance model Eloquent yang terhubung ke tabel `paket_pengadaan` dengan primary key string `nomor_paket`.
 *
 * Contoh pemanggilan:
 * `$pakets = PaketPengadaan::forUser($user)->with(['permohonan', 'vendor'])->latest('tanggal_registrasi_paket')->get();`
 */
class PaketPengadaan extends Model
{
    use HasFactory, PaketLegacyAliases, PaketRbacScope;

    /**
     * Nama tabel database.
     *
     * @var string
     */
    protected $table = 'paket_pengadaan';

    /**
     * Primary key tabel berupa nomor unik string paket.
     *
     * @var string
     */
    protected $primaryKey = 'nomor_paket';

    /**
     * Kunci utama tidak bersifat auto-increment.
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
     * Konstanta jalur routing nominal paket pengadaan.
     */
    const ROUTING_LANGSUNG = 'langsung_sd_50jt';

    const ROUTING_PP = 'pp_50jt_sd_200jt';

    const ROUTING_PPK = 'ppk_diatas_200jt';

    public const JENIS_BARANG = 'barang';

    public const JENIS_JASA_LAINNYA = 'jasa_lainnya';

    public const JENIS_KONSULTANSI = 'jasa_konsultansi';

    public const JENIS_PEKERJAAN_KONSTRUKSI = 'pekerjaan_konstruksi';

    public const JENIS_KONSTRUKSI = 'pekerjaan_konstruksi';

    public const METODE_TENDER = 'Tender';

    public const METODE_PENGADAAN_LANGSUNG = 'Pengadaan Langsung';

    public const METODE_E_PURCHASING = 'E-Purchasing';

    public const METODE_BELANJA_LANGSUNG = 'belanja_langsung';

    public const METODE_NON_TENDER = 'non_tender';

    public const METODE_E_KATALOG = 'e_katalog';

    public const METODE_SPSE = 'spse';

    public const METODE_TENDER_SLUG = 'tender';

    public const STATUS_TERDAFTAR = 'terdaftar';

    public const STATUS_REGISTRASI_PPBJ = 'terdaftar';

    public const STATUS_REVIU_DOKUMEN = 'reviu_dokumen';

    public const STATUS_PERLU_PERBAIKAN = 'perlu_perbaikan';

    public const STATUS_BELANJA_LANGSUNG_SELESAI = 'belanja_langsung_selesai';

    public const STATUS_MENUNGGU_APPROVAL_PPK = 'menunggu_approval_ppk';

    public const STATUS_DISETUJUI_PPK_SIAP_BELANJA_PP = 'disetujui_ppk_siap_belanja_pp';

    public const STATUS_SIAP_UPLOAD_DOKUMEN_PPBJ = 'siap_upload_dokumen_ppbj';

    public const STATUS_SPK_TERBIT = 'spk_terbit';

    public const STATUS_PROSES = 'proses';

    public const STATUS_SELESAI = 'selesai';

    public const STATUS_BATAL = 'batal';

    public const JALUR_LANGSUNG = 'langsung_sd_50jt';

    public const JALUR_PP = 'pp_50jt_sd_200jt';

    public const JALUR_PPK = 'ppk_diatas_200jt';

    /**
     * Kolom-kolom yang dapat diisi secara massal (mass assignment).
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'nomor_paket',
        'nama_paket',
        'jenis_pengadaan',
        'platform_pengadaan',
        'mekanisme_pengadaan',
        'metode_pengadaan',
        'jalur_routing',
        'nilai_hps',
        'nominal_harga_perkiraan',
        'alokasi_pagu_paket',
        'file_dokumen_pengadaan',
        'status_paket',
        'nomor_surat',
        'tanggal_registrasi_paket',
        'nomor_memo_ppbj',
        'id_user_ppbj',
        'id_user_ppk',
        'alasan_pengalihan_ppk',
        'id_user_pp',
        'nilai_hasil_negosiasi',
        'nominal_harga_akhir',
        'catatan_verifikasi_pp',
        'id_vendor',
        'dieksekusi_belanja_oleh',
        'tanggal_eksekusi_belanja',
        'nomor_kwitansi_belanja',
        'file_kwitansi_belanja',
    ];

    /**
     * Mengonversi kolom nominal HPS/pagu/negosiasi ke desimal 2 digit serta tanggal registrasi dan belanja ke Carbon.
     *
     * @return array<string, string> Peta tipe cast atribut model.
     *
     * Contoh pemanggilan:
     * `// Dipanggil otomatis oleh Eloquent saat mengakses $paket->nilai_hps atau $paket->tanggal_registrasi_paket.`
     */
    protected function casts(): array
    {
        return [
            'nilai_hps' => 'decimal:2',
            'nominal_harga_perkiraan' => 'decimal:2',
            'alokasi_pagu_paket' => 'decimal:2',
            'nilai_hasil_negosiasi' => 'decimal:2',
            'nominal_harga_akhir' => 'decimal:2',
            'tanggal_registrasi_paket' => 'datetime',
            'tanggal_eksekusi_belanja' => 'datetime',
        ];
    }

    /**
     * Menyinkronkan kolom kembar (HPS vs harga perkiraan, harga akhir vs negosiasi), pewarisan PPK awal, dan aturan bebas memo PPBJ pada >200jt.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `// Dijalankan otomatis oleh Eloquent pada event creating dan saving.`
     */
    protected static function booted(): void
    {
        static::creating(function (PaketPengadaan $model) {
            // menjaga sinkronisasi dua pasang kolom nominal agar modul lama maupun notulensi terbaru selalu membaca angka yang sama.
            if (empty($model->nilai_hps) && ! empty($model->nominal_harga_perkiraan)) {
                $model->nilai_hps = $model->nominal_harga_perkiraan;
            }
            if (empty($model->nominal_harga_perkiraan) && ! empty($model->nilai_hps)) {
                $model->nominal_harga_perkiraan = $model->nilai_hps;
            }
            if (empty($model->nilai_hasil_negosiasi) && ! empty($model->nominal_harga_akhir)) {
                $model->nilai_hasil_negosiasi = $model->nominal_harga_akhir;
            }
            if (empty($model->nominal_harga_akhir) && ! empty($model->nilai_hasil_negosiasi)) {
                $model->nominal_harga_akhir = $model->nilai_hasil_negosiasi;
            }
            if (empty($model->alokasi_pagu_paket)) {
                $model->alokasi_pagu_paket = $model->nilai_hps ?? 0;
            }
            if (empty($model->platform_pengadaan)) {
                $model->platform_pengadaan = 'SPSE';
            }
            if (empty($model->mekanisme_pengadaan)) {
                $model->mekanisme_pengadaan = $model->metode_pengadaan ?? 'Tender';
            }
            // menyediakan fallback PPBJ agar seeder/test yang membuat paket langsung tanpa id_user_ppbj tetap memenuhi FK NOT NULL.
            if (empty($model->id_user_ppbj)) {
                $ppbjUser = User::withRole(User::ROLE_PPBJ)->first() ?? User::first();
                if (! $ppbjUser) {
                    $ppbjRoleId = Role::where('nama_role', User::ROLE_PPBJ)->value('id');
                    $ppbjUser = User::create([
                        'nip' => '198403122008121099',
                        'username' => 'system_ppbj',
                        'email' => 'ppbj_system@kampus.ac.id',
                        'nama' => 'Staff PPBJ Default',
                        'password' => 'secret123',
                        'jabatan' => 'Staff PBJ',
                        'id_role' => $ppbjRoleId,
                        'no_hp' => '081234567899',
                    ]);
                }
                $model->id_user_ppbj = $ppbjUser->id_user;
            }

            // mewariskan id_user_ppk_awal dari permohonan hanya untuk jalur >50jt karena Belanja Langsung <=50jt tidak melibatkan PPK.
            if (empty($model->id_user_ppk) && $model->jalur_routing !== self::ROUTING_LANGSUNG && ! empty($model->nomor_surat)) {
                $permohonanAsal = PermohonanPengadaan::find($model->nomor_surat);
                if ($permohonanAsal && $permohonanAsal->id_user_ppk_awal) {
                    $model->id_user_ppk = $permohonanAsal->id_user_ppk_awal;
                }
            }

            // mengosongkan nomor_memo_ppbj secara paksa pada jalur >200jt karena proses lelang PPK tidak menerbitkan memo PPBJ.
            if ($model->jalur_routing === self::ROUTING_PPK || (float) ($model->nilai_hps ?? 0) > 200000000) {
                $model->nomor_memo_ppbj = null;
            }
        });

        static::saving(function (PaketPengadaan $model) {
            if ($model->isDirty('nominal_harga_akhir') && ! $model->isDirty('nilai_hasil_negosiasi') && $model->nominal_harga_akhir !== null) {
                $model->nilai_hasil_negosiasi = $model->nominal_harga_akhir;
            } elseif ($model->isDirty('nilai_hasil_negosiasi') && ! $model->isDirty('nominal_harga_akhir') && $model->nilai_hasil_negosiasi !== null) {
                $model->nominal_harga_akhir = $model->nilai_hasil_negosiasi;
            }

            if ($model->jalur_routing === self::ROUTING_PPK || (float) ($model->nilai_hps ?? 0) > 200000000) {
                $model->nomor_memo_ppbj = null;
            }
        });
    }

    /**
     * Mengklasifikasikan jalur pengadaan berdasarkan ambang batas nominal pagu/HPS sesuai aturan domain PBJ.
     *
     * @param  float  $nominal  Nilai pagu atau HPS paket dalam Rupiah.
     * @return string Konstanta jalur routing (`langsung_sd_50jt`, `pp_50jt_sd_200jt`, atau `ppk_diatas_200jt`).
     *
     * Contoh pemanggilan:
     * `$jalur = PaketPengadaan::tentukanRouting(125000000);`
     */
    public static function tentukanRouting(float $nominal): string
    {
        if ($nominal <= 50000000) {
            return self::ROUTING_LANGSUNG;
        } elseif ($nominal <= 200000000) {
            return self::ROUTING_PP;
        } else {
            return self::ROUTING_PPK;
        }
    }

    /**
     * Menyediakan utilitas untuk mengunci seluruh MAK yang terhubung ke permohonan asal paket ini.
     *
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$paket->kunciMakTerkait();`
     */
    public function kunciMakTerkait(): void
    {
        $permohonan = $this->permohonan;
        if (! $permohonan) {
            return;
        }

        if ($permohonan->anggaranMak) {
            $permohonan->anggaranMak->lock();
        }

        foreach ($permohonan->alokasiMak ?? [] as $alokasi) {
            $alokasi->mak?->lock();
        }
    }

    /**
     * Mengunci permanen seluruh baris `alokasi_mak` milik permohonan asal paket ini tanpa mengunci master rekening `anggaran_mak`.
     *
     * @return int Jumlah baris alokasi MAK yang baru dikunci.
     *
     * Contoh pemanggilan:
     * `$jumlahTerkunci = $paket->kunciAlokasiMak();`
     */
    public function kunciAlokasiMak(): int
    {
        if (empty($this->nomor_surat)) {
            return 0;
        }

        $alokasiList = AlokasiMAK::where('nomor_surat', $this->nomor_surat)->get();
        $lockedCount = 0;

        foreach ($alokasiList as $alokasi) {
            if (! $alokasi->isLocked()) {
                $alokasi->lock();
                $lockedCount++;
            }
        }

        return $lockedCount;
    }

    /**
     * Menghubungkan paket ke surat permohonan pengadaan asalnya.
     *
     * @return BelongsTo Relasi BelongsTo ke model PermohonanPengadaan.
     *
     * Contoh pemanggilan:
     * `$surat = $paket->permohonan;`
     */
    public function permohonan(): BelongsTo
    {
        return $this->belongsTo(PermohonanPengadaan::class, 'nomor_surat', 'nomor_surat');
    }

    /**
     * Menghubungkan paket ke petugas PPBJ yang mendaftarkan dan mengoordinasikan paket.
     *
     * @return BelongsTo Relasi BelongsTo ke model User.
     *
     * Contoh pemanggilan:
     * `$ppbj = $paket->ppbjUser;`
     */
    public function ppbjUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_ppbj', 'id_user');
    }

    /**
     * Menghubungkan paket ke akun PPK yang ditugaskan mengawal paket ini.
     *
     * @return BelongsTo Relasi BelongsTo ke model User.
     *
     * Contoh pemanggilan:
     * `$ppk = $paket->ppkUser;`
     */
    public function ppkUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_ppk', 'id_user');
    }

    /**
     * Menghubungkan paket ke akun Pejabat Pengadaan (PP) untuk jalur Rp50jt-200jt.
     *
     * @return BelongsTo Relasi BelongsTo ke model User.
     *
     * Contoh pemanggilan:
     * `$pp = $paket->ppUser;`
     */
    public function ppUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user_pp', 'id_user');
    }

    /**
     * Menghubungkan paket ke pengguna yang mengeksekusi proses belanja (PPBJ, PP, atau PPK).
     *
     * @return BelongsTo Relasi BelongsTo ke model User.
     *
     * Contoh pemanggilan:
     * `$eksekutor = $paket->pelaksanaBelanja;`
     */
    public function pelaksanaBelanja(): BelongsTo
    {
        return $this->belongsTo(User::class, 'dieksekusi_belanja_oleh', 'id_user');
    }

    /**
     * Menghubungkan paket ke entitas Vendor rekanan setelah rekanan ditetapkan pada tahap perikatan/belanja.
     *
     * @return BelongsTo Relasi BelongsTo ke model Vendor.
     *
     * Contoh pemanggilan:
     * `$rekanan = $paket->vendor;`
     */
    public function vendor(): BelongsTo
    {
        return $this->belongsTo(Vendor::class, 'id_vendor', 'id');
    }

    /**
     * Menghubungkan paket ke riwayat catatan reviu dokumen oleh PP maupun PPK.
     *
     * @return HasMany Relasi HasMany ke model ReviuDokumen.
     *
     * Contoh pemanggilan:
     * `$daftarReviu = $paket->reviuDokumen;`
     */
    public function reviuDokumen(): HasMany
    {
        return $this->hasMany(ReviuDokumen::class, 'nomor_paket', 'nomor_paket');
    }

    /**
     * Menghitung nomor putaran reviu aktif saat ini (+1 otomatis ketika berkas perbaikan telah dikirim ulang PPBJ).
     *
     * @return int Nomor putaran reviu aktif (dimulai dari 1).
     *
     * Contoh pemanggilan:
     * `$putaran = $paket->putaranReviuAktif();`
     */
    public function putaranReviuAktif(): int
    {
        $daftarReviu = $this->relationLoaded('reviuDokumen')
            ? $this->reviuDokumen
            : $this->reviuDokumen()->get();

        if ($daftarReviu->isEmpty()) {
            return 1;
        }

        $reviuTerakhir = $daftarReviu->sortBy('putaran_ke')->last();
        $maxPutaran = (int) ($daftarReviu->max('putaran_ke') ?? 1);

        // menaikkan putaran aktif (+1) begitu PPBJ selesai memperbaiki dan mengirim ulang paket yang sebelumnya dikembalikan.
        if (
            $reviuTerakhir
            && $reviuTerakhir->status_reviu === 'perlu_perbaikan'
            && in_array($this->status_paket, [self::STATUS_TERDAFTAR, self::STATUS_REVIU_DOKUMEN, self::STATUS_MENUNGGU_APPROVAL_PPK], true)
        ) {
            return $maxPutaran + 1;
        }

        return max(1, $maxPutaran);
    }

    /**
     * Mengambil riwayat mutasi pengalihan PPK dari tabel `audit_log` agar tidak perlu tabel riwayat terpisah.
     *
     * @return HasMany Relasi HasMany ke model AuditLog khusus aksi `REASSIGN_PPK`.
     *
     * Contoh pemanggilan:
     * `$riwayat = $paket->riwayatPpk;`
     */
    public function riwayatPpk(): HasMany
    {
        return $this->hasMany(AuditLog::class, 'id_entitas', 'nomor_paket')
            ->where('jenis_aksi', 'REASSIGN_PPK');
    }

    /**
     * Menghubungkan paket (>50jt) ke satu dokumen perikatan Kontrak/SPK/Surat Pesanan miliknya.
     *
     * @return HasOne Relasi HasOne ke model KontrakSPK.
     *
     * Contoh pemanggilan:
     * `$spk = $paket->kontrakSpk;`
     */
    public function kontrakSpk(): HasOne
    {
        return $this->hasOne(KontrakSPK::class, 'nomor_paket', 'nomor_paket');
    }

    /**
     * Menyediakan relasi alias `kontrak` yang meneruskan ke `kontrakSpk()` demi kompatibilitas pemanggilan ringkas.
     *
     * @return HasOne Relasi HasOne ke model KontrakSPK.
     *
     * Contoh pemanggilan:
     * `$spk = $paket->kontrak;`
     */
    public function kontrak(): HasOne
    {
        return $this->kontrakSpk();
    }

    /**
     * Menghubungkan paket ke rekaman inspeksi fisik dan penerbitan BAST oleh Unit Perlengkapan.
     *
     * @return HasMany Relasi HasMany ke model PenerimaanBarang.
     *
     * Contoh pemanggilan:
     * `$daftarBast = $paket->penerimaanBarang;`
     */
    public function penerimaanBarang(): HasMany
    {
        return $this->hasMany(PenerimaanBarang::class, 'nomor_paket', 'nomor_paket');
    }

    /**
     * Menghubungkan paket ke pengajuan pembayaran termin beserta status pencairannya.
     *
     * @return HasMany Relasi HasMany ke model Pembayaran.
     *
     * Contoh pemanggilan:
     * `$daftarTagihan = $paket->pembayaran;`
     */
    public function pembayaran(): HasMany
    {
        return $this->hasMany(Pembayaran::class, 'nomor_paket', 'nomor_paket');
    }

    /**
     * Menghubungkan paket ke seluruh jadwal dan histori alarm pengingat pengiriman terkait.
     *
     * @return HasMany Relasi HasMany ke model Reminder.
     *
     * Contoh pemanggilan:
     * `$alarmList = $paket->reminders;`
     */
    public function reminders(): HasMany
    {
        return $this->hasMany(Reminder::class, 'nomor_paket', 'nomor_paket');
    }
}
