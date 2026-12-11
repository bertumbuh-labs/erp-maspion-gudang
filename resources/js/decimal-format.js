/*
 * Fungsi murni untuk kolom isian angka berformat Indonesia (1.245,5).
 *
 * Tampilan di kolom memakai titik untuk ribuan dan koma untuk desimal. Nilai yang dikirim ke server
 * selalu "nilai mentah": angka polos dengan titik desimal ("1245.5"). Berkas ini tidak menyentuh DOM,
 * jadi bisa diuji dengan `node --test tests/js`.
 */

/** Tambahkan titik pemisah ribuan pada deretan angka: "1245678" menjadi "1.245.678". */
export function groupThousands(digits) {
    return digits.replace(/\B(?=(\d{3})+(?!\d))/g, '.');
}

/**
 * Rapikan teks yang sedang diketik. Titik dianggap pemisah ribuan lama dan dibuang, jadi titik yang
 * baru diketik harus sudah diubah menjadi koma oleh pemanggil.
 *
 * @param {string} text
 * @param {{decimals?: number, negative?: boolean}} options decimals = jumlah angka desimal maksimum (0 = bilangan bulat)
 * @returns {{display: string, raw: string}} display untuk kolom, raw untuk server ('' bila belum ada angka)
 */
export function parseTyping(text, { decimals = 6, negative = true } = {}) {
    const value = String(text ?? '').replace(/[\s\u00a0]/g, '').replace(/\u2212/g, '-');
    const isNegative = negative && value.startsWith('-');
    const allowsFraction = decimals > 0;

    const [head, ...tail] = value.split(',');
    const hasComma = allowsFraction && tail.length > 0;

    const integerDigits = (allowsFraction ? head : value).replace(/\D/g, '').replace(/^0+(?=\d)/, '');
    const fraction = hasComma ? tail.join('').replace(/\D/g, '').slice(0, decimals) : '';
    const integer = integerDigits === '' && hasComma ? '0' : integerDigits;

    const sign = isNegative ? '-' : '';

    return {
        display: sign + groupThousands(integer) + (hasComma ? ',' + fraction : ''),
        raw: integer === '' ? '' : sign + integer + (fraction !== '' ? '.' + fraction : ''),
    };
}

/**
 * Nilai dari server (mis. "1245.500" atau 1245.5) menjadi teks tampilan ("1.245,5").
 * Nilai yang tidak dikenali dikembalikan apa adanya supaya tidak ada data yang diam-diam berubah.
 *
 * @param {string|number|null|undefined} raw
 * @param {number} decimals
 */
export function formatRaw(raw, decimals = 6) {
    if (raw === null || raw === undefined || raw === '') {
        return '';
    }

    let text = String(raw).trim();

    if (/e/i.test(text) && Number.isFinite(Number(text))) {
        text = Number(text).toFixed(Math.min(Math.max(decimals, 0), 20));
    }

    const match = /^(-?)(\d+)(?:\.(\d+))?$/.exec(text);

    if (match === null) {
        return text;
    }

    const [, sign, integer, fraction = ''] = match;
    const trimmed = fraction.replace(/0+$/, '');

    return sign + groupThousands(integer.replace(/^0+(?=\d)/, '')) + (trimmed !== '' ? ',' + trimmed : '');
}

/** Apakah dua nilai mentah menyatakan angka yang sama ('' hanya sama dengan ''). */
export function sameNumber(a, b) {
    const left = a === null || a === undefined ? '' : String(a).trim();
    const right = b === null || b === undefined ? '' : String(b).trim();

    if (left === '' || right === '') {
        return left === right;
    }

    return Number(left) === Number(right);
}

/** Banyaknya angka dan koma di sebelah kiri kursor. Titik ribuan tidak dihitung. */
export function significantBefore(text, caret) {
    return (text.slice(0, caret).match(/[\d,]/g) ?? []).length;
}

/** Posisi kursor di teks baru setelah `count` angka/koma pertama. */
export function caretFor(display, count, hadMinus = false) {
    if (count <= 0) {
        return hadMinus && display.startsWith('-') ? 1 : 0;
    }

    let seen = 0;

    for (let index = 0; index < display.length; index++) {
        if (/[\d,]/.test(display[index])) {
            seen++;

            if (seen === count) {
                return index + 1;
            }
        }
    }

    return display.length;
}

/**
 * Teks hasil tempel (paste) menjadi teks berformat Indonesia tanpa titik ribuan ("1245,5").
 * Mengembalikan null bila teksnya mengandung karakter selain angka, titik, koma, dan minus.
 *
 * Aturan: bila ada titik dan koma, yang terakhir adalah desimal. Satu koma = desimal. Beberapa
 * titik = ribuan. Satu titik diikuti tepat 3 angka (dengan 1-3 angka di depannya, bukan 0) = ribuan,
 * selain itu desimal.
 */
export function canonicalizePaste(text) {
    const value = String(text ?? '').replace(/[\s\u00a0]/g, '').replace(/\u2212/g, '-');

    if (value === '' || /[^\d.,-]/.test(value)) {
        return null;
    }

    const dots = (value.match(/\./g) ?? []).length;
    const commas = (value.match(/,/g) ?? []).length;
    let decimalMark = null;

    if (dots > 0 && commas > 0) {
        decimalMark = value.lastIndexOf('.') > value.lastIndexOf(',') ? '.' : ',';
    } else if (commas > 0) {
        decimalMark = commas === 1 ? ',' : null;
    } else if (dots === 1) {
        const looksLikeThousands = /^-?[1-9]\d{0,2}\.\d{3}$/.test(value);
        decimalMark = looksLikeThousands ? null : '.';
    }

    if (decimalMark === null) {
        return value.replace(/[.,]/g, '');
    }

    const at = value.lastIndexOf(decimalMark);

    return value.slice(0, at).replace(/[.,]/g, '') + ',' + value.slice(at + 1).replace(/[.,]/g, '');
}
