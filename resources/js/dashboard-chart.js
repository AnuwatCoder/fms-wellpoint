import Chart from 'chart.js/auto';

document.addEventListener('alpine:init', () => {
    window.Alpine.data('wellpointChart', (labels, values, goal) => {
        // Keep Chart.js out of Alpine's reactive proxy.
        let chart;
        const number = value => value.toLocaleString('th-TH');
        return {
            days: 7,
            get average() {
                const recorded = values.slice(-this.days).filter(value => value !== null);
                if (!recorded.length) return '—';
                return number(Math.round(recorded.reduce((sum, value) => sum + value, 0) / recorded.length));
            },
            init() {
                const style = getComputedStyle(document.documentElement);
                const color = name => style.getPropertyValue('--color-' + name).trim();
                const tick = {
                    color: () => this.$flux.dark ? '#94a3b8' : '#64748b',
                    font: { family: style.fontFamily, size: 11 },
                    maxRotation: 0,
                };
                chart = new Chart(this.$refs.canvas, {
                    type: 'bar',
                    data: {
                        datasets: [{
                            backgroundColor: ctx => color(ctx.dataIndex === ctx.chart.data.labels.length - 1
                                ? (this.$flux.dark ? 'brand-300' : 'brand-700') : (this.$flux.dark ? 'brand-600' : 'brand-400')),
                            hoverBackgroundColor: color('brand-500'),
                            borderRadius: 5,
                            borderSkipped: false,
                            maxBarThickness: 28,
                        }],
                    },
                    plugins: [{
                        id: 'stepGoal',
                        afterDatasetsDraw({ ctx, chartArea, scales }) {
                            const y = scales.y.getPixelForValue(goal);
                            ctx.save();
                            ctx.setLineDash([4, 4]);
                            ctx.strokeStyle = '#fbbf24';
                            ctx.lineWidth = 1.6;
                            ctx.beginPath();
                            ctx.moveTo(chartArea.left, y);
                            ctx.lineTo(chartArea.right, y);
                            ctx.stroke();
                            ctx.restore();
                        },
                    }],
                    options: {
                        responsive: true,
                        maintainAspectRatio: false,
                        animation: false,
                        interaction: { intersect: false, mode: 'index' },
                        plugins: {
                            legend: { display: false },
                            tooltip: {
                                displayColors: false,
                                titleFont: { family: style.fontFamily },
                                bodyFont: { family: style.fontFamily },
                                callbacks: { label: context => number(context.raw) + ' ก้าว' },
                            },
                        },
                        scales: {
                            x: { border: { display: false }, grid: { display: false }, ticks: { ...tick, maxTicksLimit: 7 } },
                            y: {
                                position: 'right',
                                beginAtZero: true,
                                suggestedMax: goal,
                                border: { display: false, dash: [2, 3] },
                                grid: { color: 'rgba(148,163,184,.24)' },
                                ticks: { ...tick, maxTicksLimit: 4, precision: 0, callback: number },
                            },
                        },
                    },
                });
                this.setDays(7);
                this.$watch('$flux.dark', () => chart?.update('none'));
                document.fonts.ready.then(() => chart?.update('none'));
            },
            setDays(days) {
                this.days = days;
                chart.data.labels = labels.slice(-days);
                chart.data.datasets[0].data = values.slice(-days);
                chart.update();
            },
            destroy() {
                chart?.destroy();
                chart = null;
            },
        };
    });
});
