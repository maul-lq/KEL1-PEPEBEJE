/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul kontrol UI Alpine `browserNotificationControl` untuk menampilkan status izin Web Notification dan memicu prompt permintaan izin langsung pada halaman notifikasi.
 */

import { isBrowserNotificationSupported, requestDirectNotificationPermission } from './nativeNotificationApi.js';

/**
 * Menyediakan kontrol UI untuk menampilkan status izin dan memicu permintaan izin notifikasi browser langsung.
 *
 * Tujuan: memanggil `Notification.requestPermission()` secara sinkron di dalam aksi klik pengguna
 * serta mendeteksi konteks asal tidak aman agar pesan status akurat di seluruh browser.
 * Parameter: Tidak menerima argumen.
 * Nilai kembali: Objek state `supported`, `secureContext`, `permission`, dan method `activate()` untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="browserNotificationControl()">`
 */
export function browserNotificationControl() {
    const secureContext = window.isSecureContext !== false;

    return {
        secureContext,
        supported: typeof Notification !== 'undefined' && secureContext,
        permission: isBrowserNotificationSupported() ? Notification.permission : 'unsupported',

        /**
         * Mendengarkan pembaruan status izin notifikasi agar label tombol UI ikut berubah seketika.
         */
        init() {
            window.addEventListener('simpbj-permission-changed', (e) => {
                if (e.detail?.permission) {
                    this.permission = e.detail.permission;
                }
            });
        },

        /**
         * Meminta izin notifikasi secara langsung di konteks klik pengguna agar tidak diblokir browser.
         */
        async activate() {
            if (!this.supported) {
                return;
            }

            await requestDirectNotificationPermission((perm) => {
                this.permission = perm;
            });
        },
    };
}
