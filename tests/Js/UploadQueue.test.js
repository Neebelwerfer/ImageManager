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

test('never more than the budget at once, and all get sent', async () => {
    let active = 0, peak = 0;
    const sent = [];
    const send = async (item) => { active++; peak = Math.max(peak, active); await tick(); sent.push(item.id); active--; return { kind: 'ok' }; };
    const q = new UploadQueue({ send, budgetPoints: 3 });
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
    const q = new UploadQueue({ send, budgetPoints: 2 });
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
    const q = new UploadQueue({ send, budgetPoints: 1 });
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

test('unsent count drives the leave warning', async () => {
    const { send, calls } = manualSender();
    const q = new UploadQueue({ send, budgetPoints: 1 });
    q.add(ids(2));
    assert.equal(q.unsentCount(), 2);
    q.start();
    assert.equal(q.unsentCount(), 2, 'one is sending, one waits: both are still unsent');
    calls[0].resolve({ kind: 'ok' });
    await tick();
    assert.equal(q.unsentCount(), 1);
    calls[1].resolve({ kind: 'ok' });
    await tick();
    assert.equal(q.unsentCount(), 0);
});

test('a budget below 1 or nonsense falls back safely', () => {
    assert.equal(new UploadQueue({ send: async () => ({}), budgetPoints: 0 }).budgetPoints, 6);
    assert.equal(new UploadQueue({ send: async () => ({}), budgetPoints: 7.9 }).budgetPoints, 7);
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

test('only answers where resending can help are retryable', () => {
    for (const status of [500, 502, 503, 429]) assert.equal(resultFromResponse(status, null).retryable, true, `status ${status}`);
    for (const status of [403, 404, 413]) assert.equal(resultFromResponse(status, null).retryable, false, `status ${status}`);
});

test('a refused card offers no retry; a network failure does', async () => {
    let calls = 0;
    const answers = { img0: { kind: 'invalid', message: 'That category can not be used.' }, img1: { kind: 'error', message: 'Network error', retryable: true }, img2: { kind: 'error', message: 'refused (403)', retryable: false } };
    const q = new UploadQueue({ send: async (item) => { calls++; return answers[item.id]; } });
    q.add(ids(3));
    q.start();
    while (!q.isIdle()) await tick();
    assert.deepEqual(['img0', 'img1', 'img2'].map((id) => q.items.get(id).retryable), [false, true, false]);
    assert.equal(q.items.get('img0').error, 'That category can not be used.');

    q.retry('img0');
    q.retry('img2');
    assert.equal(q.items.get('img0').state, State.Failed, 'retry of a refusal is ignored');
    assert.equal(q.items.get('img2').state, State.Failed);
    q.retry('img1');
    while (!q.isIdle()) await tick();
    assert.equal(calls, 4, 'only the network failure was sent again');
});

test('a sender that throws counts as a retryable failure', async () => {
    const q = new UploadQueue({ send: async () => { throw new Error('boom'); } });
    q.add(ids(1));
    q.start();
    while (!q.isIdle()) await tick();
    assert.deepEqual([q.items.get('img0').state, q.items.get('img0').retryable], [State.Failed, true]);
});

// ---------- M15: the size budget ----------

import { costOfFile, COST_SMALL_POINTS, COST_MEDIUM_POINTS, COST_LARGE_POINTS, SMALL_FILE_MAX_BYTES, MEDIUM_FILE_MAX_BYTES } from '../../resources/js/Images/UploadBudget.js';

const MB = 1024 * 1024;
const sized = (list) => list.map(([id, sizeMb]) => ({ id, sizeMb }));
const costByMb = (item) => costOfFile(item.sizeMb * MB);

/** Runs the queue with a manual sender and returns what is in flight after each step. */
function budgetQueue(items, budgetPoints = 6) {
    const { send, calls } = manualSender();
    const q = new UploadQueue({ send, budgetPoints, costOf: costByMb });
    q.add(sized(items));
    q.start();
    const inFlight = () => calls.filter((c) => !c.done).map((c) => c.item.id);
    const finish = async (id) => { const call = calls.find((c) => c.item.id === id); call.done = true; call.resolve({ kind: 'ok' }); await tick(); };
    return { q, calls, inFlight, finish };
}

test('costs by size: under 1 MB is small, under 10 MB medium, from 10 MB large', () => {
    assert.equal(costOfFile(SMALL_FILE_MAX_BYTES - 1), COST_SMALL_POINTS);
    assert.equal(costOfFile(SMALL_FILE_MAX_BYTES), COST_MEDIUM_POINTS);
    assert.equal(costOfFile(MEDIUM_FILE_MAX_BYTES - 1), COST_MEDIUM_POINTS);
    assert.equal(costOfFile(MEDIUM_FILE_MAX_BYTES), COST_LARGE_POINTS);
});

test('small images go three at a time, medium two, large one', async () => {
    assert.deepEqual(budgetQueue([['a', 0.5], ['b', 0.5], ['c', 0.5], ['d', 0.5]]).inFlight(), ['a', 'b', 'c']);
    assert.deepEqual(budgetQueue([['a', 5], ['b', 5], ['c', 5]]).inFlight(), ['a', 'b']);
    assert.deepEqual(budgetQueue([['a', 23], ['b', 0.5], ['c', 0.5]]).inFlight(), ['a']);
});

test('mixes fit by their sum: one medium and one small run together', () => {
    assert.deepEqual(budgetQueue([['a', 5], ['b', 0.5], ['c', 0.5]]).inFlight(), ['a', 'b']);
});

test('strict list order: a big image at the head is not starved and small ones behind it do not jump ahead', async () => {
    const { inFlight, finish } = budgetQueue([['s1', 0.5], ['big', 23], ['s2', 0.5], ['s3', 0.5]]);
    assert.deepEqual(inFlight(), ['s1'], 'the big one waits for the budget, s2 and s3 wait behind it');
    await finish('s1');
    assert.deepEqual(inFlight(), ['big']);
    await finish('big');
    assert.deepEqual(inFlight(), ['s2', 's3']);
});

test('the budget is never exceeded while everything is sent', async () => {
    const sizes = [0.2, 12, 3, 0.4, 0.4, 25, 0.1, 6, 6, 0.9, 40, 2];
    let points = 0, peak = 0;
    const send = async (item) => { points += costByMb(item); peak = Math.max(peak, points); await tick(); points -= costByMb(item); return { kind: 'ok' }; };
    const q = new UploadQueue({ send, budgetPoints: 6, costOf: costByMb });
    q.add(sized(sizes.map((mb, i) => [`i${i}`, mb])));
    q.start();
    while (!q.isIdle()) await tick();
    assert.ok(peak <= 6, `peak was ${peak}`);
    assert.equal(q.summary().done, sizes.length);
});

test('an image dearer than the whole budget still runs, alone', async () => {
    const { inFlight, finish } = budgetQueue([['big', 30], ['small', 0.5]], 3);
    assert.deepEqual(inFlight(), ['big']);
    await finish('big');
    assert.deepEqual(inFlight(), ['small']);
});

test('a retried big image goes first again and still waits for room', async () => {
    const { q, calls, inFlight, finish } = budgetQueue([['big', 23], ['s1', 0.5]]);
    calls[0].done = true; calls[0].resolve({ kind: 'error', message: 'network', retryable: true }); await tick();
    assert.equal(q.items.get('big').state, State.Failed);
    assert.deepEqual(inFlight(), ['s1'], 'the small one behind it went on');
    q.retry('big');
    assert.deepEqual(inFlight(), ['s1'], 'the big one is waiting for the budget');
    await finish('s1');
    assert.deepEqual(inFlight(), ['big']);
});

test('a login pause stops new starts and gives the budget back', async () => {
    const { q, calls, inFlight } = budgetQueue([['a', 0.5], ['b', 0.5], ['c', 0.5], ['d', 0.5]]);
    calls[0].done = true; calls[0].resolve({ kind: 'auth', message: 'logged out' }); await tick();
    assert.equal(q.pausedForLogin, true);
    assert.deepEqual(inFlight(), ['b', 'c'], 'nothing new starts while paused');
    assert.equal(q.activePoints, 2 * COST_SMALL_POINTS);
});

test('a cost that is not a number counts as the whole budget instead of switching the budget off', async () => {
    const { send, calls } = manualSender();
    const q = new UploadQueue({ send, budgetPoints: 6, costOf: () => NaN });
    q.add(ids(3));
    q.start();
    assert.equal(calls.length, 1, 'one at a time');
    assert.ok(Number.isFinite(q.activePoints));
    calls[0].resolve({ kind: 'ok' }); await tick();
    assert.equal(calls.length, 2);
});
