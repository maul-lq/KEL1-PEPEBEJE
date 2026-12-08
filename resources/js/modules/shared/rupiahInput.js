/**
 * Informasi File
 *
 * Penulis   : Rizlrad Fz
 * Lisensi   : GNU General Public License v3.0 (GPL-3.0)
 * Ringkasan : Menyediakan parser, pemformat ribuan/desimal Indonesia, penjaga posisi kursor, dan komponen Alpine `rupiahInput` untuk seluruh kolom nominal Rupiah.
 */

import { formatRupiahId } from './formatters.js';

/**
 * Menyisipkan titik pemisah ribuan ke string digit bilangan bulat dengan membersihkan nol di depan.
 *
 * Tujuan: menjaga konsistensi tampilan angka besar (misalnya `150000000` menjadi `150.000.000`)
 * tanpa menghilangkan angka `0` tunggal ketika pengguna memang mengetik nilai nol atau desimal `0,xx`.
 * Parameter: `{string} digits` - String yang hanya berisi karakter digit `0-9`.
 * Nilai kembali: `{string}` String bilangan bulat berformat titik ribuan atau string kosong.
 * Contoh pemanggilan: `formatThousandsInteger('00150000') // '150.000'`
 */
export function formatThousandsInteger(digits) {
    if (!digits) {
        return '';
    }

    const cleaned = String(digits).replace(/\D/g, '');
    if (!cleaned) {
        return '';
    }

    // menyisakan satu angka '0' jika seluruh karakter adalah nol agar input seperti '0,5' tetap sah.
    const normalized = cleaned.replace(/^0+(?=\d)/, '');

    return normalized.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Mengurai string nominal dari berbagai format (Indonesia, Inggris, teks berawalan `Rp`, maupun nilai DB) menjadi nilai mentah & tampilan baku.
 *
 * Tujuan: memastikan aksi tempel (paste) dari Excel, PDF, atau prefill `decimal(15,2)` dari basis data
 * selalu diterjemahkan akurat ke angka numerik standar (`150000000.50`) dan tampilan Indonesia (`150.000.000,50`).
 * Parameter: `{string|number|null|undefined} input` - Nilai nominal sumber dalam berbagai format.
 * Nilai kembali: `{{ raw: string, display: string }}` Pasangan nilai numerik murni dan string terformat Indonesia.
 * Contoh pemanggilan: `parseRupiahSmart('Rp 150.000.000,50') // { raw: '150000000.50', display: '150.000.000,50' }`
 */
export function parseRupiahSmart(input) {
    if (input === null || input === undefined) {
        return { raw: '', display: '' };
    }

    const text = String(input).trim();
    if (text === '') {
        return { raw: '', display: '' };
    }

    // saring seluruh karakter di luar digit, titik, dan koma (termasuk awalan 'Rp', spasi, dan simbol mata uang).
    const stripped = text.replace(/[^0-9.,]/g, '');
    if (!stripped) {
        return { raw: '', display: '' };
    }

    const dotMatches = stripped.match(/\./g) || [];
    const commaMatches = stripped.match(/,/g) || [];
    const lastDot = stripped.lastIndexOf('.');
    const lastComma = stripped.lastIndexOf(',');

    let decimalSep = null;

    if (dotMatches.length > 0 && commaMatches.length > 0) {
        // saat titik dan koma muncul bersamaan, pemisah yang paling kanan selalu berperan sebagai pemisah desimal.
        decimalSep = lastDot > lastComma ? '.' : ',';
    } else if (dotMatches.length === 1) {
        const afterDot = stripped.slice(lastDot + 1);
        // satu titik diikuti 1-2 digit diperlakukan sebagai desimal DB/Inggris (mis. 150000.50), sedangkan 3 digit adalah ribuan ID.
        if (afterDot.length >= 1 && afterDot.length <= 2) {
            decimalSep = '.';
        }
    } else if (commaMatches.length === 1) {
        const afterComma = stripped.slice(lastComma + 1);
        // satu koma diikuti 1-2 digit adalah desimal Indonesia (mis. 150,50); 3 digit dianggap pemisah ribuan Inggris (150,000).
        if (afterComma.length >= 1 && afterComma.length <= 2) {
            decimalSep = ',';
        }
    }

    let intDigits = '';
    let decDigits = '';

    if (decimalSep) {
        const splitIdx = stripped.lastIndexOf(decimalSep);
        intDigits = stripped.slice(0, splitIdx).replace(/\D/g, '');
        decDigits = stripped.slice(splitIdx + 1).replace(/\D/g, '').slice(0, 2);
    } else {
        intDigits = stripped.replace(/\D/g, '');
    }

    // buang bagian desimal nol murni (,00 atau ,0) saat prefill/paste agar nominal bulat tampil bersih tanpa koma.
    if (decDigits && /^0+$/.test(decDigits)) {
        decDigits = '';
    }

    if (!intDigits && !decDigits) {
        return { raw: '', display: '' };
    }

    const normalizedInt = intDigits ? intDigits.replace(/^0+(?=\d)/, '') : '0';
    const raw = decDigits ? `${normalizedInt}.${decDigits}` : normalizedInt;
    const display = decDigits
        ? `${formatThousandsInteger(normalizedInt)},${decDigits}`
        : formatThousandsInteger(normalizedInt);

    return { raw, display };
}

/**
 * Memformat angka numerik kanonik dari state atau basis data menjadi string tampilan Indonesia.
 *
 * Tujuan: menjadi fungsi ringkas bagi prefill server/Alpine supaya nilai seperti `150000000.00`
 * langsung tampil `150.000.000` dan `150000000.50` tampil `150.000.000,50`.
 * Parameter: `{string|number|null|undefined} rawValue` - Angka mentah dari state atau atribut data.
 * Nilai kembali: `{string}` String nominal terformat Indonesia atau string kosong.
 * Contoh pemanggilan: `formatCanonicalRupiah('150000000.00') // '150.000.000'`
 */
export function formatCanonicalRupiah(rawValue) {
    return parseRupiahSmart(rawValue).display;
}

/**
 * Mengurai ketikan langsung pengguna di kotak input tanpa menghapus koma desimal yang sedang diketik.
 *
 * Tujuan: menjaga pengalaman mengetik natural saat pengguna mengetik `150000,` atau `150000,0` sebelum
 * menyelesaikan digit sen, sambil tetap membatasi maksimal 2 digit di belakang koma.
 * Parameter: `{string} typedValue` - Isi teks mentah terkini dari elemen `<input>`.
 * Nilai kembali: `{{ raw: string, display: string }}` Nilai numerik aman untuk hidden input dan tampilan bertitik.
 * Contoh pemanggilan: `parseTypedRupiah('150000,5') // { raw: '150000.5', display: '150.000,5' }`
 */
export function parseTypedRupiah(typedValue) {
    if (!typedValue) {
        return { raw: '', display: '' };
    }

    // hanya terima digit 0-9 dan koma pertama sebagai pemisah desimal; titik ribuan lama dibuang sebelum diformat ulang.
    const onlyDigitsAndComma = String(typedValue).replace(/[^0-9,]/g, '');
    if (!onlyDigitsAndComma) {
        return { raw: '', display: '' };
    }

    const commaIndex = onlyDigitsAndComma.indexOf(',');
    const hasComma = commaIndex !== -1;

    let intPart = hasComma ? onlyDigitsAndComma.slice(0, commaIndex) : onlyDigitsAndComma;
    const decPart = hasComma
        ? onlyDigitsAndComma.slice(commaIndex + 1).replace(/,/g, '').slice(0, 2)
        : '';

    intPart = intPart.replace(/\D/g, '');

    if (!intPart && !hasComma) {
        return { raw: '', display: '' };
    }

    // bila pengguna langsung menekan koma di awal input, sisipkan '0' di depan agar format tetap valid ('0,').
    const normalizedInt = intPart ? intPart.replace(/^0+(?=\d)/, '') : '0';
    const formattedInt = formatThousandsInteger(normalizedInt);

    if (hasComma) {
        const display = `${formattedInt},${decPart}`;
        const raw = decPart !== '' ? `${normalizedInt}.${decPart}` : normalizedInt;
        return { raw, display };
    }

    return {
        raw: normalizedInt,
        display: formattedInt,
    };
}

/**
 * Menghitung posisi kursor baru pada teks terformat berdasarkan jumlah karakter bermakna di kiri kursor lama.
 *
 * Tujuan: mencegah kursor melompat ke akhir input ketika pengguna menyisipkan atau menghapus digit di tengah nominal.
 * Parameter: `{string} formatted` - Teks hasil pemformatan baru; `{number} meaningfulBeforeCaret` - Jumlah digit/koma sebelum kursor lama.
 * Nilai kembali: `{number}` Indeks posisi kursor yang tepat pada string `formatted`.
 * Contoh pemanggilan: `resolveCaretPosition('1.590.000', 3) // 4`
 */
function resolveCaretPosition(formatted, meaningfulBeforeCaret) {
    if (meaningfulBeforeCaret <= 0) {
        return 0;
    }

    let seen = 0;
    for (let i = 0; i < formatted.length; i += 1) {
        if (/[0-9,]/.test(formatted[i])) {
            seen += 1;
        }
        if (seen >= meaningfulBeforeCaret) {
            return i + 1;
        }
    }

    return formatted.length;
}

/**
 * Menghitung jumlah karakter bermakna (digit dan koma pertama) sebelum indeks kursor tertentu.
 *
 * Tujuan: menyediakan acuan stabil lintas pemformatan titik ribuan supaya posisi kursor tetap terjaga.
 * Parameter: `{string} text` - Nilai input sebelum diformat; `{number} caretIndex` - Posisi `selectionStart`.
 * Nilai kembali: `{number}` Jumlah karakter digit/koma di sebelah kiri kursor.
 * Contoh pemanggilan: `countMeaningfulBeforeCaret('150.000', 4) // 3`
 */
function countMeaningfulBeforeCaret(text, caretIndex) {
    const slice = String(text || '').slice(0, Math.max(0, caretIndex));
    let count = 0;
    let seenComma = false;

    for (let i = 0; i < slice.length; i += 1) {
        const ch = slice[i];
        if (ch >= '0' && ch <= '9') {
            count += 1;
        } else if (ch === ',' && !seenComma) {
            seenComma = true;
            count += 1;
        }
    }

    return count;
}

/**
 * Menyediakan komponen Alpine.js `rupiahInput` untuk memformat input nominal bertitik dan menjaga sinkronisasi nilai numerik murni.
 *
 * Tujuan: menyatukan perilaku ketik, tempel (paste), hapus melewati titik ribuan, sinkronisasi `x-modelable`,
 * pembaruan dari skrip luar (`rupiah-set`), dan validasi `min`/`max` lewat `setCustomValidity` di seluruh modul SIM-PBJ.
 * Parameter: Tidak menerima argumen (nilai awal & batas dibaca dari atribut `data-initial`, `data-min`, `data-max`).
 * Nilai kembali: `{Object}` Objek state dan handler siklus hidup untuk Alpine.js.
 * Contoh pemanggilan: `<div x-data="rupiahInput()" x-modelable="raw" x-model="hps">`
 */
export function rupiahInput() {
    let isInternalTyping = false;
    let attrObserver = null;
    let lastExternalSync = Symbol('init');

    return {
        raw: '',

        /**
         * Mengembalikan nilai numerik murni untuk dikirim lewat `<input type="hidden">` ke backend Laravel.
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: `{string}` String angka murni (misalnya `'150000000'` atau `'150000000.50'`) atau `''`.
         * Contoh pemanggilan: `<input type="hidden" :value="normalizedRaw">`
         */
        get normalizedRaw() {
            return parseRupiahSmart(this.raw).raw;
        },

        /**
         * Menginisialisasi tampilan terformat dari `raw` atau `data-initial`, memasang watcher `raw`, serta memantau perubahan `data-min`/`data-max`.
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dijalankan otomatis oleh Alpine saat komponen `<x-rupiah-input>` dimuat.
         */
        init() {
            const initialAttr = this.$el?.dataset?.initial;
            const hasRawFromModel = this.raw !== '' && this.raw !== null && this.raw !== undefined;

            if (!hasRawFromModel && initialAttr !== undefined && initialAttr !== '') {
                const parsed = parseRupiahSmart(initialAttr);
                this.raw = parsed.raw;
            }

            this.syncDisplayFromRaw(this.raw);
            this.validate();

            // memantau perubahan `raw` dari komponen induk (prefill paket/surat/modal) agar kotak tampilan ikut terformat otomatis.
            this.$watch('raw', (nextVal) => {
                if (!isInternalTyping) {
                    this.syncDisplayFromRaw(nextVal);
                }
                this.validate();
            });

            // memantau atribut reaktif `:data-min` / `:data-max` supaya pesan validitas browser langsung diperbarui saat paket berganti.
            if (typeof MutationObserver !== 'undefined' && this.$el) {
                attrObserver = new MutationObserver(() => {
                    this.validate();
                });
                attrObserver.observe(this.$el, {
                    attributes: true,
                    attributeFilter: ['data-min', 'data-max'],
                });
            }
        },

        /**
         * Melepaskan `MutationObserver` ketika elemen komponen dihapus dari DOM (misalnya baris pecahan dihapus).
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: Dipanggil otomatis oleh Alpine saat node dibongkar.
         */
        destroy() {
            if (attrObserver) {
                attrObserver.disconnect();
                attrObserver = null;
            }
        },

        /**
         * Memperbarui teks kotak tampilan sesuai nilai numerik kanonik dari `raw`.
         *
         * Parameter: `{string|number|null|undefined} val` - Nilai numerik mentah terkini.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.syncDisplayFromRaw(150000000);`
         */
        syncDisplayFromRaw(val) {
            const displayEl = this.$refs.display;
            if (!displayEl) {
                return;
            }

            const formatted = formatCanonicalRupiah(val);
            if (displayEl.value !== formatted) {
                displayEl.value = formatted;
            }
        },

        /**
         * Menerima pembaruan nominal dari luar komponen (event `rupiah-set` atau ekspresi Alpine satu arah).
         *
         * Parameter: `{string|number|null|undefined} val` - Nilai nominal baru dari skrip/state eksternal.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.setFromExternal(150000000);`
         */
        setFromExternal(val) {
            const parsed = parseRupiahSmart(val);
            isInternalTyping = false;
            this.raw = parsed.raw;
            this.syncDisplayFromRaw(parsed.raw);
            this.validate();
        },

        /**
         * Menyelaraskan nilai eksternal satu arah dari `x-effect` tanpa membuat `x-effect` melacak state `raw` internal.
         *
         * Tujuan: memastikan perubahan `selectedItem` pada halaman tracking SPA mengisi ulang input alokasi,
         * sementara ketikan manual pengguna tidak tertimpa balik oleh `x-effect`.
         * Parameter: `{string|number|null|undefined} val` - Nilai hasil evaluasi ekspresi eksternal.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `x-effect="syncExternal(selectedItem?.pagu || '')"`
         */
        syncExternal(val) {
            if (val === lastExternalSync) {
                return;
            }
            lastExternalSync = val;
            queueMicrotask(() => {
                this.setFromExternal(val);
            });
        },

        /**
         * Menangani tombol Backspace dan Delete tepat di sebelah titik ribuan agar penghapusan tidak macet pada tanda titik.
         *
         * Parameter: `{KeyboardEvent} event` - Event penekanan tombol pada kotak input tampilan.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@keydown="handleKeydown($event)"`
         */
        handleKeydown(event) {
            const el = event.target;
            if (!el || el.selectionStart === null || el.selectionStart !== el.selectionEnd) {
                return;
            }

            const pos = el.selectionStart;
            const val = el.value;

            if (event.key === 'Backspace' && pos > 0 && val[pos - 1] === '.') {
                event.preventDefault();
                // hapus digit tepat di sebelah kiri titik ribuan supaya Backspace terasa alami.
                const nextText = val.slice(0, Math.max(0, pos - 2)) + val.slice(pos);
                const targetCount = Math.max(0, countMeaningfulBeforeCaret(val, pos) - 1);
                this.applyTypedValue(el, nextText, targetCount);
            } else if (event.key === 'Delete' && pos < val.length && val[pos] === '.') {
                event.preventDefault();
                // hapus digit tepat di sebelah kanan titik ribuan saat pengguna menekan Delete sebelum titik.
                const nextText = val.slice(0, pos) + val.slice(pos + 2);
                const targetCount = countMeaningfulBeforeCaret(val, pos);
                this.applyTypedValue(el, nextText, targetCount);
            }
        },

        /**
         * Memformat nilai ketikan pengguna secara real-time sambil menjaga posisi kursor dan mengirim event `rupiah-change`.
         *
         * Parameter: `{InputEvent} event` - Event `input` dari kotak tampilan.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@input="handleInput($event)"`
         */
        handleInput(event) {
            const el = event.target;
            const caret = el.selectionStart ?? el.value.length;
            const targetCount = countMeaningfulBeforeCaret(el.value, caret);

            this.applyTypedValue(el, el.value, targetCount);
        },

        /**
         * Memproses teks hasil tempel (paste) lintas format Indonesia maupun Inggris lalu langsung memformatnya.
         *
         * Parameter: `{ClipboardEvent} event` - Event `paste` dari kotak tampilan.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@paste="handlePaste($event)"`
         */
        handlePaste(event) {
            const pasted = event.clipboardData?.getData('text');
            if (pasted === undefined || pasted === null) {
                return;
            }

            event.preventDefault();
            const el = event.target;
            const start = el.selectionStart ?? 0;
            const end = el.selectionEnd ?? el.value.length;

            // bila seluruh teks terpilih atau input kosong, uraikan penuh dengan parser cerdas lintas format.
            const isReplacingAll = start === 0 && end === el.value.length;
            const parsed = isReplacingAll
                ? parseRupiahSmart(pasted)
                : parseRupiahSmart(el.value.slice(0, start) + pasted + el.value.slice(end));

            isInternalTyping = true;
            el.value = parsed.display;
            this.raw = parsed.raw;
            this.validate();

            if (typeof el.setSelectionRange === 'function') {
                const caretPos = parsed.display.length;
                el.setSelectionRange(caretPos, caretPos);
            }

            this.$nextTick(() => {
                isInternalTyping = false;
                this.$dispatch('rupiah-change', { value: this.raw });
            });
        },

        /**
         * Merapikan koma menggantung atau desimal `,00` ketika fokus meninggalkan kotak input.
         *
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `@blur="handleBlur()"`
         */
        handleBlur() {
            const parsed = parseRupiahSmart(this.raw);
            isInternalTyping = true;
            this.raw = parsed.raw;
            this.syncDisplayFromRaw(parsed.raw);
            this.validate();

            this.$nextTick(() => {
                isInternalTyping = false;
            });
        },

        /**
         * Menerapkan hasil parsing ketikan ke DOM, memperbarui `raw`, mengatur ulang kursor, dan memicu `rupiah-change`.
         *
         * Parameter: `{HTMLInputElement} el` - Elemen input tampilan; `{string} nextText` - Teks mentah baru; `{number} targetCount` - Target karakter bermakna di kiri kursor.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.applyTypedValue(el, el.value, targetCount);`
         */
        applyTypedValue(el, nextText, targetCount) {
            const parsed = parseTypedRupiah(nextText);
            isInternalTyping = true;
            el.value = parsed.display;
            this.raw = parsed.raw;
            this.validate();

            if (typeof el.setSelectionRange === 'function') {
                const nextCaret = resolveCaretPosition(parsed.display, targetCount);
                el.setSelectionRange(nextCaret, nextCaret);
            }

            // tunggu satu tick agar binding x-modelable ke state induk sudah sinkron sebelum handler @rupiah-change dijalankan.
            this.$nextTick(() => {
                isInternalTyping = false;
                this.$dispatch('rupiah-change', { value: this.raw });
            });
        },

        /**
         * Menegakkan batas bawah (`data-min`) dan batas atas (`data-max`) pada kotak tampilan lewat `setCustomValidity`.
         *
         * Tujuan: menggantikan validasi bawaan `min`/`max` milik `type="number"` yang tidak berlaku pada `type="text"`
         * agar batas seperti Rp 50.000.000 Belanja Langsung, batas HPS SPK, dan batas nilai kontrak tetap aktif di browser.
         * Parameter: Tidak menerima argumen.
         * Nilai kembali: Tidak mengembalikan nilai.
         * Contoh pemanggilan: `this.validate();`
         */
        validate() {
            const displayEl = this.$refs.display;
            if (!displayEl || typeof displayEl.setCustomValidity !== 'function') {
                return;
            }

            const rawStr = this.normalizedRaw;
            if (rawStr === '') {
                // kosongkan pesan kustom agar atribut required bawaan HTML tetap mengambil alih saat field wajib belum diisi.
                displayEl.setCustomValidity('');
                return;
            }

            const num = parseFloat(rawStr);
            if (Number.isNaN(num)) {
                displayEl.setCustomValidity('Masukkan nominal angka yang valid.');
                return;
            }

            const minAttr = this.$el?.dataset?.min;
            const maxAttr = this.$el?.dataset?.max;
            const minVal = minAttr !== undefined && minAttr !== '' ? parseFloat(minAttr) : null;
            const maxVal = maxAttr !== undefined && maxAttr !== '' ? parseFloat(maxAttr) : null;

            if (minVal !== null && !Number.isNaN(minVal) && num < minVal) {
                displayEl.setCustomValidity(`Minimal ${formatRupiahId(minVal)}.`);
                return;
            }

            if (maxVal !== null && !Number.isNaN(maxVal) && maxVal > 0 && num > maxVal) {
                displayEl.setCustomValidity(`Maksimal ${formatRupiahId(maxVal)}.`);
                return;
            }

            displayEl.setCustomValidity('');
        },
    };
}
