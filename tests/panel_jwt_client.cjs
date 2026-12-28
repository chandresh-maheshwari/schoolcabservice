const assert = require('node:assert/strict');
const fs = require('node:fs');
const vm = require('node:vm');
const path = require('node:path');
const token = offset => 'fixture.' + Buffer.from(JSON.stringify({
    exp: Math.floor(Date.now() / 1000) + offset,
})).toString('base64url') + '.fixture';

async function run() {
    let saved = token(-10);
    let refreshes = 0;
    let refreshStatus = 200;
    let redirect;
    let transport;
    const calls = [];
    const context = {
        URL, Headers, Request, Response, atob, FormData, navigator: {},
        location: { href: 'https://school.test/admin', origin: 'https://school.test', replace(url) { redirect = url; } },
        document: {
            readyState: 'loading', hidden: true,
            currentScript: { dataset: { refresh: '/api/refreshToken', login: '/admin/login' } },
            addEventListener() {}, querySelector() { return null; },
        },
        localStorage: {
            getItem() { return saved; },
            setItem(key, value) { saved = value; },
            removeItem() { saved = null; },
        },
        jQuery: { ajaxSetup() {}, ajaxTransport(type, factory) { transport = factory; } },
        async fetch(url, options = {}) {
            if (url === '/api/refreshToken') {
                refreshes++;
                return Response.json({ token: token(3600 + refreshes) }, { status: refreshStatus });
            }
            calls.push([url, new Headers(options.headers).get('Authorization')]);
            if (url === '/api/retry') return new Response('', { status: 401, headers: { 'X-Token-Expired': '1' } });
            return new Response('');
        },
    };
    context.window = context;
    for (const file of ['panel-jwt.js', 'common_js.js']) {
        vm.runInNewContext(fs.readFileSync(path.join(__dirname, '../public/js', file), 'utf8'), context);
    }
    await Promise.all([context.fetch('/api/a'), context.fetch('/api/b')]);
    assert.equal(refreshes, 1);
    assert(calls.every(([, header]) => header === 'Bearer ' + saved));
    await context.fetch('https://external.test/api/test');
    assert.equal(calls.at(-1)[1], null);
    await context.fetch('/api/retry');
    assert.equal(calls.filter(([url]) => url === '/api/retry').length, 2);
    saved = token(-5);
    let sent;
    const xhr = { open() {}, setRequestHeader(key, value) { this[key] = value; }, send() { sent = this.Authorization; } };
    await transport({ async: true, url: '/api/table', xhr: () => xhr }).send({}, () => {});
    assert.equal(sent, 'Bearer ' + saved);
    saved = token(-5);
    refreshStatus = 503;
    await assert.rejects(context.fetch('/api/a'));
    assert(saved && !redirect);
    refreshStatus = 401;
    await assert.rejects(context.fetch('/api/a'));
    assert.equal(saved, null);
    assert.equal(redirect, '/admin/login');
    console.log('Panel fetch, jQuery, single refresh, retry and error handling passed');
}
run().catch(error => { console.error(error); process.exitCode = 1; });
