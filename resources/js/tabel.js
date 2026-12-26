const PEMILIH = '.content-page table.table, dialog table.table';

function beriLabel(tabel) {
    const baris = tabel.tHead?.rows;
    if (!baris?.length || tabel.tHead.querySelector('[rowspan]')) return;
    const judul = [...baris[baris.length - 1].cells].flatMap((sel) => Array(sel.colSpan).fill(sel.textContent.trim()));
    [...tabel.tBodies].forEach((badan) => [...badan.rows].forEach((deret) => {
        let kolom = 0;
        [...deret.cells].forEach((sel) => {
            if (sel.colSpan === 1 && judul[kolom] && !sel.hasAttribute('data-label')) sel.setAttribute('data-label', judul[kolom]);
            kolom += sel.colSpan;
        });
    }));
}

const terjepit = (tabel) => [...tabel.tBodies].some((badan) => [...badan.rows].slice(0, 10)
    .some((deret) => [...deret.cells].some((sel) => sel.colSpan === 1 && sel.offsetWidth < 110 && sel.offsetHeight > 96)));

function tandaiTeksPanjang(tabel) {
    [...tabel.tBodies].forEach((badan) => [...badan.rows].forEach((deret) => [...deret.cells].forEach((sel) => {
        const teks = sel.textContent.trim().replace(/\s+/g, ' ');
        const panjang = sel.colSpan === 1 && !sel.querySelector('dl') ? teks.length : 0;
        sel.classList.toggle('teks-sangat-panjang', panjang > 120);
        sel.classList.toggle('teks-panjang', panjang > 40 && panjang <= 120);
        sel.classList.toggle('teks-sedang', panjang > 18 && panjang <= 40 && teks.includes(' '));
    })));
}

function tandaiKode(tabel) {
    [...tabel.tBodies].forEach((badan) => [...badan.rows].forEach((deret) => [...deret.cells].forEach((sel) => {
        const teks = sel.textContent.trim();
        sel.classList.toggle('teks-utuh', sel.colSpan === 1 && !sel.firstElementChild && teks.length <= 30 && /^\S*\d\S*[-/]\S+$/.test(teks));
    })));
}

function tandaiTempel(tabel) {
    const judul = [...tabel.tHead.rows[tabel.tHead.rows.length - 1].cells].map((sel) => sel.textContent.trim());
    const kiri = judul[0] === 'Tanggal' && /^(nomor|no\.)/i.test(judul[1] ?? '') ? 1 : 0;
    const aksi = ['Aksi', ''].includes(judul[judul.length - 1]);
    const berpenanda = ['', '#', 'No'].includes(judul[0]) && judul.length > 2;
    const kolomKiri = berpenanda ? [0, 1] : [kiri];
    [...tabel.rows].forEach((deret) => [...deret.cells].forEach((sel, i) => {
        const utuh = sel.colSpan === 1 && deret.cells.length === judul.length;
        sel.classList.toggle('tempel-kiri', kolomKiri.includes(i) && utuh);
        sel.classList.toggle('tempel-awal', berpenanda && i === 0 && utuh);
        sel.classList.toggle('tempel-kedua', berpenanda && i === 1 && utuh);
        sel.classList.toggle('tempel-kanan', aksi && i === judul.length - 1 && sel.colSpan === 1 && deret.cells.length === judul.length);
    }));
    return aksi;
}

function tandaiSisa(wadah) {
    const maks = wadah.scrollWidth - wadah.clientWidth;
    wadah.classList.toggle('sisa-kiri', wadah.scrollLeft > 1);
    wadah.classList.toggle('sisa-kanan', wadah.scrollLeft < maks - 1);
}

function aturRincian(tabel) {
    const wadah = tabel.parentElement;
    if (!wadah?.clientWidth) return;
    const kepala = tabel.tHead.rows[tabel.tHead.rows.length - 1].cells;
    const gaya = getComputedStyle(wadah);
    const tampak = wadah.clientWidth - parseFloat(gaya.paddingLeft) - parseFloat(gaya.paddingRight);
    [...tabel.tBodies].forEach((badan) => [...badan.rows].forEach((deret) => [...deret.cells].forEach((sel) => {
        if (sel.colSpan < 2 || !sel.firstElementChild?.matches('div, table, dl')) return;
        sel.classList.add('rincian');
        sel.style.setProperty('--awal', `${kepala[sel.cellIndex]?.offsetLeft ?? 0}px`);
        sel.style.setProperty('--tampak', `${tampak}px`);
    })));
}

function atur(tabel) {
    const wadah = tabel.parentElement;
    if (!wadah?.clientWidth) return;
    beriLabel(tabel);
    wadah.classList.remove('wadah-geser', 'ada-tempel-kanan', 'sisa-kiri', 'sisa-kanan');
    tabel.classList.remove('kartu', 'padat', 'rapat', 'gulir');
    const layarKecil = window.innerWidth < 768;
    if (layarKecil && tabel.classList.contains('tabel-tumpuk')) {
        tabel.classList.add('kartu');
        return;
    }
    tandaiKode(tabel);
    const sesak = () => wadah.scrollWidth > wadah.clientWidth + 1 || terjepit(tabel);
    if (!sesak()) return;
    tabel.classList.add('padat');
    if (!sesak()) return;
    if (layarKecil) {
        tabel.classList.replace('padat', 'kartu');
        return;
    }
    tandaiTeksPanjang(tabel);
    if (wadah.scrollWidth <= wadah.clientWidth + 1) return;
    tabel.classList.add('rapat');
    if (wadah.scrollWidth <= wadah.clientWidth + 1) return;
    tabel.classList.add('gulir');
    wadah.classList.toggle('ada-tempel-kanan', tandaiTempel(tabel));
    if (wadah.children.length === 1) wadah.classList.add('wadah-geser');
    const gaya = getComputedStyle(wadah);
    wadah.style.setProperty('--tepi-kiri', `-${gaya.paddingLeft}`);
    wadah.style.setProperty('--tepi-kanan', `-${gaya.paddingRight}`);
    wadah.style.setProperty('--lebar-awal', `${tabel.tHead.rows[0].cells[0].offsetWidth}px`);
    tandaiSisa(wadah);
}

function pantau(tabel) {
    if (tabel.dataset.dipantau || !tabel.tHead) return;
    tabel.dataset.dipantau = '1';
    let lebar = -1;
    let antre = false;
    const jadwalkan = () => {
        if (antre) return;
        antre = true;
        requestAnimationFrame(() => {
            antre = false;
            atur(tabel);
            aturRincian(tabel);
        });
    };
    new ResizeObserver(([isi]) => {
        if (isi.contentRect.width === lebar) return;
        lebar = isi.contentRect.width;
        jadwalkan();
    }).observe(tabel.parentElement);
    tabel.parentElement.addEventListener('scroll', () => tandaiSisa(tabel.parentElement), { passive: true });
    new MutationObserver(jadwalkan).observe(tabel, { childList: true, characterData: true, subtree: true });
    jadwalkan();
}

export default function pasangTabel() {
    const sapu = () => document.querySelectorAll(PEMILIH).forEach(pantau);
    sapu();
    let antre = false;
    new MutationObserver(() => {
        if (antre) return;
        antre = true;
        requestAnimationFrame(() => {
            antre = false;
            sapu();
        });
    }).observe(document.body, { childList: true, subtree: true });
}
