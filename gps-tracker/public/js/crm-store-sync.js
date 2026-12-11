export async function syncCatalogTargets(targets, syncOne, onResult = () => {}) {
    const results = [];
    for (const target of targets) {
        let result;
        let stopBatch = false;
        try {
            result = await syncOne(target);
        } catch (error) {
            stopBatch = error.stopBatch !== false;
            result = { status: stopBatch ? 'unconfirmed' : 'error', message: error.message || 'Sinkronisasi terputus.' };
        }
        results.push(result);
        onResult(target, result, results.length, targets.length);
        if (stopBatch) break;
    }
    return results;
}

export function createSalesSearch(options, teamId = '', selectedValue = '') {
    const normalize = value => String(value).normalize('NFKD').replace(/\p{M}/gu, '').toLowerCase();
    const available = options.filter(option => !option.value || !teamId || option.teamId === teamId);
    let value = available.some(option => option.value === selectedValue) ? selectedValue : '';
    let matches = available;
    return {
        get value() { return value; },
        find(query) {
            const words = normalize(query).trim().split(/\s+/).filter(Boolean);
            matches = available.filter(option => words.every(word => normalize(option.label).includes(word)));
            return matches;
        },
        choose(nextValue) {
            if (!matches.some(option => option.value === nextValue)) return false;
            value = nextValue;
            return true;
        },
    };
}

const salesPickers = new WeakMap();
let salesPickerId = 0;
let openSalesPicker = null;

export function enhanceSalesSelect(select) {
    if (salesPickers.has(select)) return;
    const doc = select.ownerDocument;
    const wrapper = doc.createElement('div');
    wrapper.className = 'sales-search';
    const input = doc.createElement('input');
    input.type = 'search';
    input.id = 'sales-search-' + ++salesPickerId;
    input.autocomplete = 'off';
    input.spellcheck = false;
    input.placeholder = 'Cari nama, cabang, atau kode SAP…';
    input.setAttribute('role', 'combobox');
    input.setAttribute('aria-autocomplete', 'list');
    input.setAttribute('aria-expanded', 'false');
    input.setAttribute('aria-label', select.getAttribute('aria-label') || 'Pilih Sales');
    const toggle = doc.createElement('button');
    toggle.type = 'button';
    toggle.className = 'sales-search-toggle';
    toggle.tabIndex = -1;
    toggle.textContent = '▾';
    toggle.setAttribute('aria-label', 'Tampilkan pilihan Sales');
    const list = doc.createElement('div');
    list.className = 'sales-search-options';
    list.id = input.id + '-options';
    list.hidden = true;
    list.setAttribute('role', 'listbox');
    list.setAttribute('aria-label', input.getAttribute('aria-label'));
    input.setAttribute('aria-controls', list.id);
    wrapper.append(input, toggle, list);
    select.insertAdjacentElement('afterend', wrapper);
    select.hidden = true;
    select.closest('label')?.setAttribute('for', input.id);

    let search;
    let items = [];
    let activeIndex = -1;
    const options = () => Array.from(select.options, option => ({
        value: option.value, label: option.label, teamId: option.dataset.teamId || '',
    }));
    function close() {
        list.hidden = true;
        input.setAttribute('aria-expanded', 'false');
        input.removeAttribute('aria-activedescendant');
        input.value = select.selectedOptions[0]?.label || '';
        if (openSalesPicker?.wrapper === wrapper) openSalesPicker = null;
    }
    function highlight(index) {
        activeIndex = index;
        items.forEach((item, position) => item.classList.toggle('is-highlighted', position === index));
        if (items[index]) {
            input.setAttribute('aria-activedescendant', items[index].id);
            items[index].scrollIntoView({ block: 'nearest' });
        } else {
            input.removeAttribute('aria-activedescendant');
        }
    }
    function choose(value) {
        if (select.disabled || !search.choose(value)) return;
        select.value = search.value;
        select.dispatchEvent(new Event('change', { bubbles: true }));
        input.focus();
        close();
    }
    function open(query = '') {
        if (select.disabled) return;
        if (openSalesPicker?.wrapper !== wrapper) openSalesPicker?.close();
        openSalesPicker = { wrapper, close };
        const teamId = select.closest('form').querySelector('[data-catalog-team]')?.value || '';
        search = createSalesSearch(options(), teamId, select.value);
        const matches = search.find(query);
        list.replaceChildren();
        items = matches.map((option, index) => {
            const item = doc.createElement('button');
            item.type = 'button';
            item.tabIndex = -1;
            item.id = list.id + '-' + index;
            item.setAttribute('role', 'option');
            item.setAttribute('aria-selected', String(option.value === select.value));
            item.textContent = option.label;
            item.addEventListener('click', () => choose(option.value));
            list.append(item);
            return item;
        });
        if (!matches.length) {
            const empty = doc.createElement('p');
            empty.className = 'sales-search-empty';
            empty.textContent = 'Tidak ada Sales yang cocok pada cabang ini.';
            empty.setAttribute('role', 'status');
            list.append(empty);
        }
        list.hidden = false;
        input.setAttribute('aria-expanded', 'true');
        const selectedIndex = matches.findIndex(option => option.value === select.value);
        highlight(matches.length ? (query ? 0 : Math.max(0, selectedIndex)) : -1);
    }
    input.addEventListener('focus', () => { open(); input.select(); });
    input.addEventListener('click', () => { if (list.hidden) open(); });
    input.addEventListener('input', () => open(input.value));
    input.addEventListener('keydown', (event) => {
        if (event.isComposing) return;
        if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
            event.preventDefault();
            if (list.hidden) { open(); return; }
            const direction = event.key === 'ArrowDown' ? 1 : -1;
            if (items.length) highlight((activeIndex + direction + items.length) % items.length);
        } else if (event.key === 'Enter') {
            // Searching must never submit the sync form, especially on no results.
            event.preventDefault();
            if (!list.hidden && items[activeIndex]) items[activeIndex].click();
        } else if (event.key === 'Escape') {
            event.preventDefault();
            close();
        }
    });
    list.addEventListener('mousedown', event => event.preventDefault());
    toggle.addEventListener('mousedown', event => event.preventDefault());
    toggle.addEventListener('click', () => {
        if (select.disabled) return;
        if (!list.hidden) close();
        else { input.focus(); open(); }
    });
    wrapper.addEventListener('focusout', (event) => {
        if (!wrapper.contains(event.relatedTarget)) close();
    });
    select.addEventListener('change', close);
    salesPickers.set(select, { close });
    close();
}

