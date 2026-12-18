import Chart from 'chart.js/auto';

export function renderAnalytics(container) {
    const { currency, scale } = container.dataset;
    const format = new Intl.NumberFormat('en-US', { style: 'currency', currency, currencyDisplay: 'code' });
    const compact = new Intl.NumberFormat('en-US', { notation: 'compact', maximumFractionDigits: 1 });
    const charts = [];
    const colors = ['#6755e5', '#0baf91'];

    for (const canvas of container.querySelectorAll('canvas')) {
        const [header, ...rows] = JSON.parse(canvas.dataset.report);
        const ageing = canvas.dataset.kind === 'Ageing';
        const forecast = canvas.dataset.kind === 'Weekly forecast';
        const labels = rows.map(([date]) => {
            if (ageing) return date;
            return new Intl.DateTimeFormat('en-GB', {
                month: 'short', ...(forecast ? { day: 'numeric' } : { year: '2-digit' }), timeZone: 'UTC',
            }).format(new Date(date + (forecast ? '' : '-01') + 'T00:00:00Z'));
        });
        const datasets = header.slice(1, 3).map((label, i) => ({
            label, data: rows.map(row => row[i+1] / scale),
            backgroundColor: ageing ? ['#0baf91', '#8b80ed', '#f4b14a', '#f58762', '#e34f6e'] : colors[i],
            borderRadius: 5, maxBarThickness: 42,
        }));
        charts.push(new Chart(canvas, {
            type: 'bar', data: { labels, datasets },
            options: {
                responsive: true, maintainAspectRatio: false, animation: false,
                indexAxis: ageing ? 'y' : 'x',
                interaction: { intersect: false, mode: 'index', axis: ageing ? 'y' : 'x' },
                plugins: {
                    legend: { display: !ageing, position: 'bottom', labels: { usePointStyle: true, boxHeight: 7 } },
                    tooltip: { callbacks: { label: item => item.dataset.label + ' · ' + format.format(item.raw) } },
                },
                scales: {
                    x: { beginAtZero: true, stacked: forecast, grid: { display: ageing }, ticks: ageing ? { callback: n => compact.format(n) } : {} },
                    y: { beginAtZero: true, stacked: forecast, grid: { display: !ageing }, ticks: ageing ? {} : { callback: n => compact.format(n) } },
                },
            },
        }));
    }
    function updateTheme() {
        const style = getComputedStyle(container);
        for (const chart of charts) {
            chart.options.plugins.legend.labels.color = style.color;
            for (const axis of ['x', 'y']) {
                chart.options.scales[axis].ticks.color = style.color;
                chart.options.scales[axis].grid.color = style.getPropertyValue('--bs-border-color');
            }
            chart.update('none');
        }
    }
    updateTheme();
    document.querySelector('#theme').addEventListener('click', updateTheme);
}
