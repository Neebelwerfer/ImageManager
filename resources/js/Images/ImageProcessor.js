// Browser-side image processing for the upload page (M3 T3.3).
// Pure size maths first (tested with Node), then the canvas work that needs a browser.
// The pixel limits are the server's (UploadLimits), passed to the page; this file has no copy of them.
import { readImageSize } from './ImageHeader.js';

// Experiment 2026-12-20: 0.8 gave ~9 KB thumbnails whose hash matched the server's within the 95% target.
export const WEBP_QUALITY = 0.8;

export class UnsupportedImageError extends Error {}

/**
 * Size that fits inside the box (landscape or portrait, whichever matches the image) without enlarging.
 * box = { scaledLongSidePx, scaledShortSidePx } as the server passes them to the page.
 */
export function fitScaledBox(widthPx, heightPx, { scaledLongSidePx, scaledShortSidePx }) {
    const isPortrait = heightPx > widthPx;
    const boxWidthPx = isPortrait ? scaledShortSidePx : scaledLongSidePx;
    const boxHeightPx = isPortrait ? scaledLongSidePx : scaledShortSidePx;
    const factor = Math.min(1, boxWidthPx / widthPx, boxHeightPx / heightPx);
    return { widthPx: Math.max(1, Math.round(widthPx * factor)), heightPx: Math.max(1, Math.round(heightPx * factor)) };
}

/** Size whose longest side is at most maxSidePx, without enlarging. */
export function fitLongSide(widthPx, heightPx, maxSidePx) {
    const factor = Math.min(1, maxSidePx / Math.max(widthPx, heightPx));
    return { widthPx: Math.max(1, Math.round(widthPx * factor)), heightPx: Math.max(1, Math.round(heightPx * factor)) };
}

/**
 * Sizes to draw through when shrinking: halve while more than twice the target, then the target itself.
 * One big jump makes the browser drop pixels (aliasing); halving keeps the thumbnail close to what the server makes.
 */
export function shrinkSteps(fromWidthPx, fromHeightPx, toWidthPx, toHeightPx) {
    const steps = [];
    let widthPx = fromWidthPx;
    let heightPx = fromHeightPx;
    while (widthPx > toWidthPx * 2 && heightPx > toHeightPx * 2) {
        widthPx = Math.ceil(widthPx / 2);
        heightPx = Math.ceil(heightPx / 2);
        steps.push({ widthPx, heightPx });
    }
    steps.push({ widthPx: toWidthPx, heightPx: toHeightPx });
    return steps;
}

/** Decodes upright (EXIF rotation applied). Throws UnsupportedImageError when the browser can not read the file. */
export async function decodeImage(file) {
    try {
        return await createImageBitmap(file, { imageOrientation: 'from-image' });
    } catch (e) {
        throw new UnsupportedImageError('This file type is not supported');
    }
}

/** How far a decoded picture's shape may differ from the wanted one before it is thought to be squashed or turned (2 %). */
const SHAPE_TOLERANCE = 0.02;

/**
 * Decodes straight to a small size (M15; measured 2026-12-27 in Chrome: 1.6 to 2 times faster than decoding the whole photo
 * and shrinking it). Needs the upright size of the picture, read from the file's first bytes (ImageHeader.js). Whenever that
 * is not possible (unknown size or format, a browser that ignores or refuses the resize options, a result whose shape is
 * wrong because the size was read differently from how the browser turns the picture) it decodes the whole picture instead,
 * which is always right. `targetFor(size)` says the wanted size for a picture of that size.
 */
export async function decodeForTarget(file, targetFor) {
    const size = await readImageSize(file);
    // Only a size whose orientation was read (JPEG) is trusted: a resize to a wrong shape would be squashed, and the shape check below cannot see that.
    if (size !== null && size.orientationRead) {
        const target = targetFor(size);
        // Never resize up, and a photo already at its target size gains nothing from it.
        if (target.widthPx < size.widthPx && target.heightPx < size.heightPx) {
            try {
                const bitmap = await createImageBitmap(file, { resizeWidth: target.widthPx, resizeHeight: target.heightPx, resizeQuality: 'high', imageOrientation: 'from-image' });
                const wantedShape = target.widthPx / target.heightPx;
                if (Math.abs(bitmap.width / bitmap.height - wantedShape) / wantedShape <= SHAPE_TOLERANCE) return { bitmap, size };
                bitmap.close();
            } catch {
                // Fall through to the whole-picture decode.
            }
        }
    }
    const bitmap = await decodeImage(file);

    return { bitmap, size: { widthPx: bitmap.width, heightPx: bitmap.height } };
}

function drawTo(source, widthPx, heightPx) {
    const canvas = document.createElement('canvas');
    canvas.width = widthPx;
    canvas.height = heightPx;
    const context = canvas.getContext('2d');
    context.imageSmoothingEnabled = true;
    context.imageSmoothingQuality = 'high';
    context.drawImage(source, 0, 0, widthPx, heightPx);
    return canvas;
}

function toWebpBlob(canvas) {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => {
            // Browsers that can not encode webp silently return png; sending that would be refused by the server.
            if (blob && blob.type === 'image/webp') resolve(blob);
            else reject(new UnsupportedImageError('This browser can not create webp images'));
        }, 'image/webp', WEBP_QUALITY);
    });
}

async function resizedWebp(bitmap, target) {
    let current = bitmap;
    for (const step of shrinkSteps(bitmap.width, bitmap.height, target.widthPx, target.heightPx)) {
        current = drawTo(current, step.widthPx, step.heightPx);
    }
    if (current === bitmap) current = drawTo(bitmap, target.widthPx, target.heightPx);
    return toWebpBlob(current);
}

/** Made when the image is added to the list. */
export function makeThumbnail(bitmap, thumbnailMaxSidePx) {
    return resizedWebp(bitmap, fitLongSide(bitmap.width, bitmap.height, thumbnailMaxSidePx));
}

/** Made right before sending, so 300 scaled copies never sit in memory at once. */
export function makeScaledCopy(bitmap, box) {
    return resizedWebp(bitmap, fitScaledBox(bitmap.width, bitmap.height, box));
}

// The page keeps only the File on each card, never the decoded bitmap: 300 photos of 12 megapixels
// would be gigabytes. The price is one extra decode per image at send time.

/** Called when a file is added. Decodes (small, when it can), makes the thumbnail, then frees the bitmap. */
export async function prepareThumbnail(file, thumbnailMaxSidePx) {
    const { bitmap, size } = await decodeForTarget(file, ({ widthPx, heightPx }) => fitLongSide(widthPx, heightPx, thumbnailMaxSidePx));
    try {
        return { thumbnail: await makeThumbnail(bitmap, thumbnailMaxSidePx), widthPx: size.widthPx, heightPx: size.heightPx };
    } finally {
        bitmap.close();
    }
}

/** Called right before sending. Decodes again (small, when it can), makes the scaled copy, then frees the bitmap. */
export async function prepareScaledCopy(file, box) {
    const { bitmap } = await decodeForTarget(file, ({ widthPx, heightPx }) => fitScaledBox(widthPx, heightPx, box));
    try {
        return await makeScaledCopy(bitmap, box);
    } finally {
        bitmap.close();
    }
}
