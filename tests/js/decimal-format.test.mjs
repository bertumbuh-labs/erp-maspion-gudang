import assert from 'node:assert/strict';
import { test } from 'node:test';
import { canonicalizePaste, caretFor, formatRaw, groupThousands, parseTyping, sameNumber, significantBefore } from '../../resources/js/decimal-format.js';

test('groupThousands memakai titik', () => {
    assert.equal(groupThousands('1'), '1');
    assert.equal(groupThousands('1234'), '1.234');
    assert.equal(groupThousands('1245678'), '1.245.678');
    assert.equal(groupThousands('123456'), '123.456');
});

test('parseTyping memformat sambil mengetik dan mengeluarkan nilai mentah', () => {
    const cases = [
        ['1245', '1.245', '1245'],
        ['1245,5', '1.245,5', '1245.5'],
        ['1.245,50', '1.245,50', '1245.50'],
        ['12,', '12,', '12'],
        [',5', '0,5', '0.5'],
        [',', '0,', '0'],
        ['007', '7', '7'],
        ['0,007', '0,007', '0.007'],
        ['', '', ''],
        ['-', '-', ''],
        ['-12,5', '-12,5', '-12.5'],
        ['\u221212', '-12', '-12'],
        ['1,2,3', '1,23', '1.23'],
        ['abc', '', ''],
        ['12a3', '123', '123'],
    ];

    for (const [input, display, raw] of cases) {
        assert.deepEqual(parseTyping(input), { display, raw }, `input ${JSON.stringify(input)}`);
    }
});

test('parseTyping menolak minus bila tidak boleh negatif dan memotong desimal', () => {
    assert.deepEqual(parseTyping('-5', { negative: false }), { display: '5', raw: '5' });
    assert.deepEqual(parseTyping('1,23456', { decimals: 3 }), { display: '1,234', raw: '1.234' });
});

test('parseTyping untuk bilangan bulat tidak menerima koma', () => {
    assert.deepEqual(parseTyping('1.200', { decimals: 0 }), { display: '1.200', raw: '1200' });
    assert.deepEqual(parseTyping('12,5', { decimals: 0 }), { display: '125', raw: '125' });
    assert.deepEqual(parseTyping(',', { decimals: 0 }), { display: '', raw: '' });
});

test('formatRaw mengubah nilai server menjadi tampilan Indonesia', () => {
    assert.equal(formatRaw('1245.5'), '1.245,5');
    assert.equal(formatRaw('1245.500'), '1.245,5');
    assert.equal(formatRaw(1245.5), '1.245,5');
    assert.equal(formatRaw('1245.000'), '1.245');
    assert.equal(formatRaw('0.007'), '0,007');
    assert.equal(formatRaw('-1200'), '-1.200');
    assert.equal(formatRaw('1.0E-5', 6), '0,00001');
    assert.equal(formatRaw(null), '');
    assert.equal(formatRaw(undefined), '');
    assert.equal(formatRaw(''), '');
    assert.equal(formatRaw('bukan angka'), 'bukan angka');
});

test('parseTyping dan formatRaw saling kembali ke nilai yang sama', () => {
    for (const raw of ['0', '5', '1245', '1245.5', '0.007', '-3.25', '99999999', '123456.789']) {
        assert.equal(parseTyping(formatRaw(raw)).raw, raw);
    }
});

test('sameNumber membandingkan angka, bukan teks', () => {
    assert.equal(sameNumber('12.50', 12.5), true);
    assert.equal(sameNumber('', null), true);
    assert.equal(sameNumber('0', ''), false);
    assert.equal(sameNumber('12', '13'), false);
});

test('posisi kursor mengikuti angka, bukan titik ribuan', () => {
    // Pada "1.234", ketik "5" setelah "1.2": teksnya "1.253 4" menjadi "1.2534", kursor tetap setelah angka ke-3.
    const text = '1.25' + '34';
    const caret = 4; // setelah "1.25"
    const parsed = parseTyping(text);
    assert.equal(parsed.display, '12.534');
    assert.equal(caretFor(parsed.display, significantBefore(text, caret)), 4); // "12.5|34"
    assert.equal(caretFor('1.245', 0), 0);
    assert.equal(caretFor('-1.245', 0, true), 1);
    assert.equal(caretFor('7', 3), 1);
});

test('tempel: teks Inggris maupun Indonesia dibaca dengan benar', () => {
    const cases = [
        ['1.245,5', '1245,5'],
        ['1,245.5', '1245,5'],
        ['1245,5', '1245,5'],
        ['1245.5', '1245,5'],
        ['1.245', '1245'],
        ['12.345.678', '12345678'],
        ['0.125', '0,125'],
        ['12,5', '12,5'],
        ['1,234,567', '1234567'],
        [' 1 245 ', '1245'],
        ['-12,5', '-12,5'],
    ];

    for (const [input, expected] of cases) {
        assert.equal(canonicalizePaste(input), expected, `tempel ${JSON.stringify(input)}`);
    }

    assert.equal(canonicalizePaste('12 kg'), null);
    assert.equal(canonicalizePaste('abc'), null);
    assert.equal(canonicalizePaste(''), null);
});
