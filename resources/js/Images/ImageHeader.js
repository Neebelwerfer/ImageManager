// The picture size (as it looks upright) read from the first bytes of a file, without decoding it (M15). The upload page uses it
// to ask the browser for a small copy straight away, which is about twice as fast as decoding the whole photo first.
// Returns null when the size cannot be read (an unknown format, a damaged or very unusual file): the caller then decodes the
// whole picture, which is always right. Pure functions on bytes; readImageSize(file) is the only part that needs a File.

/** How much of the start of a file is looked at. A JPEG's size sits after its EXIF block, which is rarely over 100 KB. */
export const HEADER_READ_BYTES = 256 * 1024;

const JPEG_SIDEWAYS_ORIENTATIONS = [5, 6, 7, 8];

/**
 * @returns {{widthPx: number, heightPx: number, orientationRead: boolean} | null} `orientationRead` is true only for JPEG, whose EXIF
 * orientation is applied above. PNG and WebP can carry an orientation too (M14 reads their EXIF dates) that is not read here, so
 * their size may be the unturned one: callers must not trust it for a resized decode.
 */
export function parseImageSize(bytes) {
    if (bytes.length > 3 && bytes[0] === 0xff && bytes[1] === 0xd8) return parseJpeg(bytes);
    if (startsWith(bytes, [0x89, 0x50, 0x4e, 0x47])) return parsePng(bytes);
    if (startsWith(bytes, [0x47, 0x49, 0x46, 0x38])) return parseGif(bytes);
    if (startsWith(bytes, [0x42, 0x4d])) return parseBmp(bytes);
    if (startsWith(bytes, [0x52, 0x49, 0x46, 0x46]) && bytes.length > 12 && ascii(bytes, 8, 4) === 'WEBP') return parseWebp(bytes);

    return null;
}

export async function readImageSize(file) {
    try {
        return parseImageSize(new Uint8Array(await file.slice(0, HEADER_READ_BYTES).arrayBuffer()));
    } catch {
        return null;
    }
}

const startsWith = (bytes, signature) => signature.every((value, index) => bytes[index] === value);
const ascii = (bytes, from, length) => String.fromCharCode(...bytes.subarray(from, from + length));
const u16be = (bytes, at) => (bytes[at] << 8) | bytes[at + 1];
const u32be = (bytes, at) => ((bytes[at] << 24) | (bytes[at + 1] << 16) | (bytes[at + 2] << 8) | bytes[at + 3]) >>> 0;
const u16le = (bytes, at) => bytes[at] | (bytes[at + 1] << 8);
const u24le = (bytes, at) => bytes[at] | (bytes[at + 1] << 8) | (bytes[at + 2] << 16);

function sized(widthPx, heightPx, orientationRead = false) {
    return widthPx > 0 && heightPx > 0 ? { widthPx, heightPx, orientationRead } : null;
}

function parseJpeg(bytes) {
    let orientation = 1;
    let at = 2;
    while (at + 4 <= bytes.length) {
        if (bytes[at] !== 0xff) return null;
        const marker = bytes[at + 1];
        if (marker === 0xff) { at++; continue; } // padding
        if (marker === 0xd8 || (marker >= 0xd0 && marker <= 0xd7) || marker === 0x01) { at += 2; continue; } // markers without a length
        const length = u16be(bytes, at + 2);
        if (length < 2) return null;
        if (marker === 0xe1 && ascii(bytes, at + 4, 4) === 'Exif') orientation = exifOrientation(bytes, at + 10, at + 2 + length) ?? orientation;
        const isStartOfFrame = marker >= 0xc0 && marker <= 0xcf && ![0xc4, 0xc8, 0xcc].includes(marker);
        if (isStartOfFrame) {
            if (at + 9 > bytes.length) return null;
            const heightPx = u16be(bytes, at + 5);
            const widthPx = u16be(bytes, at + 7);
            return JPEG_SIDEWAYS_ORIENTATIONS.includes(orientation) ? sized(heightPx, widthPx, true) : sized(widthPx, heightPx, true);
        }
        at += 2 + length;
    }

    return null;
}

/** The orientation tag (0x0112) of the first image directory of an EXIF block that starts at `tiffStart`; null when not found. */
function exifOrientation(bytes, tiffStart, end) {
    if (tiffStart + 8 > bytes.length) return null;
    const little = bytes[tiffStart] === 0x49;
    const u16 = (at) => (little ? u16le(bytes, at) : u16be(bytes, at));
    const u32 = (at) => (little ? (u16le(bytes, at) | (u16le(bytes, at + 2) << 16)) >>> 0 : u32be(bytes, at));
    if (u16(tiffStart + 2) !== 42) return null;
    const directory = tiffStart + u32(tiffStart + 4);
    if (directory + 2 > bytes.length || directory + 2 > end) return null;
    const entries = u16(directory);
    for (let i = 0; i < entries; i++) {
        const entry = directory + 2 + i * 12;
        if (entry + 12 > bytes.length) return null;
        if (u16(entry) === 0x0112) return u16(entry + 8);
    }

    return null;
}

function parsePng(bytes) {
    return bytes.length >= 24 ? sized(u32be(bytes, 16), u32be(bytes, 20)) : null;
}

function parseGif(bytes) {
    return bytes.length >= 10 ? sized(u16le(bytes, 6), u16le(bytes, 8)) : null;
}

function parseBmp(bytes) {
    if (bytes.length < 26) return null;
    const widthLittle = bytes[18] | (bytes[19] << 8) | (bytes[20] << 16) | (bytes[21] << 24);
    const heightLittle = bytes[22] | (bytes[23] << 8) | (bytes[24] << 16) | (bytes[25] << 24);

    return sized(Math.abs(widthLittle), Math.abs(heightLittle)); // a negative height only means the rows run top to bottom
}

function parseWebp(bytes) {
    const kind = ascii(bytes, 12, 4);
    if (kind === 'VP8X' && bytes.length >= 30) return sized(u24le(bytes, 24) + 1, u24le(bytes, 27) + 1);
    if (kind === 'VP8 ' && bytes.length >= 30 && bytes[23] === 0x9d && bytes[24] === 0x01 && bytes[25] === 0x2a) return sized(u16le(bytes, 26) & 0x3fff, u16le(bytes, 28) & 0x3fff);
    if (kind === 'VP8L' && bytes.length >= 25 && bytes[20] === 0x2f) {
        const bits = (bytes[21] | (bytes[22] << 8) | (bytes[23] << 16) | (bytes[24] << 24)) >>> 0;
        return sized((bits & 0x3fff) + 1, ((bits >>> 14) & 0x3fff) + 1);
    }

    return null;
}
