/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul komponen Alpine `desktopNotificationManager` untuk polling latar notifikasi terbaru, kursor ID localStorage per pengguna, dan antrean toast layar.
 */

import { redirectToLoginOnSessionEnd } from '../layout/app.js';
import {
    displayNativeBrowserNotification,
    isBrowserNotificationSupported,
    requestDirectNotificationPermission,
} from './nativeNotificationApi.js';

/**
 * Mengelola polling notifikasi latar belakang, antrean toast in-app, dan notifikasi native OS.
 *
 * Tujuan: memisahkan kursor ID notifikasi per akun di `localStorage` dan memberi throttle
 * minimal 5 detik per permintaan agar tab browser ganda maupun fokus ulang tidak membanjiri server.
 * Parameter: Tidak menerima argumen (identitas akun dibaca dari `this.$el.dataset.userId`).
 * Nilai kembali: Objek state dan method pengelola notifikasi real-time untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="desktopNotificationManager()" data-user-id="{{ Auth::id() }}">`
 */
export function desktopNotificationManager() {
    return {
        userId: 'guest',
        supported: isBrowserNotificationSupported(),
        permission: isBrowserNotificationSupported() ? Notification.permission : 'denied',
        showBanner: false,
        inAppToasts: [],
        seenToastIds: new Set(),

        /**
         * Memeriksa izin notifikasi browser, mendaftarkan Service Worker, dan menyalakan poller.
         */
        init() {
            this.userId = this.$el?.dataset?.userId || 'guest';
            this.supported = isBrowserNotificationSupported();

            if (this.supported) {
                this.permission = Notification.permission;
                const dismissKey = `simpbj_os_notif_dismissed_${this.userId}`;
                if (this.permission === 'default' && !localStorage.getItem(dismissKey)) {
                    this.showBanner = true;
                }
            }

            window.addEventListener('simpbj-permission-changed', (event) => {
                if (event.detail?.permission) {
                    this.permission = event.detail.permission;
                    this.showBanner = false;
                }
            });

            if (this.supported && 'serviceWorker' in navigator) {
                navigator.serviceWorker.register('/sw.js', { scope: '/' }).catch((err) => {
                    console.warn('Gagal mendaftarkan Service Worker SIM-PBJ:', err);
                });
            }

            this.startPolling();
        },

        /**
         * Meminta izin notifikasi native browser kepada pengguna secara langsung dan mengirim notifikasi uji bila disetujui.
         */
        async requestPermission() {
            await requestDirectNotificationPermission((perm) => {
                this.permission = perm;
                this.showBanner = false;
            });
        },

        /**
         * Menyimpan status penutupan banner izin notifikasi per user ke `localStorage`.
         */
        dismissBanner() {
            localStorage.setItem(`simpbj_os_notif_dismissed_${this.userId}`, 'true');
            this.showBanner = false;
        },

        /**
         * Menambahkan item notifikasi baru ke tumpukan toast di sudut layar secara unik (deduplikasi).
         */
        pushToast(item) {
            // mengecek seenToastIds untuk menjamin notifikasi dengan ID yang sama tidak muncul dua kali.
            if (!item || !item.id || this.seenToastIds.has(item.id)) {
                return;
            }
            this.seenToastIds.add(item.id);

            const toast = {
                id: item.id,
                judul: item.judul || 'Pemberitahuan Baru',
                pesan: item.pesan || '',
                referensi: item.referensi || '',
                badge: item.badge || 'Pengingat',
                action_url: item.action_url || '/notifikasi',
                action_label: item.action_label || 'Buka',
            };

            this.inAppToasts.unshift(toast);
            if (this.inAppToasts.length > 4) {
                this.inAppToasts = this.inAppToasts.slice(0, 4);
            }

            setTimeout(() => {
                this.dismissToast(toast.id);
            }, 9000);
        },

        /**
         * Menghapus satu toast dari daftar tampilan berdasarkan ID notifikasi.
         */
        dismissToast(toastId) {
            this.inAppToasts = this.inAppToasts.filter((t) => t.id !== toastId);
        },

        /**
         * Memulai polling periodik 20 detik sekali beserta sinkronisasi saat tab kembali aktif.
         */
        startPolling() {
            if (window.__simpbjNotifPollerStartedForUser === this.userId) {
                return;
            }
            window.__simpbjNotifPollerStartedForUser = this.userId;

            if (window.__simpbjNotifPollerTimer) {
                clearInterval(window.__simpbjNotifPollerTimer);
            }

            const cursorKey = `simpbj_last_notified_id_${this.userId}`;
            let lastCheckAt = 0;

            const dispatchItemAlerts = (items) => {
                items.forEach((item) => {
                    this.pushToast(item);

                    if (isBrowserNotificationSupported() && Notification.permission === 'granted') {
                        this.showNativeAlert(
                            item.judul || 'SIM-PBJ: Notifikasi Pengadaan',
                            item.pesan + (item.referensi ? ` (${item.referensi})` : ''),
                            item.action_url || '/notifikasi',
                            item.id
                        );
                    }
                });
            };

            const checkNewAlerts = () => {
                const now = Date.now();
                // memasang jeda minimum 5 detik supaya trigger berdekatan dari visibilitychange tidak memukul API dua kali.
                if (now - lastCheckAt < 5000) {
                    return;
                }
                lastCheckAt = now;

                const savedCursorRaw = localStorage.getItem(cursorKey);
                const hasCursor = savedCursorRaw !== null && !Number.isNaN(parseInt(savedCursorRaw, 10));
                let lastSeenId = hasCursor ? parseInt(savedCursorRaw, 10) : 0;

                const query = hasCursor ? `?since_id=${lastSeenId}` : '';

                fetch(`/api/notifikasi-terbaru${query}`, {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                })
                    .then(async (res) => {
                        // menghentikan polling dan mengalihkan ke halaman masuk saat sesi berakhir atau akun dinonaktifkan (401).
                        if (res.status === 401) {
                            const expiredPayload = await res.json().catch(() => null);
                            redirectToLoginOnSessionEnd(expiredPayload?.redirect);
                            return null;
                        }
                        return res.json();
                    })
                    .then((payload) => {
                        if (!payload || payload.status !== 'success') {
                            return;
                        }

                        if (!hasCursor) {
                            // memicu toast & notifikasi OS untuk maksimal 3 item belum dibaca terbaru agar notifikasi sebelum tab terbuka tetap tersampaikan.
                            const unreadRecent = Array.isArray(payload.recent)
                                ? payload.recent.filter((item) => !item.is_read).slice(0, 3).reverse()
                                : [];

                            if (unreadRecent.length > 0) {
                                dispatchItemAlerts(unreadRecent);
                            }

                            const initialCursor = Number(payload.latest_id || 0);
                            localStorage.setItem(cursorKey, String(initialCursor));
                        } else if (Array.isArray(payload.data) && payload.data.length > 0) {
                            dispatchItemAlerts(payload.data);

                            payload.data.forEach((item) => {
                                if (item.id > lastSeenId) {
                                    lastSeenId = item.id;
                                }
                            });
                            localStorage.setItem(cursorKey, String(lastSeenId));
                        }

                        window.dispatchEvent(new CustomEvent('simpbj-notifications-synced', { detail: payload }));
                    })
                    .catch(() => {});
            };

            setTimeout(checkNewAlerts, 2000);
            window.__simpbjNotifPollerTimer = setInterval(checkNewAlerts, 20000);

            document.addEventListener('visibilitychange', () => {
                if (!document.hidden && Date.now() - lastCheckAt > 5000) {
                    checkNewAlerts();
                }
            });
        },

        /**
         * Menampilkan notifikasi desktop OS melalui Service Worker atau fallback API Notification langsung.
         */
        showNativeAlert(title, body, url, tagId = '') {
            void displayNativeBrowserNotification(title, body, url, tagId);
        },
    };
}
