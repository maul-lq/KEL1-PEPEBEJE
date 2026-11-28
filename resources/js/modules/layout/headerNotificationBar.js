/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Modul komponen Alpine `headerNotificationBar` untuk mengatur lonceng notifikasi pop-over, tab belum dibaca, dan menu profil di top bar.
 */

import { redirectToLoginOnSessionEnd } from './appShell.js';

/**
 * Mengelola menu dropdown lonceng notifikasi, tab belum dibaca, dan dropdown profil header.
 *
 * Tujuan: memastikan menu notifikasi dan menu profil saling menutup satu sama lain serta
 * tersinkron secara real-time setiap ada pembaruan dari event `simpbj-notifications-synced`.
 * Parameter: Tidak menerima argumen (data awal dibaca dari atribut `data-unread-count` & `data-initial-items`).
 * Nilai kembali: Objek state, getter, dan handler AJAX notifikasi header untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="headerNotificationBar()">`
 */
export function headerNotificationBar() {
    return {
        openNotif: false,
        openProfile: false,
        notifTab: 'semua',
        unreadCount: 0,
        recentItems: [],

        /**
         * Menginisialisasi hitungan notifikasi belum dibaca, daftar awal, dan listener sinkronisasi.
         */
        init() {
            this.unreadCount = parseInt(this.$el.dataset.unreadCount || '0', 10) || 0;
            try {
                const raw = this.$el.dataset.initialItems || '[]';
                const parsed = JSON.parse(raw);
                this.recentItems = Array.isArray(parsed) ? parsed : [];
            } catch (e) {
                // memakai fallback array kosong bila payload SSR terpotong atau tidak valid JSON.
                this.recentItems = [];
            }

            window.addEventListener('simpbj-notifications-synced', (event) => {
                this.applyPayload(event.detail);
            });
        },

        /**
         * Menyaring daftar notifikasi header berdasarkan tab aktif (`semua` atau `belum_dibaca`).
         */
        get displayedItems() {
            if (this.notifTab === 'belum_dibaca') {
                return this.recentItems.filter((item) => !item.is_read);
            }
            return this.recentItems;
        },

        /**
         * Menerapkan payload sinkronisasi notifikasi ke badge angka dan daftar item header.
         */
        applyPayload(payload) {
            if (!payload || payload.status !== 'success') {
                return;
            }
            if (typeof payload.unread_count === 'number') {
                this.unreadCount = payload.unread_count;
            }
            if (Array.isArray(payload.recent)) {
                this.recentItems = payload.recent;
            }
        },

        /**
         * Membuka atau menutup panel notifikasi sambil otomatis menutup menu profil.
         */
        toggleNotif() {
            this.openNotif = !this.openNotif;
            if (this.openNotif) {
                this.openProfile = false;
            }
        },

        /**
         * Membuka atau menutup menu dropdown profil sambil menutup panel notifikasi.
         */
        toggleProfile() {
            this.openProfile = !this.openProfile;
            if (this.openProfile) {
                this.openNotif = false;
            }
        },

        /**
         * Menutup paksa menu notifikasi dan menu profil sekaligus.
         */
        closeMenus() {
            this.openNotif = false;
            this.openProfile = false;
        },

        /**
         * Mengambil daftar notifikasi terbaru secara asinkron dari server menggunakan kredensial sesi.
         */
        async fetchTerbaru() {
            try {
                const res = await fetch('/api/notifikasi-terbaru', {
                    credentials: 'same-origin',
                    headers: { Accept: 'application/json' },
                });
                if (res.status === 401) {
                    const expiredPayload = await res.json().catch(() => null);
                    redirectToLoginOnSessionEnd(expiredPayload?.redirect);
                    return;
                }
                if (!res.ok) {
                    return;
                }
                const data = await res.json();
                this.applyPayload(data);
            } catch (err) {
                // mengabaikan error jaringan sesaat pada polling latar belakang agar tidak mengganggu pengalaman pengguna.
            }
        },
    };
}
