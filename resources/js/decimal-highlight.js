/*
 * Memberi warna pada koma desimal dan angka di belakangnya (",5" pada "4,5"), supaya mudah dibedakan
 * dari titik pemisah ribuan di layar kecil. Memakai CSS Custom Highlight API: teks di halaman tidak
 * diubah, jadi aman terhadap pembaruan Livewire. Browser tanpa API ini tetap menampilkan angka biasa.
 *
 * Warna ada di `::highlight(decimal-part)` pada resources/css/app.css.
 */

const NAME = 'decimal-part';
const DECIMAL = /(?<=\d),\d+/g;
const SKIPPED = new Set(['SCRIPT', 'STYLE', 'TEXTAREA', 'INPUT', 'SELECT', 'OPTION', 'NOSCRIPT', 'CODE', 'PRE']);

function supported() {
    return typeof Highlight !== 'undefined' && 'highlights' in CSS;
}

function isSkipped(node) {
    for (let element = node.parentElement; element !== null; element = element.parentElement) {
        if (SKIPPED.has(element.tagName) || element.hasAttribute('data-no-decimal-highlight') || element.isContentEditable) {
            return true;
        }
    }

    return false;
}

function collect() {
    const highlight = new Highlight();
    const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
        const text = node.nodeValue;

        if (!text.includes(',') || isSkipped(node)) {
            continue;
        }

        for (const match of text.matchAll(DECIMAL)) {
            const range = new Range();
            range.setStart(node, match.index);
            range.setEnd(node, match.index + match[0].length);
            highlight.add(range);
        }
    }

    CSS.highlights.set(NAME, highlight);
}

if (supported()) {
    let scheduled = false;

    const schedule = () => {
        if (scheduled) {
            return;
        }

        scheduled = true;
        requestAnimationFrame(() => {
            scheduled = false;
            collect();
        });
    };

    const start = () => {
        collect();
        new MutationObserver(schedule).observe(document.body, { childList: true, characterData: true, subtree: true });
    };

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', start);
    } else {
        start();
    }
}
