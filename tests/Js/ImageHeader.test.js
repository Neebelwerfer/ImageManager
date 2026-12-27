import test from 'node:test';
import assert from 'node:assert/strict';
import { parseImageSize, readImageSize, HEADER_READ_BYTES } from '../../resources/js/Images/ImageHeader.js';

const bytes = (...parts) => Uint8Array.from(parts.flatMap((part) => Array.from(part)));
const be16 = (n) => [(n >> 8) & 0xff, n & 0xff];
const be32 = (n) => [(n >>> 24) & 0xff, (n >>> 16) & 0xff, (n >>> 8) & 0xff, n & 0xff];
const le16 = (n) => [n & 0xff, (n >> 8) & 0xff];
const le32 = (n) => [n & 0xff, (n >> 8) & 0xff, (n >> 16) & 0xff, (n >>> 24) & 0xff];
const text = (s) => [...s].map((c) => c.charCodeAt(0));

/** A JPEG start: SOI, optional EXIF block with an orientation, then the frame header (kind = the SOF marker byte). */
function jpeg({ widthPx, heightPx, orientation = null, sof = 0xc0, bigApp = 0, bigEndianExif = false }) {
    const parts = [[0xff, 0xd8]];
    if (bigApp) parts.push([0xff, 0xe2, ...be16(bigApp + 2), ...new Array(bigApp).fill(0)]); // e.g. a long maker note before the frame
    if (orientation !== null) {
        const u16 = bigEndianExif ? be16 : le16;
        const u32 = bigEndianExif ? be32 : le32;
        const tiff = [...text(bigEndianExif ? 'MM' : 'II'), ...u16(42), ...u32(8), ...u16(1), ...u16(0x0112), ...u16(3), ...u32(1), ...u16(orientation), 0, 0, ...u32(0)];
        const body = [...text('Exif'), 0, 0, ...tiff];
        parts.push([0xff, 0xe1, ...be16(body.length + 2), ...body]);
    }
    parts.push([0xff, sof, ...be16(17), 8, ...be16(heightPx), ...be16(widthPx), 3, 1, 0x22, 0, 2, 0x11, 1, 3, 0x11, 1]);
    return bytes(...parts);
}

test('a plain JPEG gives its size', () => {
    assert.deepEqual(parseImageSize(jpeg({ widthPx: 4000, heightPx: 3000 })), { widthPx: 4000, heightPx: 3000, orientationRead: true });
    assert.deepEqual(parseImageSize(jpeg({ widthPx: 4000, heightPx: 3000, orientation: 1 })), { widthPx: 4000, heightPx: 3000, orientationRead: true });
});

test('a JPEG held sideways (EXIF 5 to 8) gives the upright size, in both byte orders', () => {
    for (const orientation of [5, 6, 7, 8]) {
        assert.deepEqual(parseImageSize(jpeg({ widthPx: 4000, heightPx: 3000, orientation })), { widthPx: 3000, heightPx: 4000, orientationRead: true }, `orientation ${orientation}`);
        assert.deepEqual(parseImageSize(jpeg({ widthPx: 4000, heightPx: 3000, orientation, bigEndianExif: true })), { widthPx: 3000, heightPx: 4000, orientationRead: true });
    }
    for (const orientation of [2, 3, 4]) {
        assert.deepEqual(parseImageSize(jpeg({ widthPx: 4000, heightPx: 3000, orientation })), { widthPx: 4000, heightPx: 3000, orientationRead: true }, 'flips and 180 degrees keep the shape');
    }
});

test('a progressive JPEG and one with a long block before the frame are read too', () => {
    assert.deepEqual(parseImageSize(jpeg({ widthPx: 800, heightPx: 600, sof: 0xc2 })), { widthPx: 800, heightPx: 600, orientationRead: true });
    assert.deepEqual(parseImageSize(jpeg({ widthPx: 800, heightPx: 600, bigApp: 60000 })), { widthPx: 800, heightPx: 600, orientationRead: true });
});

