import Chart from 'chart.js/auto';

Chart.defaults.font.family = getComputedStyle(document.documentElement).fontFamily;

const PALETTE = ['#2563eb', '#f59e0b', '#dc2626', '#16a34a', '#7c3aed', '#0891b2', '#db2777', '#65a30d'];

function warnaToken(nama, alpha) {
    const nilai = getComputedStyle(document.documentElement).getPropertyValue(nama).trim();

    return nilai ? `oklch(${nilai} / ${alpha})` : null;
}

function warnaTema() {
    return {
        teks: warnaToken('--bc', 0.75) || '#64748b',
        teksRedup: warnaToken('--bc', 0.55) || '#94a3b8',
        grid: warnaToken('--bc', 0.12) || 'rgba(100, 116, 139, 0.2)',
        tooltipLatar: warnaToken('--n', 0.95) || '#0f172a',
        tooltipTeks: warnaToken('--nc', 1) || '#e2e8f0',
        garisTepi: warnaToken('--b1', 1) || '#ffffff',
        garisData: warnaToken('--p', 1) || PALETTE[0],
    };
}

function terapkanWarna(chart, warna) {
    const skala = chart.options.scales || {};

    Object.values(skala).forEach((sumbu) => {
        if (!sumbu || typeof sumbu !== 'object') return;
        sumbu.ticks.color = warna.teksRedup;
        sumbu.grid.color = warna.grid;
        sumbu.grid.borderColor = warna.grid;
        sumbu.border.color = warna.grid;
    });

    chart.options.plugins.legend.labels.color = warna.teks;
    chart.options.plugins.tooltip.backgroundColor = warna.tooltipLatar;
    chart.options.plugins.tooltip.titleColor = warna.tooltipTeks;
    chart.options.plugins.tooltip.bodyColor = warna.tooltipTeks;
    chart.options.plugins.tooltip.borderColor = warna.grid;
    chart.options.plugins.tooltip.borderWidth = 1;

    chart.data.datasets.forEach((dataset) => {
        if (dataset.type === 'line' || chart.config.type === 'line') {
            dataset.borderColor = warna.garisData;
            dataset.pointBackgroundColor = warna.garisData;
            dataset.pointBorderColor = warna.garisData;
            return;
        }
        dataset.borderColor = warna.garisTepi;
        dataset.borderWidth = chart.config.type === 'doughnut' || chart.config.type === 'pie' ? 2 : 0;
    });
}

function pecahLabel(teks, batas) {
    return String(teks).split(' ').reduce((baris, kata) => {
        const akhir = baris[baris.length - 1];
        if (akhir && `${akhir} ${kata}`.length <= batas) baris[baris.length - 1] = `${akhir} ${kata}`;
        else baris.push(kata);
        return baris;
    }, []);
}

function ringkasLabel(teks, batas) {
    const baris = pecahLabel(teks, batas);
    return baris.length <= 3 ? baris : [...baris.slice(0, 2), `${baris[2].slice(0, batas - 1)}…`];
}

export default function initTaskCharts() {
    document.querySelectorAll('[data-task-chart]').forEach((wadah) => {
        const config = JSON.parse(wadah.dataset.chartConfig || '{}');
        const canvas = wadah.querySelector('canvas');

        if (!canvas) return;

        const labels = config.labels || [];
        const data = config.data || [];
        const type = config.type || 'bar';
        const warna = warnaTema();
        const aturTinggi = () => {
            if (!config.horizontal) return;
            const bingkai = canvas.parentElement;
            const batas = bingkai.clientWidth < 480 ? 12 : 28;
            const terpanjang = Math.max(1, ...labels.map((label) => ringkasLabel(label, batas).length));
            bingkai.style.height = `${Math.max(280, labels.length * (terpanjang * 16 + 14) + 60)}px`;
        };
        aturTinggi();
        window.addEventListener('resize', aturTinggi, { passive: true });
        const chart = new Chart(canvas, {
                type,
                data: {
                    labels,
                    datasets: [{
                        label: config.label || 'Jumlah',
                        data,
                        backgroundColor: labels.map((_, i) => PALETTE[i % PALETTE.length]),
                        borderRadius: type === 'bar' ? 6 : 0,
                    }],
                },
                options: {
                    responsive: true,
                    maintainAspectRatio: false,
                    indexAxis: config.horizontal ? 'y' : 'x',
                    locale: 'id-ID',
                    color: warna.teks,
                    plugins: {
                        legend: { display: type !== 'bar' && type !== 'line', position: 'bottom' },
                    },
                    scales: (type === 'bar' || type === 'line') ? {
                        x: config.horizontal ? { beginAtZero: true, ticks: { precision: 0, maxTicksLimit: 4, maxRotation: 0, autoSkipPadding: 14 } } : {},
                        y: config.horizontal ? { ticks: { autoSkip: false, callback(nilai) { return ringkasLabel(this.getLabelForValue(nilai), this.chart.width < 480 ? 12 : 28); } } } : { beginAtZero: config.beginAtZero !== false, ticks: { precision: 0 } },
                    } : {},
                },
        });

        terapkanWarna(chart, warna);
        chart.update('none');

        const pendengarTema = () => {
            const baru = warnaTema();
            chart.options.color = baru.teks;
            terapkanWarna(chart, baru);
            chart.update('none');
        };

        window.addEventListener('inventory:theme-changed', pendengarTema, { passive: true });
    });
}
