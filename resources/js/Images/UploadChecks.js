// Small pure checks for the upload page (M3 review round 1). No browser code in here, so Node tests can run them.
// The server stays the authority for every rule; these only save a round trip or a pointless decode.

const BYTES_PER_MB = 1024 * 1024;

/**
 * The reason a tag name is refused, or null; the same rules as TagService::nameProblem. `tag` is already trimmed and
 * lowercased. limits = { tagMinChars, tagMaxChars } as the server passes them to the page.
 */
export function tagProblem(tag, { tagMinChars, tagMaxChars }) {
    // Code points, like the server's mb_strlen: an emoji is one character, not two UTF-16 units.
    const lengthChars = [...tag].length;
    // \p{Z} as well as \s: look-alike spaces (no-break, thin, ideographic) would make tags that read as two words.
    if (/[\s\p{Z}]/u.test(tag)) return "A tag can't have a space in the middle";
    if (tag.startsWith('-')) return "A tag can't start with a dash";
    if (lengthChars < tagMinChars) return `A tag needs at least ${tagMinChars} characters`;
    if (lengthChars > tagMaxChars) return `A tag can be at most ${tagMaxChars} characters`;
    return null;
}

/**
 * The reason a picked file is refused before decoding, or null.
 * limits = { originalMaxBytes, originalMimeTypes } as the server passes them to the page.
 * An empty `type` (the browser does not know) is not refused: decoding decides then.
 */
export function fileProblem({ size, type }, { originalMaxBytes, originalMimeTypes }) {
    if (size > originalMaxBytes) return `This file is larger than ${Math.floor(originalMaxBytes / BYTES_PER_MB)} MB`;
    if (type && !originalMimeTypes.includes(type)) return 'This file type is not supported';
    return null;
}

/** The CSRF token from a page's HTML (the `csrf-token` meta tag), or null when there is none. */
export function csrfTokenFromHtml(html) {
    const meta = html.match(/<meta\b[^>]*\bname\s*=\s*["']csrf-token["'][^>]*>/i);
    if (!meta) return null;
    const content = meta[0].match(/\bcontent\s*=\s*["']([^"']*)["']/i);
    return content && content[1] !== '' ? content[1] : null;
}
