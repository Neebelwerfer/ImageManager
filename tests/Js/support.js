// Fakes shared by the Node tests. Not a test file itself (the glob in `npm run test:js` only runs *.test.js).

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
