import test from 'node:test';
import assert from 'node:assert/strict';
import {readFileSync} from 'node:fs';
import vm from 'node:vm';

const asset = name => readFileSync(new URL('../../public/' + name, import.meta.url));
const origin = 'https://example.test';

test('manifest has correctly sized icons and only local shortcuts', () => {
    const manifest = JSON.parse(asset('manifest.webmanifest'));
    assert.equal(manifest.display, 'standalone');
    assert.equal(manifest.start_url, '/dashboard');
    for (const icon of manifest.icons) {
        const bytes = asset(icon.src.slice(1));
        assert.equal(icon.sizes, bytes.readUInt32BE(16) + 'x' + bytes.readUInt32BE(20));
    }
    for (const shortcut of manifest.shortcuts) assert.equal(new URL(shortcut.url, origin).origin, origin);
});

test('offline cache only contains static assets and never intercepts payments, writes or account JSON', async () => {
    const handlers = {};
    const cached = new Map();
    const cache = {
        addAll: paths => paths.forEach(path => cached.set(path, asset(path.slice(1)))),
        match: path => cached.get(path),
    };
    vm.runInNewContext(asset('sw.js').toString(), {
        self: {location: {origin}, addEventListener: (name, listener) => handlers[name] = listener},
        caches: {open: async () => cache}, URL, fetch: async () => { throw Error('offline'); },
    });
    let install;
    handlers.install({waitUntil: work => install = work});
    await install;
    assert.deepEqual([...cached.keys()], ['/offline.html','/offline.js','/icon-192.png','/icon-512.png']);
    function visit(path, method = 'GET', mode = 'navigate') {
        let result;
        handlers.fetch({request: {url: new URL(path, origin).href, method, mode}, respondWith: response => result = response});
        return result;
    }
    assert.deepEqual(await visit('/dashboard'), asset('offline.html'));
    assert.equal(visit('/invoices','POST'), undefined);
    assert.equal(visit('/pay/private'), undefined);
    assert.equal(visit('/dashboard/activity','GET','cors'), undefined);
    assert.equal(visit('https://other.example/dashboard'), undefined);
    assert.equal(visit('/my-invoices/statement'), undefined);
});

test('offline view displays fresh counts and discards expired data', () => {
    for (const hours of [1,25]) {
        const elements = {'#snapshot': {hidden:true}, '#clear': {addEventListener(){}}, '#timestamp':{}, '#counts':{}};
        let erased = false;
        vm.runInNewContext(asset('offline.js').toString(), {
            document: {querySelector: id => elements[id]}, setTimeout() {},
            localStorage: {
                getItem: () => JSON.stringify({open:3, late:2, receipts:4, time:Date.now()-hours*3600000}),
                removeItem: () => erased = true,
            },
        });
        assert.equal(erased, hours > 24);
        assert.equal(elements['#snapshot'].hidden, hours > 24);
        if (!erased) assert.match(elements['#counts'].textContent,/3 open · 2 overdue · 4 receipts/);
    }
});

test('opt-in foreground alerts ignore baseline, duplicates and hidden tabs', async () => {
    const entries = new Map();
    const elements = {};
    const tools = {
        dataset: {key: 'session', activity: '/dashboard/activity?workspace=1'},
        querySelector: selector => elements[selector] ??= {},
    };
    const messages = [];
    let check;
    let counts = {receipts: 4, late: 1, open: 5};
    const document = {hidden:false, querySelector: () => tools, addEventListener() {}};
    vm.runInNewContext(readFileSync(new URL('../../resources/js/mobile.js',import.meta.url),'utf8'), {
        document, window: {isSecureContext:true, Notification:{}, addEventListener() {}},
        navigator: {serviceWorker:{register: async () => {}, ready: Promise.resolve({
            showNotification: async (_, options) => messages.push(options.body),
        })}},
        Notification: {permission:'granted', requestPermission:async () => 'granted'},
        localStorage: {getItem:key => entries.get(key) ?? null, setItem:(key,value) => entries.set(key,value), removeItem:key => entries.delete(key)},
        fetch: async () => ({ok:true, json:async () => counts}), AbortSignal,
        setInterval: fn => check = fn,
    });
    await new Promise(resolve => setImmediate(resolve));
    await elements['[data-alerts]'].onclick();
    await check();
    assert.equal(messages.length,0);
    document.hidden = true;
    counts = {receipts:5, late:2, open:5};
    await check();
    assert.equal(messages.length,0);
    document.hidden = false;
    await check();
    await check();
    assert.deepEqual(messages,['A payment was recorded. More invoices are overdue.']);
    await elements['[data-alerts]'].onclick();
    counts.receipts++;
    await check();
    assert.equal(messages.length,1);
});

test('background push shows only predefined text and opens the dashboard', async () => {
    const handlers = {};
    const messages = [];
    const opened = [];
    vm.runInNewContext(asset('sw.js').toString(), {
        self: {
            addEventListener: (name, callback) => handlers[name] = callback,
            registration: {showNotification: (title, options) => messages.push(options.body)},
            clients: {openWindow: url => opened.push(url)},
        },
    });
    handlers.push({data:{json:()=>({paid:true,late:true,extra:'private'})},waitUntil() {}});
    assert.deepEqual(messages,['A payment was recorded. More invoices are overdue.']);
    handlers.notificationclick({notification:{close(){}},waitUntil() {}});
    assert.deepEqual(opened,['/dashboard']);
});
