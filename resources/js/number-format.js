import { bacaAngka, tulisLokal, tulisPolos, tulisRupiah } from './angka';

const bound = new WeakSet();
const native = Object.getOwnPropertyDescriptor(HTMLInputElement.prototype, 'value');
let sequence = 0;

function enhance(source) {
    if (bound.has(source)) return;
    bound.add(source);
    if (source.dataset.angkaAktif !== undefined && source.nextElementSibling?.classList.contains('wms-angka')) source.nextElementSibling.remove();
    source.dataset.angkaAktif = '';

    const decimals = Number(source.dataset.decimals || 2);
    const money = source.dataset.quantity === undefined;
    const minimum = source.min === '' ? 0 : Number(source.min);

    const wrapper = document.createElement('div');
    const field = document.createElement('input');
    const hint = document.createElement('small');
    const classes = [...source.classList];
    const layout = classes.filter((name) => /(^|:)(col-span-|w-|flex-)/.test(name));

    wrapper.className = ['wms-angka min-w-0', ...layout].join(' ');
    field.type = 'text';
    field.inputMode = 'decimal';
    field.autocomplete = 'off';
    field.className = [...classes.filter((name) => !layout.includes(name)), 'w-full'].join(' ');
    field.id = source.id ? `${source.id}-tampil` : `wms-angka-${++sequence}`;
    field.placeholder = source.placeholder;
    ['aria-label', 'aria-describedby', 'data-testid'].forEach((name) => {
        if (source.hasAttribute(name)) field.setAttribute(name, source.getAttribute(name));
    });
    if (!field.hasAttribute('aria-label') && !source.closest('.form-control')?.querySelector('label')) {
        field.setAttribute('aria-label', source.placeholder || source.name || 'Nominal');
    }
    hint.id = `${field.id}-bantu`;
    hint.className = money ? 'mt-1 block min-h-5 break-words text-xs' : 'block break-words text-xs';
    hint.setAttribute('aria-live', 'polite');
    field.setAttribute('aria-describedby', hint.id);

    let emitted = native.get.call(source);
    const initial = emitted;

    const display = (number) => tulisLokal(number, decimals, money || source.dataset.sen !== undefined);

    const showHint = () => {
        const parsed = bacaAngka(field.value, decimals);
        let message = parsed.pesan;
        if (!message && parsed.nilai !== null && parsed.nilai < minimum) message = `Nilai paling sedikit ${tulisPolos(minimum)}.`;
        const maximum = source.getAttribute('max') ? Number(source.getAttribute('max')) : null;
        if (!message && parsed.nilai !== null && maximum !== null && parsed.nilai > maximum) message = `Nilai paling banyak ${tulisLokal(maximum, decimals, money)}.`;
        field.setCustomValidity(message);
        field.setAttribute('aria-invalid', message ? 'true' : 'false');
        field.classList.toggle('input-error', Boolean(message));
        hint.classList.toggle('text-error', Boolean(message));
        hint.classList.toggle('text-base-content/60', !message);
        if (message) hint.textContent = message;
        else if (parsed.nilai === null) hint.textContent = '';
        else if (money) hint.textContent = tulisRupiah(parsed.nilai, decimals);
        else hint.textContent = field.value.includes('.') && document.activeElement === field ? `= ${tulisPolos(parsed.nilai)}` : '';
        return parsed;
    };

    const fill = (value) => {
        const number = value === '' || value === null || value === undefined ? null : Number(value);
        if (number === null || !Number.isFinite(number)) field.value = '';
        else field.value = document.activeElement === field ? tulisPolos(number) : display(number);
        emitted = number === null ? '' : String(number);
        showHint();
    };

    const sync = () => {
        field.disabled = source.disabled;
        field.readOnly = source.readOnly;
        field.required = source.required;
        wrapper.style.display = source.style.display;
        showHint();
    };

    source.type = 'hidden';

    Object.defineProperty(source, 'value', {
        configurable: true,
        get() {
            return native.get.call(this);
        },
        set(value) {
            native.set.call(this, value ?? '');
            const next = String(value ?? '');
            if (next === emitted || (next !== '' && emitted !== '' && Number(next) === Number(emitted))) return;
            fill(next);
        },
    });

    const push = (type) => {
        const parsed = showHint();
        emitted = field.validationMessage || parsed.nilai === null ? '' : String(parsed.nilai);
        native.set.call(source, emitted);
        source.dispatchEvent(new Event(type, { bubbles: true }));
    };

    const reshow = (format) => {
        const { nilai, pesan } = bacaAngka(field.value, decimals);
        if (!pesan && nilai !== null) field.value = format(nilai);
    };
    field.addEventListener('focus', () => reshow(tulisPolos));
    field.addEventListener('blur', () => reshow(display));

    field.addEventListener('input', (event) => {
        event.stopPropagation();
        push('input');
    });
    field.addEventListener('change', (event) => {
        event.stopPropagation();
        push('change');
    });

    source.form?.addEventListener('reset', () => setTimeout(() => {
        source.value = initial;
        fill(initial);
    }));

    new MutationObserver(sync).observe(source, { attributes: true, attributeFilter: ['disabled', 'readonly', 'required', 'style', 'max'] });
    fill(initial);
    sync();

    wrapper.append(field, hint);
    source.after(wrapper);
}

function initialize(root) {
    const scope = root?.querySelectorAll ? root : document;
    if (scope.matches?.('input[data-money-input]')) enhance(scope);
    scope.querySelectorAll?.('input[data-money-input]').forEach(enhance);
}

document.readyState === 'loading'
    ? document.addEventListener('DOMContentLoaded', () => initialize(document), { once: true })
    : initialize(document);

new MutationObserver((mutations) => {
    mutations.forEach((mutation) => mutation.addedNodes.forEach((node) => {
        if (node.nodeType === Node.ELEMENT_NODE) initialize(node);
    }));
}).observe(document.documentElement, { childList: true, subtree: true });
