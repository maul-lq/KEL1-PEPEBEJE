# Changelog

Perubahan penting tiap versi dicatat di sini. Format mengikuti [Keep a Changelog](https://keepachangelog.com/en/1.1.0/) dan penomoran versi mengikuti [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

## [Unreleased]

## [1.0.0-beta] - 2026-12-09

### Added

- Permohonan yang disetujui dapat dipecah menurut pos MAK atau jenis pengadaan, dengan tiap pecahan melanjutkan alur secara terpisah.
- Status pemeriksaan lanjutan untuk barang yang belum dapat dinyatakan diterima atau tidak sesuai, beserta tindak lanjut dan pengingat.
- Pemeriksaan tanda tangan digital BAST yang dapat dilakukan kembali, penyaluran berkas BAST bertanda tangan, dan pemisahan izin pemeriksaan dengan izin tanda tangan.
- Pengaturan penerima, tanggal, dan pengulangan pengingat dari halaman jadwal notifikasi.
- Komponen input Rupiah bersama untuk nilai permohonan, paket, anggaran, kontrak, dan pembayaran.

### Changed

- Pengajuan pembayaran dibatasi oleh sisa nilai kontrak setelah memperhitungkan termin yang masih aktif.
- Status kontrak berubah menjadi selesai saat pencairan SP2D menutup paket.
- Pendaftaran mengambil pilihan unit dari tabel master.
- Pengingat terjadwal diproses setelah respons halaman dikirim, respons HTML besar dikompresi, dan aset Vite memakai fallback saat aplikasi dibuka melalui HTTPS tunnel.

### Fixed

- Pengajuan barang yang tidak sesuai menahan penandatanganan BAST sampai tindak lanjut selesai.

### Security

- Pemeriksaan akses rute memakai izin RBAC, dan logout hanya menerima POST.
- Unggahan kwitansi dan PDF BAST menolak arsip atau berkas lain yang hanya mengganti ekstensi.

### Removed

- Rute lama `/monitoring`, `/rekapitulasi-anggaran`, `/alokasi`, dan alias ekspor laporan dihapus. Pemindahan PPK kini hanya menerima POST.
- Alias dan relasi model, respons, serta bagian tampilan yang tidak lagi digunakan dihapus.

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

[Unreleased]: https://github.com/maul-lq/KEL1-PEPEBEJE/compare/v1.0.0-beta...HEAD
[1.0.0-beta]: https://github.com/maul-lq/KEL1-PEPEBEJE/compare/v0.2.0...v1.0.0-beta
[0.2.0]: https://github.com/maul-lq/KEL1-PEPEBEJE/compare/v0.1.0...v0.2.0
[0.1.0]: https://github.com/maul-lq/KEL1-PEPEBEJE/releases/tag/v0.1.0
