---
paths:
  - '1Jorking/**'
  - '1DokumenPendukungMahPBL/**'
  - 'sql/**'
  - 'database/migrations/**'
  - 'app/**'
---

# Aturan Revisi Dokumen & Diagram Sumber Truth

1. **Dilarang Mengedit Langsung Artefak Desain/Dokumen Tim Tanpa Instruksi Eksplisit**:
   - Jangan memodifikasi langsung berkas `.xlsx`, `.docx`, `.drawio`, `.png`, atau `Notulensi*.txt` di `1Jorking/` maupun `1DokumenPendukungMahPBL/` kecuali pengguna meminta secara eksplisit file tersebut diedit oleh agen.
2. **Dokumentasikan Seluruh Perubahan ke `1Jorking/REVISI dokumen dan diagramnya.md`**:
   - Setiap kali ada pembaruan alur/notulensi yang mengubah Sumber Truth, tuliskan/perbarui daftar perubahannya di `1Jorking/REVISI dokumen dan diagramnya.md` dengan format siap pakai:
     - Nama File -> Bagian/Sheet/Sel/Tab/Swimlane -> Teks/Elemen Saat Ini -> Teks/Elemen Pengganti.
3. **Pengecualian Dokumen Kontrak Teknis Kode**:
   - `1Jorking/PANDUAN_INTEGRASI_FRONTEND_FR_NFR.md` dan `AGENTS-BACKEND.md` WAJIB langsung diperbarui oleh agen setiap kali endpoint/aturan backend berubah.
4. **Dokumen Kanonik ERD & Class Diagram (WAJIB Sinkron Otomatis)**:
   - Ketiga dokumen Markdown berikut adalah **dokumen kanonik** arsitektur SIM-PBJ yang **WAJIB langsung diperbarui oleh agen** setiap kali terjadi perubahan skema database (`database/migrations/**`), relasi/model (`app/Models/**`), atau struktur class/service/controller/policy/observer/rule/middleware/command/notification (`app/**`):
     1. **`1Jorking/ERD_SIM_PBJ_ERDPLUS.md`** — Wajib disinkronkan setiap kali tabel, kolom, tipe data, nullability, constraint (`PK`/`UQ`/`FK`), kardinalitas, atau normalisasi berubah. Pertahankan kaidah resmi ERDPlus (tanpa oval FK, notasi *look-across*, dan ringkasan kuantitatif 100% cocok dengan `information_schema` PostgreSQL).
     2. **`1Jorking/CLASS_DIAGRAM_SIM_PBJ_STARUML.md`** — Wajib disinkronkan setiap kali class, atribut inti, method publik penting, relasi antar-class, atau jumlah file PHP di `app/` berubah. Pertahankan desain modular SRP bebas God Class, label status transparan (`[Eksisting]`, `[Eksisting — Direvisi SRP]`, `[Usulan Revisi SRP]`, `[UML Enum dari const Model]`), dan pertanggungjawaban 100% file PHP di `app/`.
     3. **`1Jorking/CLASS_DIAGRAM_SIM_PBJ_MERMAID.md`** — Wajib dijaga **sinkron 1:1** dengan `1Jorking/CLASS_DIAGRAM_SIM_PBJ_STARUML.md` pada setiap perubahan Class Diagram.
   - Sebelum menyatakan perubahan skema atau struktur `app/` selesai, verifikasi ulang kecocokan aktual PostgreSQL & `app/` terhadap ketiga dokumen kanonik di atas (**0 mismatch**) dan catat ringkasan perubahan besarnya di `1Jorking/REVISI dokumen dan diagramnya.md`.
