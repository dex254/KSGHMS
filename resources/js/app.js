import {
    Chart,
    BarController,
    BarElement,
    LineController,
    LineElement,
    PointElement,
    DoughnutController,
    ArcElement,
    CategoryScale,
    LinearScale,
    Tooltip,
    Legend,
    Filler,
} from 'chart.js';

Chart.register(BarController, BarElement, LineController, LineElement, PointElement, DoughnutController, ArcElement, CategoryScale, LinearScale, Tooltip, Legend, Filler);

const PALETTE = ['#1b5e3b', '#7f622c', '#9bb400', '#3f8f66', '#b8925a', '#5c6f2e'];

/* ---------- Navigation ---------- */
function initNavigation() {
    const toggle = document.querySelector('[data-nav-toggle]');
    const panel = document.querySelector('[data-nav-panel]');
    if (toggle && panel) {
        toggle.addEventListener('click', () => {
            const open = panel.classList.toggle('hidden') === false;
            toggle.setAttribute('aria-expanded', String(open));
        });
    }

    // Close open dropdown menus (<details data-dropdown>) on outside click / Escape.
    document.addEventListener('click', (event) => {
        document.querySelectorAll('details[data-dropdown][open]').forEach((menu) => {
            if (!menu.contains(event.target)) menu.removeAttribute('open');
        });
    });
    document.addEventListener('keydown', (event) => {
        if (event.key === 'Escape') {
            document.querySelectorAll('details[data-dropdown][open]').forEach((menu) => menu.removeAttribute('open'));
        }
    });
    // Only one dropdown open at a time.
    document.querySelectorAll('details[data-dropdown]').forEach((menu) => {
        menu.addEventListener('toggle', () => {
            if (!menu.open) return;
            document.querySelectorAll('details[data-dropdown][open]').forEach((other) => {
                if (other !== menu) other.removeAttribute('open');
            });
        });
    });
}

/* ---------- Live form calculations ----------
   <output data-calc="sum" data-fields="a,b"> shows the sum of named inputs.
   data-calc="diff" → first minus the rest; data-calc="percent" → first / second × 100. */
function value(form, name) {
    const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
    if (!input) return 0;
    if (input.tagName === 'OUTPUT') return Number(input.dataset.value || 0);
    const number = Number(input.value);
    return Number.isFinite(number) ? number : 0;
}

function recalculate(form) {
    // Category breakdowns feed their totals: data-sum-into="field" on each input.
    const groups = {};
    form.querySelectorAll('[data-sum-into]').forEach((input) => {
        const target = input.dataset.sumInto;
        groups[target] ??= { total: 0, filled: false };
        if (input.value !== '') {
            groups[target].filled = true;
            groups[target].total += Number(input.value) || 0;
        }
    });
    Object.entries(groups).forEach(([target, { total, filled }]) => {
        const field = form.querySelector(`[name="${CSS.escape(target)}"]`);
        if (!field) return;
        field.readOnly = filled;
        if (filled) field.value = total;
        field.closest('[data-field]')?.querySelector('[data-sum-note]')?.classList.toggle('hidden', !filled);
    });

    // Run outputs twice so outputs depending on other outputs settle.
    for (let pass = 0; pass < 2; pass++) {
        form.querySelectorAll('output[data-calc]').forEach((output) => {
            const fields = output.dataset.fields.split(',').map((f) => f.trim());
            const values = fields.map((f) => value(form, f));
            let result = 0;
            switch (output.dataset.calc) {
                case 'sum':
                    result = values.reduce((a, b) => a + b, 0);
                    break;
                case 'diff':
                    result = Math.max(0, values.slice(1).reduce((a, b) => a - b, values[0]));
                    break;
                case 'percent':
                    result = values[1] > 0 ? Math.round((values[0] / values[1]) * 1000) / 10 : 0;
                    break;
                case 'days': {
                    const [start, end] = fields.map((f) => form.querySelector(`[name="${f}"]`)?.value);
                    if (start && end) {
                        const diff = (new Date(end) - new Date(start)) / 86400000;
                        result = diff >= 0 ? diff + 1 : 0;
                    }
                    break;
                }
            }
            output.dataset.value = result;
            output.textContent = output.dataset.calc === 'percent' ? `${result}%` : result.toLocaleString();
        });
    }

    // Inline consistency warnings: data-max-of="field" means value ≤ that field/output.
    form.querySelectorAll('[data-max-of]').forEach((input) => {
        const limit = value(form, input.dataset.maxOf);
        const warning = input.closest('[data-field]')?.querySelector('[data-limit-warning]');
        const over = input.value !== '' && Number(input.value) > limit;
        if (warning) {
            warning.textContent = over ? `Cannot exceed ${limit.toLocaleString()} (${input.dataset.maxLabel || 'limit'}).` : '';
            warning.classList.toggle('hidden', !over);
        }
        input.setAttribute('aria-invalid', over ? 'true' : input.dataset.serverInvalid === 'true' ? 'true' : 'false');
    });

    // Toggle dependent sections: data-show-when="checkboxName".
    form.querySelectorAll('[data-show-when]').forEach((section) => {
        const control = form.querySelector(`[name="${CSS.escape(section.dataset.showWhen)}"][type="checkbox"]`);
        if (control) section.classList.toggle('hidden', !control.checked);
    });
}

