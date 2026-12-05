import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../resources/js/admin-notifications.js', import.meta.url), 'utf8');
const element = (properties = {}) => ({
    events: {}, attributes: {}, hidden: false, textContent: '',
    addEventListener(name, callback) { this.events[name] = callback; },
    setAttribute(name, value) { this.attributes[name] = value; },
    focus() { this.focused = true; },
    ...properties,
});

const setup = (initialCount = 1) => {
    const bell = element();
    const badge = element();
    const items = element({ innerHTML: 'Initial notifications', scrollTop: 16, focused: false, contains() { return this.focused; } });
    const form = element({ action: 'https://avx.test/user/notifications/read-all' });
    const readButton = element({ disabled: false });
    const status = element();
    const close = element({ hidden: true });
    const fields = { bell, badge, items, status, close };
    const root = element({
        open: false, dataset: { unreadCount: String(initialCount), notificationsUrl: 'https://avx.test/user/notifications' },
        querySelector(selector) {
            if (selector === '[data-notifications-read-all]') { return form; }
            if (selector === '[data-notifications-read-button]') { return readButton; }
            return fields[selector.slice(19, -1)];
        },
        contains: (target) => target === bell,
    });
    const document = element({ querySelector: () => root, hidden: false, activeElement: null });
    const window = element({ fetch: true });
    const timers = new Map();
    const requests = [];
    let response = { count: 1, html: 'One unread notification' };
    let responseStatus = 200;
    let offline = false;
    let timerId = 0;
    runInNewContext(source, {
        document, window,
        AbortSignal: { timeout: () => ({}) },
        FormData: class { constructor() { this.csrf = 'form-csrf-token'; } },
        setTimeout: (callback) => { timers.set(++timerId, callback); return timerId; },
        clearTimeout: (id) => timers.delete(id),
        fetch: async (url, options) => {
            requests.push({ url, options });
            if (offline) { throw new TypeError('Offline'); }
            return { ok: responseStatus < 400, status: responseStatus, json: async () => response };
        },
    });
    return {
        root, bell, badge, items, form, readButton, status, close, document, window, timers, requests,
        respond: (data, code = 200) => { response = data; responseStatus = code; },
        offline: () => { offline = true; },
        poll: async () => {
            const [id, callback] = [...timers].at(-1);
            timers.delete(id);
            await callback();
        },
        submit: () => form.events.submit({ preventDefault() {} }),
    };
};

test('the badge refreshes its count and announces unread notifications', async () => {
    const ui = setup();
    ui.respond({ count: 4, html: 'Four notifications' });
    await ui.poll();
    assert.equal(ui.badge.textContent, '4');
    assert.equal(ui.badge.hidden, false);
    assert.equal(ui.bell.attributes['aria-label'], 'Notifications, 4 unread');
    assert.equal(ui.items.innerHTML, 'Four notifications');
    assert.equal(ui.items.scrollTop, 16);
    assert.match(ui.status.textContent, /4 unread notifications/);
});

test('large counts are shortened and the badge disappears when everything is read', async () => {
    const ui = setup();
    ui.respond({ count: 125, html: 'Many notifications' });
    await ui.poll();
    assert.equal(ui.badge.textContent, '99+');
    assert.match(ui.bell.attributes['aria-label'], /125 unread/);
    ui.respond({ count: 0, html: 'Caught up' });
    await ui.poll();
    assert.equal(ui.badge.hidden, true);
    assert.equal(ui.readButton.disabled, true);
});

test('opening the bell refreshes with GET and does not mark notifications read', async () => {
    const ui = setup();
    ui.root.open = true;
    ui.root.events.toggle();
    await Promise.resolve();
    assert.equal(ui.requests.length, 1);
    assert.equal(ui.requests[0].options.method, undefined);
    assert.equal(ui.requests[0].url, 'https://avx.test/user/notifications');
});

test('mark all read posts the CSRF form and clears the badge after success', async () => {
    const ui = setup();
    ui.respond({ count: 0, html: 'Caught up' });
    await ui.submit();
    assert.equal(ui.requests[0].options.method, 'POST');
    assert.equal(ui.requests[0].options.body.csrf, 'form-csrf-token');
    assert.equal(ui.requests[0].options.credentials, 'same-origin');
    assert.equal(ui.badge.hidden, true);
    assert.equal(ui.readButton.disabled, true);
});

test('a failed read operation preserves unread notifications and allows a retry', async () => {
    const ui = setup();
    ui.offline();
    await ui.submit();
    assert.equal(ui.items.innerHTML, 'Initial notifications');
    assert.equal(ui.readButton.disabled, false);
    assert.match(ui.status.textContent, /Please try again/);
});

test('background updates do not replace a notification link holding keyboard focus', async () => {
    const ui = setup();
    ui.items.focused = true;
    ui.respond({ count: 2, html: 'Updated notifications' });
    await ui.poll();
    assert.equal(ui.items.innerHTML, 'Initial notifications');
    assert.equal(ui.badge.textContent, '2');
});

test('Escape closes the panel and restores focus to the bell', () => {
    const ui = setup();
    ui.root.open = true;
    let prevented = false;
    ui.root.events.keydown({ key: 'Escape', preventDefault() { prevented = true; } });
    assert.equal(prevented, true);
    assert.equal(ui.root.open, false);
    assert.equal(ui.bell.focused, true);
});

test('sign-in expiry stops polling instead of repeatedly requesting private data', async () => {
    const ui = setup();
    ui.root.open = true;
    ui.respond({}, 419);
    await ui.poll();
    assert.equal(ui.timers.size, 0);
    assert.match(ui.status.textContent, /sign-in/);
});

test('updates pause while the document is hidden', () => {
    const ui = setup();
    ui.document.hidden = true;
    ui.document.events.visibilitychange();
    assert.equal(ui.timers.size, 0);
    assert.equal(ui.requests.length, 0);
});
