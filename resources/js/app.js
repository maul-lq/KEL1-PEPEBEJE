/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0) 
 * Ringkasan : Entrypoint JavaScript utama aplikasi SIM-PBJ yang susun untuk mengimpor seluruh
 *             modul komponen Alpine.js, mengekspos pabriknya ke objek global `window`, mendaftarkannya
 *             pada event `alpine:init`, dan menjalankan listener DOM global saat halaman siap.
 */

import Alpine from 'alpinejs';
import { browserNotificationControl, desktopNotificationManager } from './modules/notifikasi/app.js';
import {
    permohonanCreateModalUpload,
    permohonanCreatePage,
    permohonanQuickModal,
    rupiahField,
    trackingManager,
} from './modules/permohonan/app.js';
import {
    ppkPersetujuanDokumen,
    splitMakManager,
    verifikasiKeputusanPpk,
    verifikasiKeputusanWadir2,
    verifikasiMakForm,
} from './modules/verifikasi/app.js';
import { laporanApp } from './modules/laporan/app.js';
import {
    docPreviewModal,
    dropdownMenu,
    initGlobalDomHandlers,
    lightboxViewer,
    modalDialog,
    rupiahInput,
} from './modules/shared/app.js';
import { appShell, headerNotificationBar } from './modules/layout/app.js';
import { loginForm, registerForm, resetPasswordForm } from './modules/auth/app.js';
import {
    adminDashboardApproval,
    adminRoleRow,
    adminRolesPage,
    adminUsers,
    ppbjDashboard,
} from './modules/admin/app.js';
import {
    profileDeleteForm,
    profilePage,
    profilePasswordForm,
    profilePhotoUpload,
    profileReminderToggle,
} from './modules/profile/app.js';
import { paketCreate, paketEdit, paketIndexPage, paketSplitJenis } from './modules/paket/app.js';
import { kontrakManager } from './modules/kontrak/app.js';
import { bastSignaturePopover, penerimaanBastForm } from './modules/penerimaan/app.js';
import {
    initPembayaranPencairan,
    pembayaranPengajuan,
    pembayaranRejectRow,
} from './modules/pembayaran/app.js';

/**
 * Peta registrasi komponen Alpine.js lintas halaman SIM-PBJ.
 *
 * Tujuan: memusatkan seluruh factory komponen agar dapat diekspos serempak baik lewat
 * properti global `window` maupun `Alpine.data()` tanpa duplikasi registrasi di setiap Blade view.
 * Parameter: Berisi pasangan nama komponen dan fungsi pabriknya.
 * Nilai kembali: Objek peta factory siap iterasi untuk registrasi global dan Alpine.
 * Contoh pemanggilan: `Alpine.data('trackingManager', alpineComponents.trackingManager);`
 */
const alpineComponents = {
    desktopNotificationManager,
    browserNotificationControl,
    trackingManager,
    splitMakManager,
    laporanApp,
    dropdownMenu,
    modalDialog,
    docPreviewModal,
    lightboxViewer,
    rupiahInput,
    appShell,
    headerNotificationBar,
    loginForm,
    registerForm,
    resetPasswordForm,
    adminUsers,
    adminRolesPage,
    adminRoleRow,
    adminDashboardApproval,
    ppbjDashboard,
    profilePage,
    profilePhotoUpload,
    profileReminderToggle,
    profilePasswordForm,
    profileDeleteForm,
    permohonanCreatePage,
    permohonanCreateModalUpload,
    rupiahField,
    permohonanQuickModal,
    verifikasiMakForm,
    verifikasiKeputusanPpk,
    verifikasiKeputusanWadir2,
    ppkPersetujuanDokumen,
    paketCreate,
    paketEdit,
    paketIndexPage,
    paketSplitJenis,
    kontrakManager,
    bastSignaturePopover,
    penerimaanBastForm,
    pembayaranPengajuan,
    pembayaranRejectRow,
};

// mengekspos instance Alpine ke global window agar inspeksi devtools dan skrip pendukung tetap mengenali Alpine lokal.
window.Alpine = Alpine;

// tempelkan tiap factory ke window supaya atribut x-data="namaKomponen()" selalu teresolusi sebelum maupun sesudah alpine:init.
Object.entries(alpineComponents).forEach(([name, factory]) => {
    window[name] = factory;
});

/**
 * Pendaftaran komponen ke registri resmi Alpine saat kerangka Alpine menginisialisasi dirinya.
 *
 * Tujuan: memastikan komponen tersedia melalui `Alpine.data` sebelum `Alpine.start()`
 * memindai DOM sehingga tidak perlu memuat skrip Alpine.js dari CDN eksternal.
 * Parameter: Callback event `alpine:init`.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: Dipicu otomatis oleh `Alpine.start()`.
 */
document.addEventListener('alpine:init', () => {
    Object.entries(alpineComponents).forEach(([name, factory]) => {
        Alpine.data(name, factory);
    });
});

// memulai runtime Alpine.js lokal setelah listener alpine:init terpasang.
Alpine.start();

/**
 * Inisialisasi pengikat event DOM global setelah struktur dokumen HTML selesai dimuat.
 *
 * Tujuan: menjalankan delegasi tombol global dan pemilih SPP cair
 * tepat setelah DOM tersedia tanpa memerlukan inline `<script>` di file Blade.
 * Parameter: Tidak menerima parameter masukan.
 * Nilai kembali: Tidak mengembalikan nilai.
 * Contoh pemanggilan: `bootstrapDomHandlers();`
 */
function bootstrapDomHandlers() {
    initGlobalDomHandlers();
    initPembayaranPencairan();
}

// mengecek readyState agar inisialisasi tetap berjalan jika bundel module dievaluasi setelah DOMContentLoaded.
if (document.readyState === 'loading') {
    document.addEventListener('DOMContentLoaded', bootstrapDomHandlers);
} else {
    bootstrapDomHandlers();
}
