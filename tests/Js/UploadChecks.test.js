import test from 'node:test';
import assert from 'node:assert/strict';
import { tagProblem, fileProblem, csrfTokenFromHtml } from '../../resources/js/Images/UploadChecks.js';

const limits = { originalMaxBytes: 40 * 1024 * 1024, originalMimeTypes: ['image/jpeg', 'image/png', 'image/webp'] };

test('tag length counts characters (code points), like the server', () => {
    assert.equal(tagProblem('😀😀😀'), null, 'three emoji are three characters, not six');
    assert.equal(tagProblem('😀'.repeat(50)), null);
    assert.match(tagProblem('😀'.repeat(51)), /at most 50/);
    assert.match(tagProblem('😀a'), /at least 3/);
});

test('tags refuse every kind of space, a leading dash and wrong lengths', () => {
    for (const bad of ['two words', 'tab\tx', 'nbsp\u00A0x', 'thin\u2009x', 'wide\u3000x', 'sep\u2028x']) {
        assert.match(tagProblem(bad), /space/, JSON.stringify(bad));
    }
    assert.match(tagProblem('-cat'), /dash/);
    assert.match(tagProblem('ab'), /at least 3/);
    assert.match(tagProblem('x'.repeat(51)), /at most 50/);
    assert.equal(tagProblem('a-b'), null);
    assert.equal(tagProblem('österreich'), null);
});

test('files over the size cap are refused with the cap in MB', () => {
    assert.equal(fileProblem({ size: limits.originalMaxBytes, type: 'image/jpeg' }, limits), null, 'exactly the cap is fine');
    assert.equal(fileProblem({ size: limits.originalMaxBytes + 1, type: 'image/jpeg' }, limits), 'This file is larger than 40 MB');
});

test('a known wrong type is refused, an unknown (empty) type is left to the decoder', () => {
    assert.equal(fileProblem({ size: 10, type: 'image/heic' }, limits), 'This file type is not supported');
    assert.equal(fileProblem({ size: 10, type: 'application/pdf' }, limits), 'This file type is not supported');
    assert.equal(fileProblem({ size: 10, type: '' }, limits), null);
    assert.equal(fileProblem({ size: 10, type: 'image/png' }, limits), null);
});

test('the csrf token is read from the page meta tag, in either attribute order', () => {
    assert.equal(csrfTokenFromHtml('<head><meta charset="utf-8">\n<meta name="csrf-token" content="abc123XYZ"></head>'), 'abc123XYZ');
    assert.equal(csrfTokenFromHtml("<meta content='tok' name='csrf-token' />"), 'tok');
    assert.equal(csrfTokenFromHtml('<META NAME="csrf-token" CONTENT="up">'), 'up');
});

test('no token, an empty token or another meta tag gives null', () => {
    assert.equal(csrfTokenFromHtml('<html><body>Login</body></html>'), null);
    assert.equal(csrfTokenFromHtml('<meta name="csrf-token" content="">'), null);
    assert.equal(csrfTokenFromHtml('<meta name="viewport" content="width=device-width">'), null);
});
