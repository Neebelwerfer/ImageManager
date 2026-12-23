// A unique id for one upload card; the server uses it as the image's uuid and accepts only a version 4 UUID.
// crypto.randomUUID exists only on secure pages (https or localhost), and the app is served over plain http on the
// home network; crypto.getRandomValues works everywhere, so the UUID is built from it.
const UUID_BYTES = 16;
const VERSION_4_BITS = 0x40;
const VARIANT_BITS = 0x80;

export function newId(cryptoApi = globalThis.crypto) {
    if (cryptoApi && typeof cryptoApi.randomUUID === 'function') return cryptoApi.randomUUID();
    const bytes = new Uint8Array(UUID_BYTES);
    if (cryptoApi && typeof cryptoApi.getRandomValues === 'function') {
        cryptoApi.getRandomValues(bytes);
    } else {
        for (let i = 0; i < UUID_BYTES; i++) bytes[i] = Math.floor(Math.random() * 256);
    }
    bytes[6] = (bytes[6] & 0x0f) | VERSION_4_BITS;
    bytes[8] = (bytes[8] & 0x3f) | VARIANT_BITS;
    const hex = Array.from(bytes, (b) => b.toString(16).padStart(2, '0')).join('');
    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}
