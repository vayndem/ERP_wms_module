window.formatRupiah = (value) => {
    const angka = Math.round(Number(value || 0) * 100) / 100;
    const sen = Number.isInteger(angka) ? 0 : 2;
    return 'Rp\u00a0' + angka.toLocaleString('id-ID', { minimumFractionDigits: sen, maximumFractionDigits: sen });
};

window.formatTanggal = (value) => {
    if (!value) return '-';
    const text = String(value);
    const polos = text.match(/^(\d{4})-(\d{2})-(\d{2})$/);
    if (polos) return `${polos[3]}/${polos[2]}/${polos[1]}`;
    const date = new Date(text.replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return text;
    return date.toLocaleDateString('id-ID', { timeZone: 'Asia/Jakarta', day: '2-digit', month: '2-digit', year: 'numeric' });
};

window.formatWaktu = (value) => {
    if (!value) return '-';
    const date = new Date(String(value).replace(' ', 'T'));
    if (Number.isNaN(date.getTime())) return String(value);
    const jam = date.toLocaleTimeString('id-ID', { timeZone: 'Asia/Jakarta', hour: '2-digit', minute: '2-digit' });
    return `${window.formatTanggal(value.length > 10 ? date.toISOString() : value)} ${jam}`;
};

window.tandaNomorPajak = (status) => ({
    MENUNGGU_NOMOR: { kelas: 'badge-warning', teks: 'Menunggu nomor pajak' },
    TERLAMBAT: { kelas: 'badge-error', teks: 'Terlambat isi nomor pajak' },
}[status] || null);

window.teksPeringatanPpn = (beda) => beda
    ? `PPN menurut Faktur Pajak ${window.formatRupiah(beda.ppn_faktur_pajak)}, hitungan sistem ${window.formatRupiah(beda.ppn_sistem)}, selisih ${window.formatRupiah(beda.selisih)}.`
    : '';

window.labelKode = (kode) => {
    if (kode === null || kode === undefined || kode === '') return '-';
    const teks = String(kode).replaceAll('_', ' ').toLowerCase();
    return window.wmsLabelKode?.[kode] || teks.charAt(0).toUpperCase() + teks.slice(1);
};
