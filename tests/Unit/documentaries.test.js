import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import { test } from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync(new URL('../../resources/js/documentaries.js', import.meta.url), 'utf8');
const element = (properties = {}) => ({
    events: {}, attributes: {}, textContent: '', hidden: false,
    addEventListener(name, callback) { this.events[name] = callback; },
    setAttribute(name, value) { this.attributes[name] = value; },
    getAttribute(name) { return this.attributes[name] ?? null; },
    removeAttribute(name) { delete this.attributes[name]; },
    ...properties,
});

const setup = ({ mobile = false } = {}) => {
    let plays = 0;
    let pauses = 0;
    let loads = 0;
    let playback = () => Promise.resolve();
    const video = element({
        play() { plays += 1; return playback(); },
        pause() { pauses += 1; },
        load() { loads += 1; },
        focus() { this.focused = true; },
        scrollIntoView() { this.scrolled = true; },
        error: null,
    });
    const choices = ['Calibration', 'Day 1', 'Day 2'].map((title, index) => {
        const state = element();
        return element({
            href: `https://avx.test/film-${index}.mp4`,
            dataset: { filmTitle: title, filmBatch: 'Batch 1', filmDescription: `Description ${index}`, filmPoster: `poster-${index}.jpg`, filmDuration: `0:${index + 10}` },
            attributes: index === 0 ? { 'aria-current': 'true' } : {},
            state,
            querySelector: () => state,
        });
    });
    const fields = Object.fromEntries(['title', 'batch', 'duration', 'description', 'position', 'status', 'error', 'fallback'].map((key) => [key, element()]));
    fields.error.hidden = true;
    const player = {
        querySelector: (selector) => selector === '[data-documentary-video]' ? video : fields[selector.slice(18, -1)],
        querySelectorAll: () => choices,
    };
    const windowEvents = {};
    runInNewContext(source, {
        document: { querySelector: () => player },
        window: { matchMedia: () => ({ matches: mobile }), addEventListener: (name, callback) => { windowEvents[name] = callback; } },
    });
    return {
        video, choices, fields, windowEvents,
        counts: () => ({ plays, pauses, loads }),
        playback: (callback) => { playback = callback; },
        select: (index, properties = {}) => {
            let prevented = false;
            choices[index].events.click({ button: 0, preventDefault() { prevented = true; }, ...properties });
            return prevented;
        },
    };
};

test('initial render leaves playback and loading under the visitors control', () => {
    assert.deepEqual(setup().counts(), { plays: 0, pauses: 0, loads: 0 });
});

test('selecting another film replaces the source, details, poster, and active choice', () => {
    const ui = setup();
    assert.equal(ui.select(1), true);
    assert.deepEqual(ui.counts(), { plays: 1, pauses: 1, loads: 1 });
    assert.equal(ui.video.src, ui.choices[1].href);
    assert.equal(ui.video.poster, 'poster-1.jpg');
    assert.equal(ui.fields.title.textContent, 'Day 1');
    assert.equal(ui.fields.description.textContent, 'Description 1');
    assert.equal(ui.fields.position.textContent, '02 / 03');
    assert.equal(ui.fields.fallback.href, ui.choices[1].href);
    assert.equal(ui.choices[0].getAttribute('aria-current'), null);
    assert.equal(ui.choices[1].getAttribute('aria-current'), 'true');
    assert.equal(ui.choices[1].state.textContent, 'Selected');
});

test('reselecting the current film resumes without reloading or losing position', () => {
    const ui = setup();
    ui.video.currentTime = 7;
    ui.select(0);
    assert.deepEqual(ui.counts(), { plays: 1, pauses: 0, loads: 0 });
    assert.equal(ui.video.currentTime, 7);
});

test('modified clicks preserve native new-tab and direct-file navigation', () => {
    const ui = setup();
    assert.equal(ui.select(1, { ctrlKey: true }), false);
    assert.equal(ui.select(1, { metaKey: true }), false);
    assert.equal(ui.select(1, { button: 1 }), false);
    assert.deepEqual(ui.counts(), { plays: 0, pauses: 0, loads: 0 });
});

test('blocked playback provides a play prompt without an unhandled rejection', async () => {
    const ui = setup();
    ui.playback(() => Promise.reject(new Error('Playback requires interaction')));
    ui.select(1);
    await Promise.resolve();
    assert.match(ui.fields.status.textContent, /Press play/);
});

test('a late playback rejection cannot replace the newly selected films status', async () => {
    const ui = setup();
    let rejectEarlier;
    ui.playback(() => new Promise((resolve, reject) => { rejectEarlier = reject; }));
    ui.select(1);
    ui.playback(() => Promise.resolve());
    ui.select(2);
    ui.video.events.playing();
    rejectEarlier(new Error('Cancelled by selection'));
    await Promise.resolve();
    assert.match(ui.fields.status.textContent, /Now playing: Batch 1 — Day 2/);
});

test('a decoding error shows the direct-file fallback and selecting a new film clears it', () => {
    const ui = setup();
    ui.video.error = { code: 4 };
    ui.video.events.error();
    assert.equal(ui.fields.error.hidden, false);
    ui.video.error = null;
    ui.select(2);
    assert.equal(ui.fields.error.hidden, true);
    assert.equal(ui.fields.fallback.href, ui.choices[2].href);
});

test('mobile selection brings the player into view and leaving pauses playback', () => {
    const ui = setup({ mobile: true });
    ui.select(1);
    assert.equal(ui.video.focused, true);
    assert.equal(ui.video.scrolled, true);
    ui.windowEvents.pagehide();
    assert.equal(ui.counts().pauses, 2);
});