function enhanceSalesSelects(root) {
    root.querySelectorAll('[data-catalog-sales]').forEach(enhanceSalesSelect);
}

function filterSales(form) {
    const team = form.querySelector('[data-catalog-team]');
    const sales = form.querySelector('[data-catalog-sales]');
    if (!team || !sales) return;
    for (const option of sales.options) {
        const excluded = Boolean(option.value && team.value && option.dataset.teamId !== team.value);
        option.hidden = excluded;
        option.disabled = excluded;
    }
    if (sales.selectedOptions[0]?.disabled) sales.value = '';
    salesPickers.get(sales)?.close();
}

if (globalThis.document) {
    enhanceSalesSelects(document);
    document.addEventListener('pointerdown', (event) => {
        if (openSalesPicker && !openSalesPicker.wrapper.contains(event.target)) openSalesPicker.close();
    });
    const liveRoot = document.querySelector('[data-crm-live-root]');
    if (liveRoot) {
        new MutationObserver(() => {
            if (openSalesPicker && !openSalesPicker.wrapper.isConnected) openSalesPicker.close();
            enhanceSalesSelects(liveRoot);
        }).observe(liveRoot, { childList: true });
    }
}

const form = globalThis.document?.querySelector('[data-catalog-sync-form]');
if (form) {
    const panel = form.closest('[data-catalog-sync-panel]');
    const progress = panel.querySelector('[data-catalog-sync-progress]');
    const list = panel.querySelector('[data-catalog-sync-results]');
    const reload = panel.querySelector('[data-catalog-sync-reload]');
    const button = form.querySelector('button[type="submit"]');
    let running = false;

    filterSales(form);
    form.addEventListener('change', () => filterSales(form));
    panel.addEventListener('toggle', () => {
        if (running && !panel.open) panel.open = true;
    });

    async function readJson(response) {
        if (response.redirected || [401, 403, 419].includes(response.status)) {
            throw new Error('Sesi atau akses berubah. Muat ulang halaman dan masuk kembali sebelum melanjutkan.');
        }
        if (!response.ok) {
            const error = new Error(response.status === 404
                ? 'Sales tidak lagi tersedia atau berada di luar cabang yang diizinkan.'
                : 'Permintaan gagal (HTTP ' + response.status + '). Muat ulang halaman sebelum mencoba lagi.');
            error.stopBatch = response.status !== 404;
            throw error;
        }
        return response.json();
    }

    form.addEventListener('submit', async (event) => {
        event.preventDefault();
        if (running) return;
        running = true;
        const controls = Array.from(form.querySelectorAll('select, button, input:not([type="hidden"])'));
        const params = new URLSearchParams();
        for (const name of ['team_id', 'sales_id']) {
            if (form.elements[name].value) params.set(name, form.elements[name].value);
        }
        controls.forEach(control => { control.disabled = true; });
        openSalesPicker?.close();
        button.textContent = 'Sync berjalan…';
        panel.setAttribute('aria-busy', 'true');
        progress.textContent = 'Menyiapkan daftar Sales…';
        list.replaceChildren();
        reload.hidden = true;
        let targets = [];
        try {
            const response = await fetch(form.dataset.targetsUrl + '?' + params, {
                credentials: 'same-origin', cache: 'no-store', headers: { Accept: 'application/json' },
            });
            const payload = await readJson(response);
            if (!Array.isArray(payload.data)) throw new Error('Daftar Sales tidak valid. Muat ulang halaman.');
            targets = payload.data;
            if (!targets.length) {
                progress.textContent = 'Tidak ada Sales aktif dengan konfigurasi SAP pada pilihan ini.';
                return;
            }
            progress.textContent = 'Memproses 0 dari ' + targets.length + ' Sales. Biarkan halaman tetap terbuka.';
            const results = await syncCatalogTargets(targets, async (target) => {
                progress.textContent = 'Memproses ' + target.name + ' (' + target.team_name + '). Biarkan halaman tetap terbuka.';
                const response = await fetch(form.action, {
                    method: 'POST', credentials: 'same-origin',
                    headers: {
                        Accept: 'application/json', 'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': form.elements._token.value,
                    },
                    body: JSON.stringify({ sales_id: target.id, team_id: target.team_id, sap_sales_code: target.sap_sales_code }),
                });
                const payload = await readJson(response);
                if (!['success', 'failed', 'busy', 'cooldown', 'unavailable'].includes(payload.data?.status)) {
                    throw new Error('Hasil sync tidak valid. Muat ulang halaman sebelum mencoba lagi.');
                }
                return payload.data;
            }, (target, result, completed, total) => {
                const row = document.createElement('li');
                row.dataset.status = result.status;
                const message = result.status === 'success' ? 'Berhasil diperbarui dari SAP.'
                    : result.status === 'unconfirmed' ? 'Hasil belum terkonfirmasi. Muat ulang daftar toko sebelum mencoba lagi. ' + result.message
                    : result.message || 'Belum berhasil diperbarui.';
                row.textContent = target.name + ' · ' + target.team_name + ' · SAP ' + target.sap_sales_code + ': ' + message;
                list.append(row);
                progress.textContent = 'Diproses ' + completed + ' dari ' + total + ' Sales.';
            });
            const successes = results.filter(result => result.status === 'success').length;
            const unconfirmed = results.filter(result => result.status === 'unconfirmed').length;
            const failures = results.length - successes - unconfirmed;
            const pending = targets.length - results.length;
            progress.textContent = (pending || unconfirmed ? 'Sync terhenti: ' : 'Sync selesai: ')
                + successes + ' berhasil, ' + failures + ' belum berhasil, ' + unconfirmed + ' belum terkonfirmasi, ' + pending + ' belum diproses.';
            reload.hidden = false;
        } catch (error) {
            progress.textContent = error.message || 'Koneksi terputus. Muat ulang halaman sebelum mencoba lagi.';
        } finally {
            running = false;
            controls.forEach(control => { control.disabled = false; });
            filterSales(form);
            button.textContent = 'Mulai Sync Sekarang';
            panel.setAttribute('aria-busy', 'false');
        }
    });
    globalThis.addEventListener('beforeunload', (event) => {
        if (running) {
            event.preventDefault();
            event.returnValue = '';
        }
    });
}

// Event delegation also covers filters replaced by the existing CRM live view.
globalThis.document?.addEventListener('change', (event) => {
    if (event.target.matches('[data-store-filter-form] [data-catalog-team]')) {
        filterSales(event.target.closest('form'));
    }
});
const storeFilters = globalThis.document?.querySelector('[data-store-filter-form]');
if (storeFilters) filterSales(storeFilters);
