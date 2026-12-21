import test from 'node:test';
import assert from 'node:assert/strict';
import { UploadQueue, State, resultFromResponse } from '../../resources/js/Images/UploadQueue.js';

const ids = (n) => Array.from({ length: n }, (_, i) => ({ id: `img${i}` }));
const tick = () => new Promise((r) => setImmediate(r));

/** A sender whose answers the test controls: one promise per call. */
function manualSender() {
    const calls = [];
    const send = (item) => new Promise((resolve) => calls.push({ item, resolve, force: item.force }));
    return { send, calls };
}

test('never more than the concurrency at once, and all get sent', async () => {
    let active = 0, peak = 0;
    const sent = [];
    const send = async (item) => { active++; peak = Math.max(peak, active); await tick(); sent.push(item.id); active--; return { kind: 'ok' }; };
    const q = new UploadQueue({ send, concurrency: 3 });
    q.add(ids(10));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(peak, 3);
    assert.equal(sent.length, 10);
    assert.equal(q.summary().done, 10);
});

test('a failed image does not stop the others; Retry sends it again', async () => {
    let attempts = 0;
    const send = async (item) => (item.id === 'img1' && attempts++ === 0 ? { kind: 'error', message: 'network' } : { kind: 'ok' });
    const q = new UploadQueue({ send, concurrency: 2 });
    q.add(ids(4));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(q.items.get('img1').state, State.Failed);
    assert.equal(q.items.get('img1').error, 'network');
    assert.equal(q.summary().done, 3);
    q.retry('img1');
    while (!q.isIdle()) await tick();
    assert.equal(q.items.get('img1').state, State.Done);
});

test('a rejected send counts as a failure with its message', async () => {
    const q = new UploadQueue({ send: async () => { throw new Error('boom'); } });
    q.add(ids(1));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(q.items.get('img0').state, State.Failed);
    assert.equal(q.items.get('img0').error, 'boom');
});

test('a duplicate parks the card with all matches; the others carry on', async () => {
    const matches = [{ uuid: 'a', score: 99 }, { uuid: 'b', score: 96 }];
    const send = async (item) => (item.id === 'img0' ? { kind: 'duplicate', matches } : { kind: 'ok' });
    const q = new UploadQueue({ send });
    q.add(ids(3));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(q.items.get('img0').state, State.Duplicate);
    assert.deepEqual(q.items.get('img0').matches, matches);
    assert.equal(q.summary().done, 2);
});

test('Upload anyway resends with force; Skip and Skip all mark skipped', async () => {
    const forces = [];
    const send = async (item) => { forces.push([item.id, item.force]); return item.force ? { kind: 'ok' } : { kind: 'duplicate', matches: [{ uuid: 'x', score: 100 }] }; };
    const q = new UploadQueue({ send });
    q.add(ids(3));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(q.summary().duplicate, 3);
    q.uploadAnyway('img0');
    q.skip('img1');
    q.skipAllDuplicates();
    while (!q.isIdle()) await tick();
    assert.deepEqual(forces.filter(([id]) => id === 'img0'), [['img0', false], ['img0', true]]);
    assert.deepEqual(q.summary(), { waiting: 0, sending: 0, done: 1, failed: 0, duplicate: 0, skipped: 2 });
});

test('401 pauses the queue without failing cards; resume carries on', async () => {
    let loggedIn = false;
    const send = async () => (loggedIn ? { kind: 'ok' } : { kind: 'auth', message: 'log in' });
    const q = new UploadQueue({ send, concurrency: 1 });
    q.add(ids(3));
    q.start();
    await tick(); await tick();
    assert.equal(q.pausedForLogin, true);
    assert.equal(q.summary().failed, 0);
    assert.equal(q.summary().waiting, 3);
    loggedIn = true;
    q.resume();
    while (!q.isIdle()) await tick();
    assert.equal(q.summary().done, 3);
});

test('a refusal (422) fails the card and is not retried automatically', async () => {
    let calls = 0;
    const q = new UploadQueue({ send: async () => { calls++; return { kind: 'invalid', message: 'Tag too short' }; } });
    q.add(ids(1));
    q.start();
    while (!q.isIdle()) await tick();
    assert.equal(calls, 1);
    assert.equal(q.items.get('img0').error, 'Tag too short');
});

test('unsent count drives the leave warning; the list locks once running', async () => {
    const { send, calls } = manualSender();
    const q = new UploadQueue({ send, concurrency: 1 });
    q.add(ids(2));
    assert.equal(q.unsentCount(), 2);
    q.remove('img1');
    assert.equal(q.items.size, 1);
    q.start();
    q.remove('img0');
    assert.equal(q.items.size, 1, 'removing is refused while running');
    assert.equal(q.unsentCount(), 1);
    calls[0].resolve({ kind: 'ok' });
    await tick();
    assert.equal(q.unsentCount(), 0);
});

test('concurrency below 1 or nonsense falls back safely', () => {
    assert.equal(new UploadQueue({ send: async () => ({}), concurrency: 0 }).concurrency, 3);
    assert.equal(new UploadQueue({ send: async () => ({}), concurrency: 7.9 }).concurrency, 7);
});

test('HTTP answers map to results', () => {
    assert.deepEqual(resultFromResponse(201, {}), { kind: 'ok' });
    assert.deepEqual(resultFromResponse(200, {}), { kind: 'ok' });
    assert.deepEqual(resultFromResponse(409, { matches: [{ uuid: 'a', score: 99 }] }), { kind: 'duplicate', matches: [{ uuid: 'a', score: 99 }] });
    assert.equal(resultFromResponse(422, { errors: { tags: ["Tag 'ab': too short"] } }).message, "Tag 'ab': too short");
    assert.equal(resultFromResponse(422, { message: 'bad' }).message, 'bad');
    assert.equal(resultFromResponse(401, {}).kind, 'auth');
    assert.equal(resultFromResponse(419, {}).kind, 'auth');
    assert.equal(resultFromResponse(500, {}).kind, 'error');
    assert.equal(resultFromResponse(503, null).kind, 'error');
});
