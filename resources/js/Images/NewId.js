// A unique id for one upload card. crypto.randomUUID exists only on secure pages (https or localhost), and the app
// is served over plain http on the home network; crypto.getRandomValues works everywhere.
const ID_BYTES = 16;

export function newId(cryptoApi = globalThis.crypto) {
    if (cryptoApi && typeof cryptoApi.randomUUID === 'function') return cryptoApi.randomUUID();
    const bytes = new Uint8Array(ID_BYTES);
    if (cryptoApi && typeof cryptoApi.getRandomValues === 'function') {
        cryptoApi.getRandomValues(bytes);
    } else {
        for (let i = 0; i < ID_BYTES; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    return Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
}
