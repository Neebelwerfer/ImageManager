// Exact copies inside one upload batch (M3 review round 1). Only files of the same byte size are hashed, so a
// normal batch hashes nothing. The server keeps its own exact check against stored images; this only stops the
// same file being sent twice from one batch. No browser code in here, so Node tests can run it.

/**
 * entries: [{ id, sizeBytes }] in list order. hashOf(entry) resolves to a hash string, or null when it can not hash.
 * Returns the ids of entries that are byte-identical to an earlier entry (the first of each group is kept).
 */
export async function findBatchCopies(entries, hashOf) {
    const bySize = new Map();
    for (const entry of entries) {
        bySize.set(entry.sizeBytes, [...(bySize.get(entry.sizeBytes) ?? []), entry]);
    }

    const copyIds = new Set();
    for (const group of bySize.values()) {
        if (group.length < 2) continue;
        const firstIdByHash = new Map();
        for (const entry of group) {
            const hash = await hashOf(entry);
            if (hash === null) continue;
            if (firstIdByHash.has(hash)) copyIds.add(entry.id);
            else firstIdByHash.set(hash, entry.id);
        }
    }
    return copyIds;
}

/** SHA-256 of the bytes as hex, or null when the browser has no crypto.subtle (plain http on another host). */
export async function sha256Hex(bytes, subtle = globalThis.crypto?.subtle) {
    if (!subtle) return null;
    const digest = await subtle.digest('SHA-256', bytes);
    return [...new Uint8Array(digest)].map((b) => b.toString(16).padStart(2, '0')).join('');
}
