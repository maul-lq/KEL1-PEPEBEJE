<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Layanan ini menangani pembuatan record Reminder instan dan pengiriman NotifikasiUser beserta validasi kunci asing paket pengadaan.
 */

namespace App\Services\Notifikasi;

use App\Models\NotifikasiUser;
use App\Models\PaketPengadaan;
use App\Models\Reminder;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Layanan Pengirim Kanal Notifikasi (NotificationChannelDispatcher)
 *
 * mengenkapsulasi pembuatan master Reminder sekali pakai (`is_active=false`) serta penciptaan
 * baris `NotifikasiUser` agar observer email otomatis terpicu konsisten tanpa duplikasi teks alert.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Instance layanan pengirim notifikasi ke user, peran logis, atau izin RBAC.
 *
 * Contoh pemanggilan:
 * `$dispatcher->kirimKePeran('ppbj', $judul, $pesan, 'verifikasi', $nomorPaket);`
 */
class NotificationChannelDispatcher
{
    /**
     * membuat master reminder instan dan mengirim notifikasi personal ke satu pengguna.
     *
     * @param  User|int  $user  menerima objek User atau ID user penerima notifikasi.
     * @param  string  $judul  menetapkan judul ringkas alert yang tampil di pop-over lonceng dan subjek email.
     * @param  string  $pesan  menyertakan narasi instruksi tindak lanjut lengkap untuk penerima.
     * @param  string  $tipe  mengisi kategori reminder (default 'pengingat').
     * @param  string|null  $nomorPaket  mengikat referensi paket bila tersedia untuk tautan cepat.
     * @return NotifikasiUser mengembalikan record NotifikasiUser yang baru tersimpan.
     *
     * Contoh pemanggilan:
     * `$dispatcher->kirimKeUser($permohonan->id_user, 'Usulan Disetujui', $pesan, 'verifikasi', $permohonan->nomor_surat);`
     */
    public function kirimKeUser(User|int $user, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): NotifikasiUser
    {
        $userId = $user instanceof User ? $user->id_user : $user;
        $validNomorPaket = $this->resolveValidNomorPaket($nomorPaket);

        // menandai reminder instan ini nonaktif (is_active=false) dan sudah terpicu agar scheduler berkala tidak memprosesnya ulang.
        $reminder = Reminder::create([
            'nomor_paket' => $validNomorPaket,
            'tipe_reminder' => $tipe,
            'waktu_trigger' => now(),
            'is_recurring' => false,
            'is_active' => false,
            'last_triggered_at' => now(),
            'judul_alert' => $judul,
            'pesan_alert' => $pesan,
        ]);

        // hanya perlu menyimpan NotifikasiUser karena NotifikasiUserObserver::created otomatis mengirimkan email ke penerima.
        return NotifikasiUser::create([
            'id_user' => $userId,
            'id_reminder' => $reminder->id_reminder,
            'is_read' => false,
            'is_dismissed' => false,
        ]);
    }

    /**
     * menyiarkan satu notifikasi master ke seluruh pengguna aktif yang memegang peran atau permission sasaran.
     *
     * @param  string|array<string>  $roles  menerima satu atau daftar slug peran target.
     * @param  string  $judul  menentukan judul alert yang disiarkan.
     * @param  string  $pesan  menentukan isi instruksi pengadaan.
     * @param  string  $tipe  menentukan kategori reminder (default 'pengingat').
     * @param  string|null  $nomorPaket  menerima nomor paket referensi untuk validasi relasi FK.
     * @return Collection<int, NotifikasiUser> mengembalikan koleksi record NotifikasiUser yang berhasil diterbitkan.
     *
     * Contoh pemanggilan:
     * `$dispatcher->kirimKePeran(['staff_bidang_2', 'wadir_2'], $judul, $pesan, 'verifikasi');`
     */
    public function kirimKePeran(string|array $roles, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): Collection
    {
        $rolesList = is_array($roles) ? $roles : [$roles];
        $targetUsers = ResolveNotificationRecipientsService::byLogicalRoles($rolesList);

        if ($targetUsers->isEmpty()) {
            return collect();
        }

        $targetPermissions = ResolveNotificationRecipientsService::permissionsForRoles($rolesList);

        return $this->broadcastToUsers($targetUsers, $targetPermissions, $judul, $pesan, $tipe, $nomorPaket);
    }