test('a JPEG whose frame header is beyond what was read gives nothing, so the caller decodes it whole', () => {
    const whole = jpeg({ widthPx: 800, heightPx: 600, bigApp: 60000 });
    assert.equal(parseImageSize(whole.subarray(0, 1000)), null);
});

test('PNG, GIF and BMP', () => {
    const png = bytes([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a], be32(13), text('IHDR'), be32(1234), be32(567), [8, 2, 0, 0, 0]);
    assert.deepEqual(parseImageSize(png), { widthPx: 1234, heightPx: 567, orientationRead: false });
    const gif = bytes(text('GIF89a'), le16(320), le16(200), [0, 0, 0]);
    assert.deepEqual(parseImageSize(gif), { widthPx: 320, heightPx: 200, orientationRead: false });
    const bmp = bytes(text('BM'), new Array(16).fill(0), le32(640), le32(480), new Array(8).fill(0));
    assert.deepEqual(parseImageSize(bmp), { widthPx: 640, heightPx: 480, orientationRead: false });
    const bottomUp = bytes(text('BM'), new Array(16).fill(0), le32(640), le32((-480) >>> 0), new Array(8).fill(0));
    assert.deepEqual(parseImageSize(bottomUp), { widthPx: 640, heightPx: 480, orientationRead: false }, 'a negative height only says which way the rows run');
});

test('WebP: lossy, lossless and extended', () => {
    const riff = (chunk) => bytes(text('RIFF'), le32(chunk.length + 4), text('WEBP'), chunk);
    const lossy = riff(bytes(text('VP8 '), le32(20), [0, 0, 0], [0x9d, 0x01, 0x2a], le16(1600), le16(900), new Array(8).fill(0)));
    assert.deepEqual(parseImageSize(lossy), { widthPx: 1600, heightPx: 900, orientationRead: false });
    const widthMinus1 = 2999, heightMinus1 = 1999; // lossless packs both in 14 bits each
    const packed = (widthMinus1 | (heightMinus1 << 14)) >>> 0;
    const lossless = riff(bytes(text('VP8L'), le32(10), [0x2f], le32(packed), new Array(5).fill(0)));
    assert.deepEqual(parseImageSize(lossless), { widthPx: 3000, heightPx: 2000, orientationRead: false });
    const extended = riff(bytes(text('VP8X'), le32(10), [0, 0, 0, 0], [(7999) & 0xff, (7999 >> 8) & 0xff, 0], [(5999) & 0xff, (5999 >> 8) & 0xff, 0]));
    assert.deepEqual(parseImageSize(extended), { widthPx: 8000, heightPx: 6000, orientationRead: false });
});

test('anything else, empty, truncated or junk gives nothing and never throws', () => {
    for (const junk of [bytes(), bytes([1, 2, 3]), bytes(text('RIFF'), le32(4), text('WAVE')), bytes([0xff, 0xd8]), bytes([0xff, 0xd8, 0xff]), bytes(text('GIF8')), jpeg({ widthPx: 0, heightPx: 0 }), bytes(text('RIFF'), le32(4), text('WEBP'))]) {
        assert.equal(parseImageSize(junk), null);
    }
});

test('readImageSize reads only the start of the file and survives a file that cannot be read', async () => {
    const whole = jpeg({ widthPx: 800, heightPx: 600 });
    let sliceEnd = null;
    const file = { slice: (from, to) => { sliceEnd = to; return { arrayBuffer: async () => whole.buffer.slice(whole.byteOffset, whole.byteOffset + whole.byteLength) }; } };
    assert.deepEqual(await readImageSize(file), { widthPx: 800, heightPx: 600, orientationRead: true });
    assert.equal(sliceEnd, HEADER_READ_BYTES);
    assert.equal(await readImageSize({ slice: () => { throw new Error('denied'); } }), null);
});

test('only a JPEG claims its orientation was read; PNG and WebP sizes are not to be trusted for a resized decode', () => {
    assert.equal(parseImageSize(jpeg({ widthPx: 10, heightPx: 20 })).orientationRead, true);
    const png = bytes([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a], be32(13), text('IHDR'), be32(10), be32(20), [8, 2, 0, 0, 0]);
    assert.equal(parseImageSize(png).orientationRead, false);
});
