<?php

/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menangani pemecahan surat permohonan disetujui berdasarkan jenis pengadaan (multi-baris maupun satuan) beserta validasi batas pagu induk.
 */

namespace App\Services\Paket;

use App\Models\AlokasiMAK;
use App\Models\AuditLog;
use App\Models\PermohonanPengadaan;
use App\Models\User;
use App\Models\VerifikasiParalel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Layanan Pemecahan Berkas Permohonan Berdasarkan Jenis Pengadaan (SplitPermohonanJenisService)
 *
 * Memfasilitasi Unit Pengadaan (PPBJ) memecah satu surat permohonan yang telah disetujui menjadi
 * beberapa sub-berkas berdasarkan kategori pengadaan (Barang, Jasa Lainnya, Pekerjaan Konstruksi,
 * atau Jasa Konsultansi) dengan menjaga total alokasi pecahan tidak melampaui pagu induk.
 *
 * Parameter konstruktor: Tidak ada.
 * Nilai kembali         : `RedirectResponse` ke `paket.index` atau kembali dengan pesan validasi kesalahan.
 *
 * Contoh pemanggilan:
 * `return app(SplitPermohonanJenisService::class)->handle($request, Auth::user());`
 */
class SplitPermohonanJenisService
{
    /**
     * Daftar nilai jenis pengadaan pecahan yang diizinkan pada form dan payload API.
     *
     * @var array<int, string>
     */
    private const ALLOWED_JENIS = [
        'barang',
        'jasa',
        'konstruksi',
        'jasa_lainnya',
        'jasa_konsultansi',
        'pekerjaan_konstruksi',
    ];

    /**
     * Memproses pemecahan surat permohonan induk menjadi beberapa sub-berkas jenis pengadaan (atau 1 sub-berkas kompatibilitas).
     *
     * @param  Request  $request  Payload surat induk, alasan pemecahan, serta daftar `items` pecahan (atau field tunggal).
     * @param  User  $user  Pengguna PPBJ pemegang izin `permohonan.split_jenis`.
     * @return RedirectResponse Redirect ke `paket.index` saat sukses atau kembali dengan error bila melebihi pagu induk.
     *
     * Contoh pemanggilan:
     * `return $splitService->handle($request, $user);`
     */
    public function handle(Request $request, User $user): RedirectResponse
    {
        if ($request->has('items') && is_array($request->input('items'))) {
            return $this->handleMultiItems($request, $user);
        }

        return $this->handleSingleItem($request, $user);
    }

