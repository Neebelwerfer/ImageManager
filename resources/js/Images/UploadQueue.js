// Upload queue for the browser-side upload (M3 T3.4). No browser code in here: the page hands in a `send`
// function, so Node tests can drive the queue with a fake.
//
// send(item) resolves to one of:
//   { kind: 'ok' }                      created, or the server already had this id
//   { kind: 'duplicate', matches }      409, matches = [{uuid, score}] best first
//   { kind: 'invalid', message }        422, resending gives the same answer: no Retry
//   { kind: 'auth', message }           401/419, the whole queue pauses
//   { kind: 'error', message, retryable }  failure; retryable = resending can help (network, 5xx, 429),
//                                       other refusals (403, 404, 413, ...) are permanent. Retry is manual.
// A rejected promise counts as { kind: 'error', retryable: true }.

import { DEFAULT_BUDGET_POINTS } from './UploadBudget.js';

const TOO_MANY_REQUESTS = 429;

export const State = Object.freeze({
    Waiting: 'waiting',
    Sending: 'sending',
    Done: 'done',
    Failed: 'failed',
    Duplicate: 'duplicate',
    Skipped: 'skipped',
});

/** Turns an HTTP answer into the result shape above. */
export function resultFromResponse(status, body) {
    if (status === 200 || status === 201) return { kind: 'ok' };
    if (status === 409) return { kind: 'duplicate', matches: body?.matches ?? [] };
    if (status === 422) {
        const first = body?.errors ? Object.values(body.errors).flat()[0] : null;
        return { kind: 'invalid', message: first ?? body?.message ?? 'The server refused this image' };
    }
    if (status === 401 || status === 419) return { kind: 'auth', message: 'You were logged out. Log in again, then continue.' };
    const retryable = status >= 500 || status === TOO_MANY_REQUESTS;
    return { kind: 'error', message: retryable ? `The server answered ${status}` : `The server refused this image (${status})`, retryable };
}

export class UploadQueue {
    /**
     * budgetPoints: how much may be in flight at once; costOf(item) says what one image takes (default 1 each, so the
     * budget then simply counts images). See UploadBudget.js for the real costs.
     */
    constructor({ send, budgetPoints = DEFAULT_BUDGET_POINTS, costOf = () => 1, onChange = () => {} }) {
        this.send = send;
        this.budgetPoints = Math.max(1, Math.floor(budgetPoints) || DEFAULT_BUDGET_POINTS);
        this.costOf = costOf;
        this.onChange = onChange;
        this.activePoints = 0;
        this.items = new Map();
        this.running = false;
        this.pausedForLogin = false;
        this.activeCount = 0;
    }

    /** Item: { id, ...anything the sender needs }. The queue adds state, error, retryable, matches, force. */
    add(newItems) {
        for (const item of newItems) {
            this.items.set(item.id, { ...item, state: State.Waiting, error: null, retryable: false, matches: [], force: false });
        }
        this.#changed();
    }

    start() {
        this.running = true;
        this.pausedForLogin = false;
        this.#fill();
    }

    /** After a 401/419 pause: carry on with what is left. Cards that hit the login wall are waiting again. */
    resume() {
        this.start();
    }

    retry(id) {
        const item = this.items.get(id);
        if (item?.state !== State.Failed || !item.retryable) return;
        this.#requeue(item, false);
    }

    /** Duplicate card: send it again with force. */
    uploadAnyway(id) {
        const item = this.items.get(id);
        if (item?.state !== State.Duplicate) return;
        this.#requeue(item, true);
    }

    skip(id) {
        const item = this.items.get(id);
        if (item?.state !== State.Duplicate) return;
        item.state = State.Skipped;
        this.#changed();
    }

    skipAllDuplicates() {
        for (const item of this.items.values()) {
            if (item.state === State.Duplicate) item.state = State.Skipped;
        }
        this.#changed();
    }

    /** Images the leave-page warning is about: not yet stored and not deliberately skipped. */
    unsentCount() {
        return [...this.items.values()].filter((i) => [State.Waiting, State.Sending, State.Failed, State.Duplicate].includes(i.state)).length;
    }

    summary() {
        const counts = Object.fromEntries(Object.values(State).map((s) => [s, 0]));
        for (const item of this.items.values()) counts[item.state]++;
        return counts;
    }

    /** True when nothing is waiting or sending (failed and duplicate cards may still need the user). */
    isIdle() {
        return this.activeCount === 0 && ![...this.items.values()].some((i) => i.state === State.Waiting);
    }

    #requeue(item, force) {
        item.state = State.Waiting;
        item.error = null;
        item.retryable = false;
        item.force = force;
        this.#changed();
        if (this.running) this.#fill();
    }

    /**
     * Starts images in list order while the budget has room. The first waiting image that does not fit makes the queue wait
     * (no skipping ahead), so a big image is never starved by small ones behind it. An image dearer than the whole budget
     * still runs, alone.
     */
    #fill() {
        while (this.running && !this.pausedForLogin) {
            const next = [...this.items.values()].find((i) => i.state === State.Waiting);
            if (!next) break;
            const rawCost = Number(this.costOf(next));
            // A cost that is not a number must not switch the budget off: treat it as the whole budget (that image runs alone).
            const costPoints = Number.isFinite(rawCost) ? Math.min(Math.max(1, rawCost), this.budgetPoints) : this.budgetPoints;
            if (this.activeCount > 0 && this.activePoints + costPoints > this.budgetPoints) break;
            this.#sendOne(next, costPoints);
        }
    }

    async #sendOne(item, costPoints) {
        item.state = State.Sending;
        this.activeCount++;
        this.activePoints += costPoints;
        this.#changed();

        let result;
        try {
            result = await this.send(item);
        } catch (e) {
            result = { kind: 'error', message: e?.message || 'The upload failed', retryable: true };
        }

        this.activeCount--;
        this.activePoints -= costPoints;
        switch (result.kind) {
            case 'ok': item.state = State.Done; break;
            case 'duplicate': item.state = State.Duplicate; item.matches = result.matches ?? []; break;
            case 'auth':
                // Not the image's fault: back to waiting, and stop starting new sends until the user logs in again.
                item.state = State.Waiting;
                this.pausedForLogin = true;
                break;
            default:
                item.state = State.Failed;
                item.error = result.message ?? 'The upload failed';
                // Only an 'error' the sender marks retryable can change on a resend; a refusal ('invalid') never does.
                item.retryable = result.kind === 'error' && result.retryable !== false;
        }
        this.#changed();
        this.#fill();
    }

    #changed() {
        this.onChange(this);
    }
}
