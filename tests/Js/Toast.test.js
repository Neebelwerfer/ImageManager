import test from 'node:test';
import assert from 'node:assert/strict';
import { toastArea, TOAST_SECONDS, TOAST_ERROR_SECONDS } from '../../resources/js/Images/Toast.js';

function area() {
    const timers = [];
    const a = toastArea((fn, ms) => timers.push({ fn, ms }));
    return { a, timers };
}

test('a toast shows and goes away after its time', () => {
    const { a, timers } = area();
    a.add({ message: 'Done', kind: 'success' });
    assert.equal(a.toasts.length, 1);
    assert.equal(timers[0].ms, TOAST_SECONDS * 1000);
    timers[0].fn();
    assert.equal(a.toasts.length, 0);
});

test('an error stays longer than a confirmation', () => {
    const { a, timers } = area();
    a.add({ message: 'Failed', kind: 'error' });
    assert.equal(timers[0].ms, TOAST_ERROR_SECONDS * 1000);
    assert.ok(TOAST_ERROR_SECONDS > TOAST_SECONDS);
});

test('an empty or missing message shows nothing; an unknown kind becomes info', () => {
    const { a } = area();
    a.add({ message: '   ' }); a.add({}); a.add(undefined);
    assert.equal(a.toasts.length, 0);
    a.add({ message: 'Hello', kind: 'weird' });
    assert.equal(a.toasts[0].kind, 'info');
});

test('only the newest few toasts are kept, and dismissing one leaves the others', () => {
    const { a } = area();
    for (let i = 1; i <= 5; i++) a.add({ message: 'm' + i });
    assert.deepEqual(a.toasts.map((t) => t.message), ['m3', 'm4', 'm5']);
    a.dismiss(a.toasts[1].id);
    assert.deepEqual(a.toasts.map((t) => t.message), ['m3', 'm5']);
});