function initForms() {
    document.querySelectorAll('form[data-calculate]').forEach((form) => {
        form.addEventListener('input', () => recalculate(form));
        form.addEventListener('change', () => recalculate(form));
        recalculate(form);
    });

    // Confirmation only for consequential actions.
    document.querySelectorAll('[data-confirm]').forEach((element) => {
        const event = element.tagName === 'FORM' ? 'submit' : 'click';
        element.addEventListener(event, (e) => {
            if (!window.confirm(element.dataset.confirm)) e.preventDefault();
        });
    });

    // Prevent double submission.
    document.querySelectorAll('form').forEach((form) => {
        form.addEventListener('submit', (e) => {
            if (e.defaultPrevented) return;
            setTimeout(() => form.querySelectorAll('button[type="submit"]').forEach((b) => (b.disabled = true)), 0);
        });
    });
}

/* ---------- Period filter ----------
   Shows only the inputs relevant to the selected reporting period. */
function initPeriodFilters() {
    document.querySelectorAll('[data-period-filter]').forEach((container) => {
        const select = container.querySelector('select[name="period"]');
        const sync = () => {
            container.querySelectorAll('[data-period]').forEach((group) => {
                const show = group.dataset.period.split(' ').includes(select.value);
                group.classList.toggle('hidden', !show);
                group.querySelectorAll('input, select').forEach((input) => (input.disabled = !show));
            });
        };
        select?.addEventListener('change', sync);
        sync();
    });
}

/* ---------- Charts ----------
   <canvas data-chart="id"> with <script type="application/json" id="id">config</script> */
function initCharts() {
    document.querySelectorAll('canvas[data-chart]').forEach((canvas) => {
        const source = document.getElementById(canvas.dataset.chart);
        if (!source) return;
        const config = JSON.parse(source.textContent);
        const datasets = config.datasets.map((dataset, i) => ({
            ...dataset,
            backgroundColor: config.type === 'line' ? `${PALETTE[i % PALETTE.length]}22` : PALETTE[i % PALETTE.length],
            borderColor: PALETTE[i % PALETTE.length],
            borderWidth: config.type === 'line' ? 2 : 0,
            borderRadius: config.type === 'bar' ? 6 : 0,
            tension: 0.3,
            fill: config.type === 'line' && config.datasets.length === 1,
            pointRadius: config.labels.length > 40 ? 0 : 3,
            maxBarThickness: 48,
        }));

        new Chart(canvas, {
            type: config.type,
            data: { labels: config.labels, datasets },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                interaction: { mode: 'index', intersect: false },
                plugins: {
                    legend: { display: datasets.length > 1, position: 'bottom', labels: { boxWidth: 12, usePointStyle: true } },
                    tooltip: { callbacks: config.percent ? { label: (ctx) => `${ctx.dataset.label}: ${ctx.parsed.y}%` } : {} },
                },
                scales: config.type === 'doughnut' ? {} : {
                    x: { stacked: !!config.stacked, grid: { display: false }, ticks: { maxRotation: 0, autoSkip: true } },
                    y: { stacked: !!config.stacked, beginAtZero: true, max: config.percent ? 100 : undefined, ticks: { precision: 0 } },
                },
                onClick: (event, elements) => {
                    if (config.links && elements.length) {
                        const link = config.links[elements[0].index];
                        if (link) window.location.href = link;
                    }
                },
                onHover: (event, elements) => {
                    event.native.target.style.cursor = config.links && elements.length ? 'pointer' : 'default';
                },
            },
        });
    });
}

document.addEventListener('DOMContentLoaded', () => {
    initNavigation();
    initForms();
    initPeriodFilters();
    initCharts();
});
