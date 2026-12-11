import test from 'node:test';
import assert from 'node:assert/strict';
import { syncCatalogTargets, createSalesSearch, enhanceSalesSelect } from '../../public/js/crm-store-sync.js';
import { salesSelectFixture } from './helpers/sales-select-dom.mjs';

test('bulk sync runs one account at a time and reports actual per-account progress', async () => {
    let active = 0;
    let maxActive = 0;
    const visited = [];
    const progress = [];
    const targets = [{ id: 52 }, { id: 53 }, { id: 54 }];
    const results = await syncCatalogTargets(targets, async (target) => {
        active++;
        maxActive = Math.max(maxActive, active);
        await new Promise(resolve => setImmediate(resolve));
        visited.push(target.id);
        active--;
        return { status: target.id === 53 ? 'failed' : 'success' };
    }, (target, result, completed, total) => {
        progress.push([target.id, result.status, completed, total]);
    });
    assert.equal(maxActive, 1);
    assert.deepEqual(visited, [52, 53, 54]);
    assert.deepEqual(progress, [[52, 'success', 1, 3], [53, 'failed', 2, 3], [54, 'success', 3, 3]]);
    assert.deepEqual(results.map(result => result.status), ['success', 'failed', 'success']);
});

test('session or transport failure stops the batch and retains already completed results', async () => {
    const visited = [];
    const results = await syncCatalogTargets([{ id: 52 }, { id: 53 }, { id: 54 }], async (target) => {
        visited.push(target.id);
        if (target.id === 53) throw new Error('Sesi berakhir');
        return { status: 'success' };
    });
    assert.deepEqual(visited, [52, 53]);
    assert.deepEqual(results.map(result => result.status), ['success', 'unconfirmed']);
    assert.equal(results[1].message, 'Sesi berakhir');
});

test('a lost response for the final account remains unconfirmed rather than reported as a SAP failure', async () => {
    const results = await syncCatalogTargets([{ id: 52 }], async () => {
        throw new Error('Failed to fetch');
    });
    assert.equal(results.length, 1);
    assert.equal(results[0].status, 'unconfirmed');
});

test('an account removed since target selection does not prevent remaining accounts from syncing', async () => {
    const results = await syncCatalogTargets([{ id: 52 }, { id: 53 }], async (target) => {
        if (target.id === 52) {
            const error = new Error('Sales tidak lagi tersedia');
            error.stopBatch = false;
            throw error;
        }
        return { status: 'success' };
    });
    assert.deepEqual(results.map(result => result.status), ['error', 'success']);
});

test('empty target selection sends no refresh requests', async () => {
    const results = await syncCatalogTargets([], () => assert.fail('No account should be refreshed'));
    assert.deepEqual(results, []);
});

const salesOptions = [
    { value: '', label: 'Semua Sales pada cabang pilihan', teamId: '' },
    { value: '52', label: 'Erry Aditya Dwiprawira · Banyuwangi · SAP 542', teamId: '1' },
    { value: '53', label: 'Budi Santoso · Surabaya · SAP 538', teamId: '2' },
    { value: '54', label: 'Érika Putri · Banyuwangi · SAP 600', teamId: '1' },
];

test('Sales search matches name, branch and SAP code regardless of case or word order', () => {
    const search = createSalesSearch(salesOptions, '');
    assert.deepEqual(search.find(' 542 ERRY ').map(option => option.value), ['52']);
    assert.deepEqual(search.find('surabaya').map(option => option.value), ['53']);
    assert.deepEqual(search.find('erika 600').map(option => option.value), ['54']);
});

test('Sales search never includes another branch and handles no matching results', () => {
    const search = createSalesSearch(salesOptions, '1');
    assert.deepEqual(search.find('budi'), []);
    assert.deepEqual(search.find(''), [salesOptions[0], salesOptions[1], salesOptions[3]]);
    assert.deepEqual(search.find('tidak ada'), []);
});

test('typing or clearing Sales search preserves the selected account until a result is chosen', () => {
    const search = createSalesSearch(salesOptions, '', '52');
    search.find('budi');
    assert.equal(search.value, '52');
    search.find('');
    assert.equal(search.value, '52');
    assert.equal(search.choose('53'), true);
    assert.equal(search.value, '53');
    search.find('tidak ada');
    assert.equal(search.choose('52'), false);
    assert.equal(search.value, '53');
});

test('all-Sales selection must be explicit and a stale foreign-branch selection is cleared', () => {
    const search = createSalesSearch(salesOptions, '1', '52');
    search.find('');
    assert.equal(search.choose(''), true);
    assert.equal(search.value, '');
    assert.equal(search.choose('53'), false);
    const movedBranch = createSalesSearch(salesOptions, '2', '52');
    assert.equal(movedBranch.value, '');
    assert.deepEqual(movedBranch.find('erry'), []);
});

test('searchable dropdown selects a matching result with the keyboard and keeps native form value', () => {
    const fixture = salesSelectFixture(salesOptions, '52');
    enhanceSalesSelect(fixture.select);
    fixture.input.focus();
    fixture.type('surabaya 538');
    assert.equal(fixture.list.children.length, 1);
    assert.equal(fixture.select.value, '52');
    assert.equal(fixture.input.getAttribute('aria-expanded'), 'true');
    assert.equal(fixture.key('Enter').defaultPrevented, true);
    assert.equal(fixture.select.value, '53');
    assert.equal(fixture.input.value, salesOptions[2].label);
    assert.equal(fixture.list.hidden, true);
});

test('no-result Enter never submits or changes the selected Sales and Escape restores its label', () => {
    const fixture = salesSelectFixture(salesOptions, '52', '1');
    enhanceSalesSelect(fixture.select);
    fixture.input.focus();
    fixture.type('budi');
    assert.equal(fixture.list.children[0].getAttribute('role'), 'status');
    assert.equal(fixture.key('Enter').defaultPrevented, true);
    assert.equal(fixture.select.value, '52');
    fixture.key('Escape');
    assert.equal(fixture.input.value, salesOptions[1].label);
    assert.equal(fixture.list.hidden, true);
    fixture.input.click();
    assert.equal(fixture.list.hidden, false);
});

test('mouse selection updates the native select and repeated initialization adds no duplicate control', () => {
    const fixture = salesSelectFixture(salesOptions);
    enhanceSalesSelect(fixture.select);
    const wrapper = fixture.wrapper;
    enhanceSalesSelect(fixture.select);
    assert.equal(fixture.wrapper, wrapper);
    fixture.input.focus();
    fixture.type('erry');
    fixture.list.children[0].click();
    assert.equal(fixture.select.value, '52');
    fixture.select.disabled = true;
    fixture.input.click();
    assert.equal(fixture.list.hidden, true);
});

test('Enter used to confirm text composition never commits a Sales selection', () => {
    const fixture = salesSelectFixture(salesOptions, '52');
    enhanceSalesSelect(fixture.select);
    fixture.input.focus();
    fixture.type('Budi');
    fixture.key('Enter', { isComposing: true });
    assert.equal(fixture.select.value, '52');
    assert.equal(fixture.list.hidden, false);
    fixture.key('Enter');
    assert.equal(fixture.select.value, '53');
});
