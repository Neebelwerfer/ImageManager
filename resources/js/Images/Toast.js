// Small messages that appear for a few seconds (bottom of the screen) and go away by themselves.
// Sent from the server with $this->dispatch('toast', message: '...', kind: 'success'|'info'|'error') or from the
// browser with window.dispatchEvent(new CustomEvent('toast', {detail: {message, kind}})).
export const TOAST_SECONDS = 5;
export const TOAST_ERROR_SECONDS = 8; // an error is read more slowly than a confirmation
const KINDS = ['success', 'info', 'error'];
const MAX_TOASTS_AT_ONCE = 3;

export function toastArea(setTimer = (fn, ms) => setTimeout(fn, ms)) {
    return {
        toasts: [],
        nextId: 1,

        add(detail) {
            const message = typeof detail?.message === 'string' ? detail.message.trim() : '';
            if (message === '') return;
            const kind = KINDS.includes(detail.kind) ? detail.kind : 'info';
            const id = this.nextId++;
            this.toasts.push({ id, message, kind });
            if (this.toasts.length > MAX_TOASTS_AT_ONCE) this.toasts.shift();
            setTimer(() => this.dismiss(id), (kind === 'error' ? TOAST_ERROR_SECONDS : TOAST_SECONDS) * 1000);
        },

        dismiss(id) {
            this.toasts = this.toasts.filter((t) => t.id !== id);
        },
    };
}
