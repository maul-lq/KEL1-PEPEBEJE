/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul pembantu rendah Web Notification API & Service Worker untuk menampilkan notifikasi desktop OS dengan fallback aman serta meminta izin pengguna.
 */

/**
 * Memeriksa apakah peramban mendukung Web Notification pada konteks asal aman (localhost atau HTTPS).
 *
 * Tujuan: mencegah tombol izin notifikasi tampak aktif namun gagal diam-diam saat halaman dibuka melalui IP LAN HTTP.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: `{boolean}` Bernilai true jika API Notification tersedia dan berjalan di konteks aman.
 * Contoh pemanggilan: `if (isBrowserNotificationSupported()) { ... }`
 */
export function isBrowserNotificationSupported() {
    return typeof Notification !== 'undefined' && window.isSecureContext !== false;
}

const NOTIFICATION_ICON_URL = '/images/notification-icon.png';
const SW_READY_TIMEOUT_MS = 1500;

/**
 * Mengambil registrasi Service Worker yang aktif tanpa pernah menggantung selamanya apabila SW belum siap.
 *
 * Tujuan: menghindari kebuntuan `await navigator.serviceWorker.ready` (yang tidak pernah selesai jika `/sw.js`
 * gagal registrasi atau tertunda) sehingga fallback `new Notification(...)` langsung mengambil alih.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: `{Promise<ServiceWorkerRegistration|null>}` Registrasi SW aktif atau `null` bila melebihi batas waktu.
 * Contoh pemanggilan: `const reg = await resolveActiveServiceWorkerRegistration();`
 */
async function resolveActiveServiceWorkerRegistration() {
    if (!('serviceWorker' in navigator)) {
        return null;
    }

    try {
        const existing = await navigator.serviceWorker.getRegistration('/');
        if (existing && existing.active && typeof existing.showNotification === 'function') {
            return existing;
        }

        // memberi batas waktu tunggu 1,5 detik pada serviceWorker.ready agar kegagalan SW tidak membekukan notifikasi browser.
        const readyReg = await Promise.race([
            navigator.serviceWorker.ready,
            new Promise((resolve) => setTimeout(() => resolve(null), SW_READY_TIMEOUT_MS)),
        ]);

        if (readyReg && readyReg.active && typeof readyReg.showNotification === 'function') {
            return readyReg;
        }
    } catch (swError) {
        // mengembalikan null supaya pemanggil jatuh aman ke konstruktor Notification standar.
    }

    return null;
}

/**
 * Mengirimkan notifikasi sistem operasi melalui Service Worker beserta fallback otomatis ke Notification API standar.
 *
 * Tujuan: memakai ikon PNG ringan 128px (`/images/notification-icon.png`) agar sistem operasi Windows/Chrome
 * tidak menolak ikon berukuran besar, serta memastikan kegagalan/hang Service Worker tetap jatuh ke `new Notification`.
 * Parameter: `{string} title`, `{string} body`, `{string} [url='/notifikasi']`, `{string|number} [tagSuffix]`.
 * Nilai kembali: `{Promise<void>}` Promise pengiriman notifikasi OS.
 * Contoh pemanggilan: `await displayNativeBrowserNotification('Judul', 'Isi pesan', '/notifikasi', 15);`
 */
export async function displayNativeBrowserNotification(title, body, url = '/notifikasi', tagSuffix = '') {
    if (!isBrowserNotificationSupported() || Notification.permission !== 'granted') {
        return;
    }

    const uniqueId = tagSuffix || `${Date.now()}-${Math.random().toString(36).slice(2, 7)}`;
    const targetUrl = url || '/notifikasi';
    const tag = `simpbj-notif-${uniqueId}`;

    const swOptions = {
        body,
        icon: NOTIFICATION_ICON_URL,
        badge: NOTIFICATION_ICON_URL,
        data: { url: targetUrl },
        tag,
        renotify: true,
    };

    const registration = await resolveActiveServiceWorkerRegistration();
    if (registration) {
        try {
            await registration.showNotification(title, swOptions);
            return;
        } catch (swError) {
            // melanjutkan ke fallback Notification() langsung bila Service Worker menolak opsi ikon/badge.
        }
    }

    try {
        const notif = new Notification(title, {
            body,
            icon: NOTIFICATION_ICON_URL,
            data: { url: targetUrl },
            tag,
        });
        notif.onclick = function () {
            window.focus();
            window.location.href = targetUrl;
        };
    } catch (directError) {
        try {
            // mencoba ulang tanpa ikon apabila sistem operasi menolak pemuatan ikon pada konstruktor langsung.
            const plainNotif = new Notification(title, { body, tag });
            plainNotif.onclick = function () {
                window.focus();
                window.location.href = targetUrl;
            };
        } catch (fallbackError) {
            console.warn('Gagal menampilkan notifikasi browser OS:', fallbackError);
        }
    }
}

/**
 * Meminta izin notifikasi peramban langsung pada konteks klik pengguna agar diterima oleh Firefox dan Chrome.
 *
 * Tujuan: menjaga keabsahan user-gesture saat memanggil `Notification.requestPermission()`, menyiarkan
 * status izin baru ke seluruh komponen UI, dan mengirim satu notifikasi uji begitu izin diberikan.
 * Parameter: `{Function} [onPermissionResolved]` - Callback opsional penerima nilai permission baru.
 * Nilai kembali: `{Promise<string|null>}` Status izin (`granted`, `denied`, `default`) atau null bila tidak didukung.
 * Contoh pemanggilan: `await requestDirectNotificationPermission((perm) => { this.permission = perm; });`
 */
export async function requestDirectNotificationPermission(onPermissionResolved) {
    if (!isBrowserNotificationSupported()) {
        return null;
    }

    try {
        const permission = await Notification.requestPermission();
        if (typeof onPermissionResolved === 'function') {
            onPermissionResolved(permission);
        }

        window.dispatchEvent(new CustomEvent('simpbj-permission-changed', { detail: { permission } }));

        if (permission === 'granted') {
            await displayNativeBrowserNotification(
                'SIM-PBJ Politeknik Negeri Jakarta',
                'Notifikasi browser aktif! Anda akan menerima pemberitahuan pengadaan secara langsung.',
                '/notifikasi',
                `welcome-${Date.now()}`
            );
        }

        return permission;
    } catch (error) {
        console.warn('Gagal meminta izin notifikasi browser:', error);
        return null;
    }
}