    /**
     * Memvalidasi dan menyimpan pemecahan multi-baris (minimal 2 sub-berkas) dalam satu transaksi atomik.
     *
     * @param  Request  $request  Payload berisi `nomor_surat_induk`, `alasan_pemecahan`, dan array `items`.
     * @param  User  $user  Petugas PPBJ pelaksana pemecahan.
     * @return RedirectResponse Redirect sukses ke `paket.index` atau kembali dengan error batas pagu.
     *
     * Contoh pemanggilan:
     * `return $this->handleMultiItems($request, $user);`
     */
    private function handleMultiItems(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'items' => ['required', 'array'],
        ], [
            'nomor_surat_induk.required' => 'Surat permohonan induk wajib dipilih.',
            'nomor_surat_induk.exists' => 'Surat permohonan induk tidak ditemukan.',
            'items.required' => 'Rincian sub-paket pecahan wajib diisi.',
        ]);

        $nomorInduk = (string) $request->input('nomor_surat_induk', '');
        $rawItems = $request->input('items', []);

        $induk = PermohonanPengadaan::with(['verifikasiParalel'])->findOrFail($nomorInduk);
        $paguInduk = (float) ($induk->estimasi_total_pagu ?? $induk->anggaran_diajukan ?? 0);

        $totalSplitAwal = 0.0;
        if (is_array($rawItems)) {
            foreach ($rawItems as $row) {
                if (is_array($row) && isset($row['estimasi_pagu_pecahan']) && is_numeric($row['estimasi_pagu_pecahan'])) {
                    $totalSplitAwal += (float) $row['estimasi_pagu_pecahan'];
                }
            }
        }

        // memprioritaskan pesan kelebihan pagu induk walau baris sub-paket lainnya atau alasan belum terisi penuh.
        if (round($totalSplitAwal, 2) > round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
            ])->withInput();
        }

        // melengkapi nomor surat pecahan otomatis bila baris tertentu dikosongkan oleh pengguna.
        if ($nomorInduk !== '' && is_array($rawItems)) {
            $existingChildren = PermohonanPengadaan::where('nomor_surat_induk_split', $nomorInduk)->count();
            foreach ($rawItems as $idx => $row) {
                if (is_array($row) && empty(trim((string) ($row['nomor_surat_pecahan'] ?? '')))) {
                    $rawItems[$idx]['nomor_surat_pecahan'] = $nomorInduk.'.PBJ.'.($existingChildren + $idx + 1);
                }
            }
            $request->merge(['items' => $rawItems]);
        }

        $validated = $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'alasan_pemecahan' => ['required', 'string'],
            'items' => ['required', 'array', 'min:2'],
            'items.*.nomor_surat_pecahan' => ['required', 'string', 'max:100', 'distinct', 'unique:permohonan_pengadaan,nomor_surat'],
            'items.*.judul_pengadaan' => ['required', 'string', 'max:255'],
            'items.*.jenis_pengadaan_split' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_JENIS)],
            'items.*.estimasi_pagu_pecahan' => ['required', 'numeric', 'min:1'],
        ], [
            'alasan_pemecahan.required' => 'Alasan pemecahan jenis pengadaan wajib diisi.',
            'items.min' => 'Pemecahan jenis pengadaan wajib memuat minimal 2 sub-berkas.',
            'items.*.nomor_surat_pecahan.required' => 'Nomor surat setiap sub-paket wajib diisi.',
            'items.*.nomor_surat_pecahan.unique' => 'Nomor surat pecahan :input sudah terdaftar di sistem.',
            'items.*.nomor_surat_pecahan.distinct' => 'Nomor surat antar sub-berkas pecahan tidak boleh kembar.',
            'items.*.judul_pengadaan.required' => 'Judul pengadaan setiap sub-paket wajib diisi.',
            'items.*.jenis_pengadaan_split.required' => 'Jenis pengadaan setiap sub-paket wajib dipilih.',
            'items.*.estimasi_pagu_pecahan.required' => 'Nominal alokasi pagu setiap sub-paket wajib diisi.',
            'items.*.estimasi_pagu_pecahan.min' => 'Nominal pagu setiap sub-berkas minimal Rp 1.',
        ]);

        $totalSplit = array_reduce(
            $validated['items'],
            fn (float $carry, array $item): float => $carry + (float) $item['estimasi_pagu_pecahan'],
            0.0
        );

        // menolak pemecahan bila akumulasi alokasi sub-berkas melampaui atau menyisakan pagu permohonan induk agar berkas induk selalu terbagi habis 100%.
        if (round($totalSplit, 2) > round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
            ])->withInput();
        }

        if (round($totalSplit, 2) < round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket harus membagi habis seluruh estimasi pagu permohonan induk.',
            ])->withInput();
        }

        $createdNumbers = DB::transaction(function () use ($validated, $induk, $paguInduk, $totalSplit, $user): array {
            $this->potongPaguInduk($induk, $paguInduk, $totalSplit);

            $numbers = [];
            foreach ($validated['items'] as $item) {
                $anak = $this->buatSubBerkas(
                    $induk,
                    $item['nomor_surat_pecahan'],
                    $item['judul_pengadaan'],
                    $item['jenis_pengadaan_split'],
                    (float) $item['estimasi_pagu_pecahan'],
                    $validated['alasan_pemecahan'],
                    $user->id_user
                );
                $numbers[] = $anak->nomor_surat;
            }

            return $numbers;
        });

        return redirect()->route('paket.index')->with(
            'success',
            'Berkas permohonan induk berhasil dipecah menjadi '.count($createdNumbers).' sub-berkas siap paket ('.implode(', ', $createdNumbers).').'
        );
    }

    /**
     * Mempertahankan dukungan payload pemecahan 1 sub-berkas dengan tetap menegakkan validasi pagu induk.
     *
     * @param  Request  $request  Payload satuan `nomor_surat_induk`, `nomor_surat_baru`, `judul_pengadaan`, `jenis_pengadaan_split`, `estimasi_total_pagu`, dan `alasan_pemecahan`.
     * @param  User  $user  Petugas PPBJ pelaksana pemecahan.
     * @return RedirectResponse Redirect ke `paket.index` atau kembali dengan error validasi.
     *
     * Contoh pemanggilan:
     * `return $this->handleSingleItem($request, $user);`
     */
    private function handleSingleItem(Request $request, User $user): RedirectResponse
    {
        $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
        ], [
            'nomor_surat_induk.required' => 'Surat permohonan induk wajib dipilih.',
            'nomor_surat_induk.exists' => 'Surat permohonan induk tidak ditemukan.',
        ]);

        $nomorInduk = (string) $request->input('nomor_surat_induk');
        $induk = PermohonanPengadaan::with(['verifikasiParalel'])->findOrFail($nomorInduk);
        $paguInduk = (float) ($induk->estimasi_total_pagu ?? $induk->anggaran_diajukan ?? 0);

        if (is_numeric($request->input('estimasi_total_pagu')) && round((float) $request->input('estimasi_total_pagu'), 2) > round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
            ])->withInput();
        }

        if (! $request->filled('nomor_surat_baru') && $nomorInduk) {
            $countChild = PermohonanPengadaan::where('nomor_surat_induk_split', $nomorInduk)->count();
            $request->merge(['nomor_surat_baru' => $nomorInduk.'.PBJ.'.($countChild + 1)]);
        }

        $validated = $request->validate([
            'nomor_surat_induk' => ['required', 'exists:permohonan_pengadaan,nomor_surat'],
            'nomor_surat_baru' => ['required', 'string', 'max:100', 'unique:permohonan_pengadaan,nomor_surat'],
            'judul_pengadaan' => ['required', 'string', 'max:255'],
            'jenis_pengadaan_split' => ['required', 'string', 'in:'.implode(',', self::ALLOWED_JENIS)],
            'estimasi_total_pagu' => ['required', 'numeric', 'min:1'],
            'alasan_pemecahan' => ['required', 'string'],
        ], [
            'judul_pengadaan.required' => 'Judul pengadaan sub-paket wajib diisi.',
            'estimasi_total_pagu.required' => 'Nominal alokasi pagu wajib diisi.',
            'estimasi_total_pagu.min' => 'Nominal pagu sub-berkas minimal Rp 1.',
            'alasan_pemecahan.required' => 'Alasan pemecahan jenis pengadaan wajib diisi.',
        ]);

        $nominalSplit = (float) $validated['estimasi_total_pagu'];

        // mencegah pemecahan tunggal melampaui atau menyisakan pagu permohonan induk yang telah disetujui.
        if (round($nominalSplit, 2) > round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket melebihi estimasi pagu permohonan induk.',
            ])->withInput();
        }

        if (round($nominalSplit, 2) < round($paguInduk, 2)) {
            return back()->withErrors([
                'estimasi_total_pagu' => 'Total alokasi pemecahan paket harus membagi habis seluruh estimasi pagu permohonan induk.',
            ])->withInput();
        }

        $anak = DB::transaction(function () use ($validated, $induk, $paguInduk, $nominalSplit, $user): PermohonanPengadaan {
            $this->potongPaguInduk($induk, $paguInduk, $nominalSplit);

            return $this->buatSubBerkas(
                $induk,
                $validated['nomor_surat_baru'],
                $validated['judul_pengadaan'],
                $validated['jenis_pengadaan_split'],
                $nominalSplit,
                $validated['alasan_pemecahan'],
                $user->id_user
            );
        });

        return redirect()->route('paket.index')->with(
            'success',
            "Berkas berhasil dipecah menjadi surat baru {$anak->nomor_surat} untuk jenis pengadaan ".strtoupper(str_replace('_', ' ', $validated['jenis_pengadaan_split'])).'.'
        );
    }

    /**
     * Mengurangi pagu surat induk sebesar total pecahan dan menandainya terpecah penuh bila sisa pagu habis.
     *
     * @param  PermohonanPengadaan  $induk  Entitas permohonan induk yang dipecah.
     * @param  float  $paguInduk  Nilai pagu induk sebelum pemotongan.
     * @param  float  $totalSplit  Akumulasi nominal yang dialokasikan ke sub-berkas.
     * @return void Tidak mengembalikan nilai.
     *
     * Contoh pemanggilan:
     * `$this->potongPaguInduk($induk, $paguInduk, $totalSplit);`
     */
    private function potongPaguInduk(PermohonanPengadaan $induk, float $paguInduk, float $totalSplit): void
    {
        $sisaPagu = max(0.0, round($paguInduk - $totalSplit, 2));
        $induk->estimasi_total_pagu = $sisaPagu;
        $induk->status_permohonan = PermohonanPengadaan::STATUS_DIPECAH_PPBJ;
        $induk->save();

        // menghapus baris alokasi MAK pada induk karena nominal alokasinya langsung dipindahkan penuh ke baris sub-berkas pecahan.
        AlokasiMAK::where('nomor_surat', $induk->nomor_surat)->delete();
    }

    /**
     * Menerbitkan satu baris permohonan anak lengkap dengan warisan lampiran, alokasi MAK, persetujuan paralel, dan log audit.
     *
     * @param  PermohonanPengadaan  $induk  Surat induk asal pemecahan.
     * @param  string  $nomorBaru  Nomor surat unik untuk sub-berkas baru.
     * @param  string  $judul  Judul pengadaan sub-berkas.
     * @param  string  $jenisSplit  Kode jenis pengadaan pecahan.
     * @param  float  $nominalPagu  Nominal pagu yang dialokasikan ke sub-berkas ini.
     * @param  string  $alasan  Catatan alasan pemecahan jenis pengadaan.
     * @param  int  $actorId  ID pengguna PPBJ pelaksana.
     * @return PermohonanPengadaan Instance sub-berkas permohonan baru.
     *
     * Contoh pemanggilan:
     * `$anak = $this->buatSubBerkas($induk, $noBaru, $judul, 'barang', 150000000, $alasan, $user->id_user);`
     */
    private function buatSubBerkas(
        PermohonanPengadaan $induk,
        string $nomorBaru,
        string $judul,
        string $jenisSplit,
        float $nominalPagu,
        string $alasan,
        int $actorId
    ): PermohonanPengadaan {
        $anak = PermohonanPengadaan::create([
            'nomor_surat' => $nomorBaru,
            'judul_pengadaan' => $judul,
            'tujuan_pengadaan_ringkas' => $induk->tujuan_pengadaan_ringkas,
            'file_permohonan' => $induk->file_permohonan,
            'file_kak' => $induk->file_kak,
            'file_spesifikasi_teknis' => $induk->file_spesifikasi_teknis,
            'dokumen_lampiran' => $induk->dokumen_lampiran,
            'status_permohonan' => PermohonanPengadaan::STATUS_DISETUJUI,
            'status_anggaran' => $induk->status_anggaran ?? 'tersedia',
            'revisi_ke' => 0,
            'estimasi_total_pagu' => $nominalPagu,
            'kode_unit' => $induk->kode_unit,
            'id_user' => $induk->id_user,
            'id_user_ppk_awal' => $induk->id_user_ppk_awal,
            'nomor_memo_cek_mak' => $induk->nomor_memo_cek_mak,
            'file_memo_cek_mak' => $induk->file_memo_cek_mak,
            'nomor_memo_ketersediaan_mak' => $induk->nomor_memo_ketersediaan_mak,
            'file_memo_ketersediaan_mak' => $induk->file_memo_ketersediaan_mak,
            'catatan_memo_ketersediaan_mak' => $induk->catatan_memo_ketersediaan_mak,
            'nomor_surat_induk_split' => $induk->nomor_surat,
            'tanggal_pemecahan' => now(),
            'alasan_pemecahan' => $alasan,
            'kode_mak' => $induk->kode_mak,
            'jenis_pengadaan_split' => $jenisSplit,
        ]);

        // mewariskan alokasi MAK dan jejak persetujuan paralel induk agar dossier saat registrasi paket tetap utuh.
        if (! empty($induk->kode_mak)) {
            AlokasiMAK::create([
                'nomor_surat' => $anak->nomor_surat,
                'kode_mak' => $induk->kode_mak,
                'nominal_alokasi' => $nominalPagu,
                'tanggal_alokasi' => now(),
            ]);
        }

        foreach ($induk->verifikasiParalel as $vp) {
            VerifikasiParalel::create([
                'nomor_surat' => $anak->nomor_surat,
                'id_user' => $vp->id_user,
                'role_verifikator' => $vp->role_verifikator,
                'status_keputusan' => $vp->status_keputusan,
                'nomor_memo' => $vp->nomor_memo,
                'file_memo' => $vp->file_memo,
                'catatan_alasan' => $vp->catatan_alasan,
                'tanggal_keputusan' => $vp->tanggal_keputusan,
            ]);
        }

        AuditLog::catat(
            $actorId,
            'SPLIT_BERKAS_JENIS_PPBJ',
            'permohonan_pengadaan',
            $anak->nomor_surat,
            $induk->nomor_surat,
            PermohonanPengadaan::STATUS_DISETUJUI,
            'Pemecahan berkas oleh PPBJ berdasarkan jenis pengadaan '.$jenisSplit.': '.$alasan
        );

        return $anak;
    }
}
