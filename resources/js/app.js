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
    recalculateHostels(form);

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
                case 'nights':
                    // Accommodation nights: one fewer than the days, at least one.
                    result = values[0] > 0 ? Math.max(1, values[0] - 1) : 0;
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

    warnOverOccupancy(form);
    recalculatePricing(form);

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

/* ---------- Projected amounts from campus prices ----------
   <script type="application/json" data-pricing-terms> holds the terms built by
   App\Services\Pricing\PricingCalculator; this mirrors its evaluate() method. */
const MONEY = new Intl.NumberFormat('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 });

function fieldValue(form, name) {
    const checkbox = form.querySelector(`input[type="checkbox"][name="${CSS.escape(name)}"]`);
    if (checkbox) return checkbox.checked ? '1' : '0';
    const input = form.querySelector(`[name="${CSS.escape(name)}"]`);
    if (!input) return '';
    if (input.tagName === 'OUTPUT') return input.dataset.value ?? '';
    return input.value;
}

// A term's conditions must all hold: {field, values, negate} or a numeric range {field, min, max}.
function conditionsHold(form, when) {
    if (!when) return true;
    const conditions = Array.isArray(when) ? when : [when];
    return conditions.every((c) => {
        const current = fieldValue(form, c.field);
        const matches = 'values' in c
            ? c.values.includes(current)
            : (Number(current) || 0) >= c.min && (c.max === null || (Number(current) || 0) <= c.max);
        return matches !== Boolean(c.negate);
    });
}

function recalculatePricing(form) {
    const source = form.querySelector('script[data-pricing-terms]');
    if (!source) return;
    const terms = JSON.parse(source.textContent);
    const filled = (name) => fieldValue(form, name) !== '';
    const breakdownUsed = terms.some((t) => t.group === 'breakdown' && t.quantity.some(filled));
    const totals = { cost: 0, revenue: 0 };

    terms.forEach((term, index) => {
        let applies = !(term.group === 'breakdown' && !breakdownUsed) && !(term.group === 'overall' && breakdownUsed);
        if (applies) applies = conditionsHold(form, term.when);
        let quantity = term.quantity.length ? term.quantity.reduce((sum, f) => sum + (Number(fieldValue(form, f)) || 0), 0) : 1;
        term.multipliers.forEach((m) => (quantity *= Number(fieldValue(form, m)) || 0));
        if (!applies) quantity = 0;
        const amount = Math.round(quantity * term.rate * 100) / 100;
        totals[term.kind] += amount;

        form.querySelector(`[data-pricing-row="${index}"]`)?.classList.toggle('opacity-40', !applies);
        const qty = form.querySelector(`[data-pricing-qty="${index}"]`);
        if (qty) qty.textContent = quantity.toLocaleString();
        const amt = form.querySelector(`[data-pricing-amount="${index}"]`);
        if (amt) amt.textContent = MONEY.format(amount);
    });

    Object.entries(totals).forEach(([kind, total]) => {
        const output = form.querySelector(`[data-pricing-total="${kind}"]`);
        if (output) output.textContent = MONEY.format(total);
    });
}

/* ---------- Housekeeping hostels ----------
   Each [data-hostel] card holds package lines: a room type and board basis
   (whose <option> carries the campus participant and staff rates) with the
   participant and staff rooms. Lines add up into the room totals outputs
   (participant_rooms, staff_rooms, rooms_occupied) and the accommodation
   revenue. Only hostels of the selected campus are enabled and submitted. */
function syncHostelCampus(form) {
    const select = form.querySelector('select[name="campus_id"]');
    if (!select) return;
    form.querySelectorAll('[data-hostel-campus]').forEach((panel) => {
        const active = panel.dataset.hostelCampus === select.value;
        panel.disabled = !active;
        panel.classList.toggle('hidden', !active);
    });
}

function recalculateHostels(form) {
    const revenue = form.querySelector('[data-hostel-revenue]');
    if (!revenue) return;
    syncHostelCampus(form);

    const totals = { participant_rooms: 0, staff_rooms: 0, amount: 0 };
    form.querySelectorAll('[data-hostel]').forEach((hostel) => {
        const enabled = !hostel.closest('fieldset')?.disabled;
        let rooms = 0;
        let amount = 0;
        hostel.querySelectorAll('[data-hostel-line]').forEach((row) => {
            const n = (field) => Number(row.querySelector(`[data-line-field="${field}"]`)?.value) || 0;
            const option = row.querySelector('[data-line-field="package"]')?.selectedOptions[0];
            const rate = option?.dataset.rate === undefined || option.dataset.rate === '' ? null : Number(option.dataset.rate);
            const staffRate = option?.dataset.staffRate === undefined || option.dataset.staffRate === '' ? null : Number(option.dataset.staffRate);
            row.querySelector('[data-line-rate]').textContent = rate === null ? '—' : MONEY.format(rate);
            row.querySelector('[data-line-staff-rate]').textContent = staffRate === null ? '—' : MONEY.format(staffRate);
            const lineAmount = Math.round((n('participant_rooms') * (rate ?? 0) + n('staff_rooms') * (staffRate ?? 0)) * 100) / 100;
            row.querySelector('[data-line-amount]').textContent = MONEY.format(lineAmount);
            rooms += n('participant_rooms') + n('staff_rooms');
            amount += lineAmount;
            if (enabled) {
                totals.participant_rooms += n('participant_rooms');
                totals.staff_rooms += n('staff_rooms');
            }
        });
        hostel.querySelector('[data-hostel-rooms]').textContent = rooms.toLocaleString();
        hostel.querySelector('[data-hostel-amount]').textContent = MONEY.format(amount);
        if (enabled) totals.amount += amount;
    });

    const set = (name, number) => {
        const output = form.querySelector(`output[name="${name}"]`);
        if (!output) return;
        output.dataset.value = number;
        output.textContent = number.toLocaleString();
    };
    set('participant_rooms', totals.participant_rooms);
    set('staff_rooms', totals.staff_rooms);
    set('rooms_occupied', totals.participant_rooms + totals.staff_rooms);
    revenue.textContent = MONEY.format(totals.amount);
}

function warnOverOccupancy(form) {
    const warning = form.querySelector('[data-occupied-warning]');
    if (!warning) return;
    const available = value(form, 'calc_available');
    const occupied = value(form, 'rooms_occupied');
    const over = occupied > available;
    warning.textContent = over ? `Cannot exceed ${available.toLocaleString()} available rooms.` : '';
    warning.classList.toggle('hidden', !over);
}

// Room type × board basis options of one room category, with the campus rates.
function packageOptions(meta, rates, categoryId) {
    const categoryRates = rates[categoryId] || {};
    const options = [new Option('Choose room type and board…', '')];
    Object.entries(meta.boards).forEach(([board, boardLabel]) => {
        const rate = categoryRates[board];
        const option = new Option(`${meta.categories[categoryId]} · ${boardLabel} · ${rate === undefined ? 'no rate set' : `KES ${rate.toLocaleString()}`}`, `${categoryId}:${board}`);
        option.dataset.rate = rate ?? '';
        option.dataset.staffRate = categoryRates[meta.staff] ?? '';
        options.push(option);
    });
    return options;
}

function initHostels(form) {
    const hostelTemplate = form.querySelector('template[data-hostel-template]');
    const metaSource = form.querySelector('script[data-room-meta]');
    if (!hostelTemplate || !metaSource) return;
    const meta = JSON.parse(metaSource.textContent);
    let newHostels = 0;

    const addHostel = (panel) => {
        const input = panel.querySelector('[data-new-hostel-name]');
        const categorySelect = panel.querySelector('[data-new-hostel-category]');
        const warning = panel.querySelector('[data-add-hostel-warning]');
        const name = input.value.trim().replace(/\s+/g, ' ');
        const categoryId = categorySelect.value;
        const listed = [...panel.querySelectorAll('[data-hostel-title]')].some((t) => t.textContent.trim().toLowerCase() === name.toLowerCase());
        const problem = !name ? 'Type the hostel name first.'
            : listed ? `${name} is already listed above.`
            : !categoryId ? 'Choose the room category of the hostel.' : '';
        warning.textContent = problem;
        warning.classList.toggle('hidden', !problem);
        if (problem) return;

        const key = `new_${Date.now()}_${++newHostels}`;
        panel.querySelector('[data-hostel-list]').insertAdjacentHTML('beforeend', hostelTemplate.innerHTML.replaceAll('__KEY__', key));
        const card = panel.querySelector(`[data-hostel="${key}"]`);
        const rates = JSON.parse(panel.dataset.roomRates || '{}');
        card.querySelector('[data-hostel-title]').textContent = name;
        card.querySelector('[data-hostel-name]').value = name;
        card.querySelector('[data-hostel-category]').value = categoryId;
        card.querySelector('[data-hostel-categories]').textContent = meta.categories[categoryId];
        const fill = (select) => select.replaceChildren(...packageOptions(meta, rates, categoryId));
        card.querySelectorAll('select[data-line-field="package"]').forEach(fill);
        card.querySelector('template[data-line-template]').content.querySelectorAll('select[data-line-field="package"]').forEach(fill);
        panel.querySelector('[data-no-hostels]')?.classList.add('hidden');
        input.value = '';
        categorySelect.value = '';
        card.querySelector('select')?.focus();
        recalculate(form);
    };

    form.addEventListener('click', (event) => {
        const button = event.target.closest('[data-add-line], [data-remove-line], [data-add-hostel]');
        if (!button) return;
        event.preventDefault();

        if (button.matches('[data-add-hostel]')) {
            addHostel(button.closest('[data-hostel-campus]'));
            return;
        }
        if (button.matches('[data-add-line]')) {
            const hostel = button.closest('[data-hostel]');
            const index = Number(hostel.dataset.nextIndex || 0);
            hostel.dataset.nextIndex = index + 1;
            const template = hostel.querySelector('template[data-line-template]');
            const row = template.content.firstElementChild.cloneNode(true);
            row.querySelectorAll('[name], [id], [for]').forEach((el) => {
                ['name', 'id', 'for'].forEach((attr) => el.hasAttribute(attr) && el.setAttribute(attr, el.getAttribute(attr).replaceAll('__INDEX__', index)));
            });
            hostel.querySelector('[data-hostel-lines]').append(row);
            row.querySelector('select')?.focus();
        } else {
            const row = button.closest('[data-hostel-line]');
            if (row.parentElement.querySelectorAll('[data-hostel-line]').length > 1) {
                row.remove();
            } else {
                row.querySelectorAll('input, select').forEach((input) => (input.value = ''));
            }
        }
        recalculate(form);
    });

    // Enter in the new-hostel name adds the hostel instead of submitting the report.
    form.addEventListener('keydown', (event) => {
        if (event.key === 'Enter' && event.target.matches('[data-new-hostel-name]')) {
            event.preventDefault();
            addHostel(event.target.closest('[data-hostel-campus]'));
        }
    });
}

function initForms() {
    document.querySelectorAll('form[data-calculate]').forEach((form) => {
        initHostels(form);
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
