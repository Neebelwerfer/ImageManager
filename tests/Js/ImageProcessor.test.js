import test from 'node:test';
import assert from 'node:assert/strict';
import { fitScaledBox, fitLongSide, shrinkSteps } from '../../resources/js/Images/ImageProcessor.js';
import { serverLimits } from './support.js';

test('landscape and portrait photos fit their boxes', () => {
    assert.deepEqual(fitScaledBox(4000, 3000, serverLimits), { widthPx: 1440, heightPx: 1080 });
    assert.deepEqual(fitScaledBox(3000, 4000, serverLimits), { widthPx: 1080, heightPx: 1440 });
    assert.deepEqual(fitScaledBox(6000, 1000, serverLimits), { widthPx: 1920, heightPx: 320 });
});

test('small images are never enlarged', () => {
    assert.deepEqual(fitScaledBox(800, 600, serverLimits), { widthPx: 800, heightPx: 600 });
    assert.deepEqual(fitLongSide(100, 50, 256), { widthPx: 100, heightPx: 50 });
});

test('results never exceed the server limits, even for odd sizes', () => {
    for (const [w, h] of [[1921, 1081], [4001, 3001], [1, 9000], [9000, 1], [1081, 1921]]) {
        const s = fitScaledBox(w, h, serverLimits);
        const fitsLandscape = s.widthPx <= 1920 && s.heightPx <= 1080;
        const fitsPortrait = s.widthPx <= 1080 && s.heightPx <= 1920;
        assert.ok(fitsLandscape || fitsPortrait, `${w}x${h} -> ${s.widthPx}x${s.heightPx}`);
        assert.ok(s.widthPx >= 1 && s.heightPx >= 1);
        const t = fitLongSide(w, h, 256);
        assert.ok(Math.max(t.widthPx, t.heightPx) <= 256 && t.widthPx >= 1 && t.heightPx >= 1);
    }
});

test('shrinking halves until close, then lands exactly on the target', () => {
    const steps = shrinkSteps(4000, 3000, 256, 192);
    assert.deepEqual(steps.at(-1), { widthPx: 256, heightPx: 192 });
    assert.deepEqual(steps.slice(0, 3), [{ widthPx: 2000, heightPx: 1500 }, { widthPx: 1000, heightPx: 750 }, { widthPx: 500, heightPx: 375 }]);
    assert.equal(shrinkSteps(300, 200, 256, 171).length, 1);
});
