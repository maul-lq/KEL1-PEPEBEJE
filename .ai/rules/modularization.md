---
paths:
  - 'app/**'
  - 'resources/**'
  - 'tests/**'
---

# Standar Modularisasi Kode & Batas Ukuran Berkas (SIM-PBJ)

## 1. Batas Ukuran & Prinsip Pemecahan Berkas
- **Ukuran Ideal**: 100 hingga ~400 baris per berkas.
- **Batas Maksimal Wajib**: Berkas yang melebihi **700 baris wajib dipecah** menjadi modul-modul yang lebih kecil.
- **Single Responsibility & High Cohesion**:
  - Satu berkas hanya boleh menangani satu konsep utama dan memiliki satu alasan untuk berubah.
  - Pecah berkas saat fungsi di dalamnya tidak saling berkaitan erat atau saat nama berkas sulit ditulis tanpa kata penghubung "dan".
  - **Toleransi Modul Kohesif (Anti-Over-Splitting)**: Jika sebuah modul/kelas sudah kohesif (satu konsep utama, misalnya model Eloquent inti, service alur multi-step, atau file Blade tampilan split yang padat) dengan ukuran antara **300 hingga 550 baris**, pertahankan keutuhannya dan jangan dipecah paksa menjadi file mikro kosong. Berikan penjelasan rasional pada catatan tugas.

## 2. Struktur Folder & Penerapan Modularisasi Menyeluruh
- **Dilarang Keras Membuat Folder `app/Domains/`**:
  Arsitektur repositori ini wajib mengikuti struktur folder standar Laravel. Subdirektori fitur/domain bisnis hanya boleh ditempatkan di bawah folder bawaan Laravel yang sudah ada.
- **Modularisasi Menyeluruh di Seluruh Komponen `app/`**:
  Pemecahan kode modular tidak boleh terbatas pada Services, Controllers, dan Models saja, melainkan wajib diterapkan secara konsisten ke seluruh direktori Laravel berikut:
  - **Controllers**: `app/Http/Controllers/<Subdomain>/` (controller tetap tipis <= ~395 baris, alur didelegasikan ke service).
  - **Requests**: `app/Http/Requests/<Domain>/` (satu form request per aksi/validasi terisolasi).
  - **Model Concerns & Traits**: `app/Models/Concerns/` (ekstraksi alias legacy, scope RBAC, helper tindakan, relasi kompleks).
  - **Services**: `app/Services/<Domain>/` (contoh: `Permohonan/`, `Verifikasi/`, `Paket/`, `Kontrak/`, `Pembayaran/`, `Laporan/`, `Notifikasi/`, `Dashboard/`, `Auth/`, `Admin/`, `Profil/`, `DokumenPdf/`).
  - **Console Commands**: `app/Console/Commands/<Domain>/` (pisahkan perintah CLI per domain operasional, hindari command raksasa yang mencampur alur batch/sinkronisasi).
  - **Observers**: `app/Observers/<Domain>/` atau per model spesifik (fokus pada penanganan event siklus hidup model; delegasikan efek samping berat seperti email/notifikasi ke service/job).
  - **Policies**: `app/Policies/<Domain>/` (fokus murni pada guard izin otorisasi per entitas/fitur).
  - **Rules**: `app/Rules/<Domain>/` (satu rule class untuk satu aturan validasi kustom independen).
  - **Notifications**: `app/Notifications/<Domain>/` (pisahkan kelas notifikasi per saluran atau per tujuan notifikasi).
  - **Frontend JavaScript**: `resources/js/modules/<domain>/` (contoh: `shared/`, `permohonan/`, `verifikasi/`, `paket/`, `laporan/`, dll.).
  - **Blade Views Partials**: `resources/views/<domain>/partials/` (pecah tampilan besar menjadi berkas parsial fungsional berawalan sub-halaman/fitur).
  - **Feature Tests**: `tests/Feature/<Domain>/` (kelompokkan berkas pengujian Pest per domain bisnis).

## 3. Pola Pintu Masuk Tunggal (Barrel Files)
Setiap folder modul fitur/domain bisnis wajib memiliki berkas pintu masuk tunggal:
- **Backend Service**: `app/Services/<Domain>/app.php` yang mengelompokkan, menginisialisasi, atau mengekspor fungsi/kelas layanan domain terkait.
- **Frontend JavaScript**: `resources/js/modules/<domain>/app.js` yang mengimpor seluruh sub-modul domain dan diekspor ke entrypoint utama `resources/js/app.js`.

## 4. Invarian Perilaku & Kualitas Kode
- **100% Identik Fungsional**: Refaktor atau pemecahan berkas tidak boleh mengubah perilaku runtime sistem (zero behavioral regression) kecuali secara eksplisit diminta memperbaiki bug tertentu.
- **Dilarang Meninggalkan Kode Mati**: Tidak boleh meninggalkan berkas kosong, placeholder sementara, atau kode mati (dead code).
- **Pemisahan Konfigurasi & Tipe**: Pisahkan konstanta, konfigurasi, dan trait pendukung ke berkas tersendiri (misal `Constants/`, `Concerns/`).

## 5. Integrasi Standar Komentar & Verifikasi
- Setiap berkas baru/pecahan wajib menerapkan **Standar Komentar Kode 3 Tingkat** (Header informasi file, Komentar deskriptif class/method, dan Komentar inline alasan/aturan bisnis) berbahasa Indonesia sesuai `AGENTS.md`.
- Sebelum menyelesaikan perubahan kode, wajib menjalankan rangkaian verifikasi:
  1. `vendor/bin/pint --dirty --format agent` (format style PHP).
  2. `npm run build` (jika menyentuh Blade, JS, atau CSS).
  3. `php artisan test --compact` (memastikan seluruh test suite Pest tetap hijau tanpa regresi).

## Jangan gunakan atribut alias Eloquent pada klausa SQL PostgreSQL
Atribut alias warisan pada `PermohonanLegacyAliases` (`anggaran_diajukan`, `perihal`, `status`, `file_surat_permohonan`) dan `PaketLegacyAliases` (`kode_paket`, `metode_pengadaan`, `ppbj_user_id`) hanya ada sebagai accessor/mutator Eloquent dan sudah dihapus dari skema fisik PostgreSQL `ppbj_kampus`. Dilarang memakainya di klausa SQL Query Builder (`where`, `orWhere`, `orderBy`, `sum`, `pluck`); selalu gunakan nama kolom fisik kanonik (`estimasi_total_pagu`, `judul_pengadaan`, `status_permohonan`, `file_permohonan`, `nomor_paket`, `mekanisme_pengadaan`, `id_user_ppbj`).
