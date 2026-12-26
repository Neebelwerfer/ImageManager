// Browser-side image processing for the upload page (M3 T3.3).
// Pure size maths first (tested with Node), then the canvas work that needs a browser.
// The pixel limits are the server's (UploadLimits), passed to the page; this file has no copy of them.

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

/** Called when a file is added. Decodes, makes the thumbnail, then frees the bitmap. */
export async function prepareThumbnail(file, thumbnailMaxSidePx) {
    const bitmap = await decodeImage(file);
    try {
        return { thumbnail: await makeThumbnail(bitmap, thumbnailMaxSidePx), widthPx: bitmap.width, heightPx: bitmap.height };
    } finally {
        bitmap.close();
    }
}

/** Called right before sending. Decodes again, makes the scaled copy, then frees the bitmap. */
export async function prepareScaledCopy(file, box) {
    const bitmap = await decodeImage(file);
    try {
        return await makeScaledCopy(bitmap, box);
    } finally {
        bitmap.close();
    }
}
