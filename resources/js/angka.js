const RIBUAN = /^\d{1,3}(\.\d{3})+(,\d+)?$/;
const POLOS = /^\d+([.,]\d+)?$/;
const PESAN_FORMAT = 'Format angka tidak dikenali. Contoh yang benar: 1500000, 1.500.000, atau 1500000,50.';

export function bacaAngka(teks, desimal = 2) {
    const bersih = String(teks ?? '').replace(/^\s*Rp/i, '').replace(/\s+/g, '');
    if (bersih === '') return { nilai: null, pesan: '' };

    const ribuan = RIBUAN.test(bersih) && !bersih.startsWith('0.');
    if (!ribuan && !POLOS.test(bersih)) return { nilai: null, pesan: PESAN_FORMAT };

    const normal = ribuan ? bersih.replace(/\./g, '').replace(',', '.') : bersih.replace(',', '.');
    const pecahan = normal.split('.')[1] || '';
    if (pecahan.length > desimal) {
        return { nilai: null, pesan: `Paling banyak ${desimal} angka di belakang koma. Ribuan ditulis 1500000 atau 1.500.000.` };
    }

    return { nilai: Number(normal), pesan: '' };
}

export function tulisPolos(angka) {
    return String(Number(angka.toFixed(6))).replace('.', ',');
}

export function tulisLokal(angka, desimal = 2, uang = true) {
    const sen = uang && !Number.isInteger(Math.round(angka * 100) / 100) ? 2 : 0;
    return angka.toLocaleString('id-ID', { minimumFractionDigits: sen, maximumFractionDigits: Math.max(sen, desimal) });
}

export function tulisRupiah(angka, desimal = 2) {
    return 'Rp ' + tulisLokal(angka, desimal);
}
