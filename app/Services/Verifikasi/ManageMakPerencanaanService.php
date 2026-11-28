<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pendaftaran rekening pos anggaran MAK DIPA baru serta penguncian dan pembukaan kunci MAK oleh Perencanaan.
 */

namespace App\Services\Verifikasi;

use App\Models\AnggaranMAK;
use App\Models\AuditLog;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * Layanan Pengelolaan Master Rekening MAK (Bagian Perencanaan)
 *
 * Mengisolasi penambahan akun MAK baru beserta sinkronisasi pagu awal, serta aksi lock/unlock rekening MAK
 * dengan pencatatan audit lengkap.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : Model `AnggaranMAK` yang dibuat atau dimodifikasi status kuncinya.
 *
 * Contoh pemanggilan:
 * `$mak = app(ManageMakPerencanaanService::class)->storeMak($request);`
 */
class ManageMakPerencanaanService
{
    /**
     * Memvalidasi dan menyimpan rekening MAK DIPA baru beserta sisa pagu awal dan log auditnya.
     *
     * @param  Request  $request  Input formulir pembuatan rekening MAK baru.
     * @return AnggaranMAK Rekening pos anggaran yang baru dibuat.
     *
     * Contoh pemanggilan:
     * `$mak = $makService->storeMak($request);`
     */
    public function storeMak(Request $request): AnggaranMAK
    {
        $validated = $request->validate([
            'kode_mak' => ['required', 'string', 'max:50', 'unique:anggaran_mak,kode_mak'],
            'uraian_mak' => ['required', 'string', 'max:255'],
            'pagu_anggaran' => ['required', 'numeric', 'min:1'],
            'sumber_dana' => ['required', 'string', 'max:100'],
            'tahun_anggaran' => ['required', 'integer', 'digits:4'],
            'catatan_mak' => ['nullable', 'string'],
        ]);

        // samakan sisa pagu awal dengan pagu anggaran agar saldo siap dialokasikan secara bertahap.
        $validated['sisa_pagu_mak'] = $validated['pagu_anggaran'];
        $validated['tanggal_penetapan'] = now();
        $validated['is_locked'] = false;
        $validated['id_user'] = Auth::id();

        $mak = AnggaranMAK::create($validated);

        AuditLog::catat(
            Auth::id() ?? 1,
            'PENETAPAN_MAK_WEB',
            'anggaran_mak',
            $mak->kode_mak,
            null,
            (string) $mak->pagu_anggaran,
            'Penetapan rekening MAK baru via web oleh Perencanaan: '.$mak->uraian_mak
        );

        return $mak;
    }

    /**
     * Mengunci rekening MAK agar tidak dapat menerima alokasi baru dan mencatat AuditLog.
     *
     * @param  AnggaranMAK  $mak  Rekening MAK target penguncian.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$makService->lockMak($anggaranMak);`
     */
    public function lockMak(AnggaranMAK $mak): void
    {
        $mak->lock();

        AuditLog::catat(
            Auth::id() ?? 1,
            'KUNCI_MAK_PERENCANAAN',
            'anggaran_mak',
            $mak->kode_mak,
            'unlocked',
            'locked',
            "Bagian Perencanaan mengunci rekening MAK {$mak->kode_mak}."
        );
    }

    /**
     * Membuka kunci rekening MAK agar kembali menerima alokasi usulan beserta pencatatan log audit.
     *
     * @param  AnggaranMAK  $mak  Rekening MAK target pembukaan kunci.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$makService->unlockMak($anggaranMak);`
     */
    public function unlockMak(AnggaranMAK $mak): void
    {
        $mak->unlock();

        AuditLog::catat(
            Auth::id() ?? 1,
            'BUKA_KUNCI_MAK_PERENCANAAN',
            'anggaran_mak',
            $mak->kode_mak,
            'locked',
            'unlocked',
            "Bagian Perencanaan membuka kunci rekening MAK {$mak->kode_mak}."
        );
    }
}
