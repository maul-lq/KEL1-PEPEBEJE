# Changelog

Perubahan penting tiap versi dicatat di sini. Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

- Melanjutkan tes dan verfikasi bagian paket dan kontrak.

## [0.2.0] - 2026-11-29

### Added

- Tahap `Diajukan` untuk permohonan sebelum penetapan MAK.
- Persetujuan paralel untuk alur verifikasi.

### Changed

- Keputusan verifikasi mengunci tahap yang sudah diputuskan; penolakan mengembalikan alokasi MAK.
- Saldo MAK diselaraskan dengan nilai realisasi akhir, termasuk pengembalian penghematan.
- Alpine.js dan font Inter serta Iceland dibundel secara lokal agar aplikasi dapat berjalan tanpa akses CDN.
- Controller, layanan, modul JavaScript, dan tampilan dipecah berdasarkan domain.

### Fixed

- Validasi formulir penetapan MAK mempertahankan isian dan membuka kembali modal agar kesalahan terlihat.
- Validasi edit profil mempertahankan isian dan menampilkan pesan pada kolom terkait.

### Security

- Cakupan RBAC diterapkan pada daftar, dashboard, dokumen, permohonan, dan paket untuk mencegah akses di luar izin pengguna.
- Pemeriksaan akses dokumen PDF dan revisi permohonan membatasi tindakan sesuai kepemilikan serta izin.

## [0.1.0] - 2026-11-22

### Added

- Alur pengadaan dari pengajuan permohonan, verifikasi, pengadaan, kontrak, penerimaan, hingga pembayaran.
- Dashboard dan navigasi sesuai peran, pengelolaan akun, serta pelaporan dan riwayat aktivitas.
- Registrasi, login, verifikasi akun, pemulihan kata sandi, profil pengguna, dan login Google.
- Notifikasi aplikasi, email, dan browser untuk aktivitas serta pengingat.

### Changed

- Antarmuka halaman autentikasi, dashboard, permohonan, dan modul pengadaan disesuaikan dengan alur tiap peran.

[Unreleased]: https://github.com/maul-lq/KEL1-PEPEBEJE/compare/v0.2.0...HEAD
[0.2.0]: https://github.com/maul-lq/KEL1-PEPEBEJE/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/maul-lq/KEL1-PEPEBEJE/releases/tag/v0.1.0
