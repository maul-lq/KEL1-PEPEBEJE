<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : menulis model NotifikasiUser ini untuk menyimpan kotak masuk notifikasi personal pengguna beserta relasi master reminder dan penyajian badge kategori, dengan resolusi deep-link RBAC di trait NotifikasiActionResolver.
 */

namespace App\Models;

use App\Models\Concerns\NotifikasiActionResolver;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Model Notifikasi Personal Pengguna (NotifikasiUser)
 *
 * memisahkan model penerima (`notifikasi_user`) dari jadwal pemicunya (`reminder`)
 * sehingga satu alarm sistem dapat ditandai terbaca (`is_read`) atau ditutup (`is_dismissed`) secara independen oleh tiap pengguna.
 *
 * Parameter konstruktor: `$attributes` (opsional, diwarisi dari Eloquent Model).
 * Nilai kembali         : Instance model Eloquent yang terhubung ke tabel `notifikasi_user`.
 *
 * Contoh pemanggilan:
 * `$payload = $notifikasiUser->toApiPayload();`
 */
class NotifikasiUser extends Model
{
    use HasFactory;
    use NotifikasiActionResolver;

    /**
     * Nama tabel database.
     *
     * @var string
     */
    protected $table = 'notifikasi_user';

    /**
     * Kolom-kolom yang dapat diisi melalui mass assignment.
     *
     * @var array<int, string>
     */
    protected $fillable = [
        'id_user',
        'id_reminder',
        'is_read',
        'is_dismissed',
        'waktu_dibaca',
    ];

    /**
     * mengonversi status baca/tutup ke boolean serta waktu baca ke objek Carbon agar konsisten dengan payload JSON.
     *
     * @return array<string, string> mengembalikan peta tipe cast atribut model.
     */
    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'is_dismissed' => 'boolean',
            'waktu_dibaca' => 'datetime',
        ];
    }

    /**
     * menghubungkan notifikasi personal ini ke akun pengguna penerimanya.
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * menghubungkan notifikasi personal ke master Reminder yang menyimpan judul, isi alert, dan tipe pengingatnya.
     */
    public function reminder(): BelongsTo
    {
        return $this->belongsTo(Reminder::class, 'id_reminder', 'id_reminder');
    }

    /**
     * mengambil judul alert dari relasi reminder beserta teks fallback agar tampilan pop-over tidak pernah kosong.
     */
    public function getJudulAttribute(): string
    {
        return $this->reminder?->judul_alert ?? 'Pemberitahuan Sistem';
    }

    /**
     * mengambil isi pesan alert dari relasi reminder beserta pesan fallback default.
     */
    public function getPesanAttribute(): string
    {
        return $this->reminder?->pesan_alert ?? 'Pembaruan status operasional pengadaan barang dan jasa.';
    }

    /**
     * mengklasifikasikan jenis badge kategori notifikasi berdasarkan tipe reminder dan kata kunci judul/pesan.
     */
    public function getJenisBadgeAttribute(): string
    {
        $tipe = $this->reminder?->tipe_reminder ?? '';
        $judul = strtolower($this->judul);
        $pesan = strtolower($this->pesan);

        if (
            in_array($tipe, [Reminder::TIPE_PENGIRIMAN, Reminder::TIPE_H_MINUS_2_TERMIN], true)
            || str_contains($judul, 'pengiriman')
        ) {
            return $this->reminder?->is_recurring || $this->reminder?->parent_reminder_id ? 'Pengingat Berkala' : 'Pengiriman';
        }
        // menaruh deteksi 'revisi' lebih awal daripada 'verifikasi' karena notifikasi penolakan/revisi butuh perhatian mendesak dari pengaju.
        if (str_contains($judul, 'revisi') || str_contains($pesan, 'revisi')) {
            return 'Pengingat';
        }
        if ($tipe === Reminder::TIPE_VERIFIKASI || str_contains($judul, 'verifikasi') || str_contains($judul, 'telaah') || str_contains($judul, 'pendaftar')) {
            return 'Verifikasi';
        }
        if (
            in_array($tipe, [Reminder::TIPE_PEMBAYARAN, Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN_H2, Reminder::TIPE_JATUH_TEMPO_PEMBAYARAN], true)
            || str_contains($judul, 'bayar')
            || str_contains($judul, 'termin')
            || str_contains($judul, 'jatuh tempo')
            || str_contains($judul, 'sp2d')
            || str_contains($judul, 'spp')
            || str_contains($judul, 'cair')
        ) {
            return 'Pembayaran';
        }
        if ($tipe === Reminder::TIPE_AKUN) {
            return 'Akun';
        }
        if (in_array($tipe, ['spk', 'tembusan_spk'], true) || str_contains($judul, 'spk') || str_contains($judul, 'kontrak')) {
            return 'Dokumen Kontrak';
        }
        if (str_contains($judul, 'tindakan') || str_contains($pesan, 'tindak lanjut')) {
            return 'Perlu Tindakan';
        }

        return 'Pengingat';
    }

    /**
     * menyusun teks referensi berkas dinas dari relasi paket, nomor pembayaran, atau pola nomor surat di pesan.
     */
    public function getReferensiTeksAttribute(): string
    {
        $paket = $this->reminder?->paket;
        if ($paket) {
            $nomor = $paket->nomor_surat ?: $paket->nomor_paket;
            $judul = $paket->permohonan?->judul_pengadaan ?: $paket->nama_paket;

            return "{$nomor} · {$judul}";
        }

        if ($this->reminder?->nomor_pembayaran) {
            return $this->reminder->nomor_pembayaran.' · Tagihan Pembayaran Pengadaan';
        }

        // mengekstrak nomor surat dinas via regex saat notifikasi dibuat sebelum paket terbentuk (reminder.nomor_paket masih null).
        if (preg_match('/\b\d{3}\/[A-Z0-9\.]+\/[A-Z0-9]+\/\d{4}\b/', $this->pesan.' '.$this->judul, $matches)) {
            return $matches[0].' · Permohonan Pengadaan Terkait';
        }

        return 'Sistem SIM-PBJ Politeknik Negeri Jakarta';
    }
}
