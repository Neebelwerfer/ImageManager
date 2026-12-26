// Fakes shared by the Node tests. Not a test file itself (the glob in `npm run test:js` only runs *.test.js).
import { readFileSync } from 'node:fs';

/** An in-memory stand-in for sessionStorage / localStorage; `data` shows what is stored. */
export const memory = (initial = {}) => {
    const data = { ...initial };
    return {
        getItem: (key) => data[key] ?? null,
        setItem: (key, value) => { data[key] = value; },
        removeItem: (key) => { delete data[key]; },
        data,
    };
};

/**
 * The limits the server passes to the upload page (UploadImages::pageLimits). The JS has no copy of its own; the tests
 * use this file, and UploadPageTest fails if it no longer matches the server.
 */
export const serverLimits = JSON.parse(readFileSync(new URL('./serverLimits.json', import.meta.url), 'utf8'));
