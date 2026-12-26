export default function pasangTooltip() {
    const tip = document.createElement('div');
    tip.className = 'wms-tip';
    tip.setAttribute('aria-hidden', 'true');
    let pemilik = null;

    const sembunyikan = () => {
        pemilik = null;
        tip.remove();
    };
    const tampilkan = (event) => {
        const tombol = event.target.closest?.('[data-tip]');
        if (!tombol || tombol === pemilik) return;
        pemilik = tombol;
        tip.textContent = tombol.dataset.tip;
        (tombol.closest('dialog[open]') || document.body).append(tip);
        const kotak = tombol.getBoundingClientRect();
        const lebar = tip.offsetWidth;
        const atas = kotak.top - tip.offsetHeight - 6;
        tip.style.left = `${Math.max(8, Math.min(kotak.left + kotak.width / 2 - lebar / 2, window.innerWidth - lebar - 8))}px`;
        tip.style.top = `${atas < 8 ? kotak.bottom + 6 : atas}px`;
    };

    document.addEventListener('mouseover', tampilkan);
    document.addEventListener('focusin', tampilkan);
    ['mouseout', 'focusout'].forEach((nama) => document.addEventListener(nama, (event) => {
        if (pemilik && !pemilik.contains(event.relatedTarget)) sembunyikan();
    }));
    document.addEventListener('click', sembunyikan);
    document.addEventListener('keydown', (event) => event.key === 'Escape' && sembunyikan());
    window.addEventListener('scroll', sembunyikan, true);
}