    /**
     * menyiarkan satu notifikasi master murni kepada seluruh pengguna aktif yang perannya memegang slug izin RBAC tertentu.
     *
     * @param  string|array<int, string>  $permissions  menerima satu atau daftar slug permission RBAC pemicu notifikasi.
     * @param  string  $judul  menentukan judul ringkas pemberitahuan.
     * @param  string  $pesan  menentukan isi pesan pemberitahuan.
     * @param  string  $tipe  menentukan kategori reminder (default 'pengingat').
     * @param  string|null  $nomorPaket  menerima referensi nomor paket bila tersedia.
     * @return Collection<int, NotifikasiUser> mengembalikan daftar record NotifikasiUser yang diterbitkan.
     *
     * Contoh pemanggilan:
     * `$dispatcher->kirimKeIzin('anggaran.mak_alokasi', $judul, $pesan, 'verifikasi', $permohonan->nomor_surat);`
     */
    public function kirimKeIzin(string|array $permissions, string $judul, string $pesan, string $tipe = 'pengingat', ?string $nomorPaket = null): Collection
    {
        $permList = array_values(array_unique(array_filter((array) $permissions)));
        $targetUsers = ResolveNotificationRecipientsService::byPermissions($permList);

        if ($targetUsers->isEmpty()) {
            return collect();
        }

        return $this->broadcastToUsers($targetUsers, $permList, $judul, $pesan, $tipe, $nomorPaket);
    }

    /**
     * membuat satu master Reminder dan membagikannya ke daftar akun target secara terpusat.
     *
     * @param  Collection<int, User>  $targetUsers  kumpulan penerima aktif.
     * @param  array<int, string>  $targetPermissions  slug permission target untuk metadata reminder.
     * @param  string  $judul  judul notifikasi.
     * @param  string  $pesan  isi notifikasi.
     * @param  string  $tipe  kategori reminder.
     * @param  string|null  $nomorPaket  referensi paket opsional.
     * @return Collection<int, NotifikasiUser> daftar record notifikasi yang tercipta.
     */
    private function broadcastToUsers(
        Collection $targetUsers,
        array $targetPermissions,
        string $judul,
        string $pesan,
        string $tipe,
        ?string $nomorPaket
    ): Collection {
        $validNomorPaket = $this->resolveValidNomorPaket($nomorPaket);

        // membuat satu baris Reminder induk lalu membagikannya ke beberapa NotifikasiUser agar teks pesan tidak terduplikasi di database.
        $reminder = Reminder::create([
            'nomor_paket' => $validNomorPaket,
            'tipe_reminder' => $tipe,
            'waktu_trigger' => now(),
            'is_recurring' => false,
            'is_active' => false,
            'last_triggered_at' => now(),
            'judul_alert' => $judul,
            'pesan_alert' => $pesan,
        ]);
        $reminder->syncTargetPermissions($targetPermissions);

        $createdNotifs = collect();

        foreach ($targetUsers as $u) {
            $createdNotifs->push(NotifikasiUser::create([
                'id_user' => $u->id_user,
                'id_reminder' => $reminder->id_reminder,
                'is_read' => false,
                'is_dismissed' => false,
            ]));
        }

        return $createdNotifs;
    }

    /**
     * memeriksa apakah nomor referensi benar-benar terdaftar sebagai primary key paket agar tidak melanggar FK PostgreSQL.
     *
     * @param  string|null  $nomorPaket  kandidat nomor paket atau nomor surat dari caller.
     * @return string|null mengembalikan nomor_paket yang sah atau null jika masih berupa nomor_surat permohonan.
     */
    private function resolveValidNomorPaket(?string $nomorPaket): ?string
    {
        // menghindari pelanggaran FK saat caller mengirim nomor_surat permohonan alih-alih nomor_paket.
        if (! empty($nomorPaket) && PaketPengadaan::where('nomor_paket', $nomorPaket)->exists()) {
            return $nomorPaket;
        }

        return null;
    }
}
