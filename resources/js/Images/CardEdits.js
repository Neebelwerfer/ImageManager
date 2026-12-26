// Changes to the category, tags and folders of upload cards, as plain functions (no browser code, so Node tests run
// them). A card here is { category, tags: string[], albums: [{id, name, path}] }. The server stays the authority.
import { tagProblem } from './UploadChecks.js';

/** The category the picker answered with, or null ("None" answers with an empty selection). */
export function categoryFrom(selection) {
    return selection && selection.id ? { id: selection.id, name: selection.name } : null;
}

/** Adds the picked folder to the card unless it is already there. Returns true when something was added. */
export function addAlbumTo(card, selection) {
    if (!selection?.id || card.albums.some((a) => a.id === selection.id)) return false;
    card.albums.push({ id: selection.id, name: selection.name, path: selection.path ?? selection.name });
    return true;
}

/**
 * Adds a typed tag to the card. Returns '' when it was added (or was already there) and the reason when it was refused,
 * so the panel can show it. The text is trimmed and lowercased like the server does. limits: see tagProblem.
 */
export function addTagTo(card, raw, limits) {
    const tag = String(raw ?? '').trim().toLowerCase();
    const problem = tagProblem(tag, limits);
    if (problem) return problem;
    if (!card.tags.includes(tag)) card.tags.push(tag);
    return '';
}

/** Every tag on at least one of the cards, sorted, for the "remove a tag from the selected images" row. */
export function distinctTags(cards) {
    return [...new Set(cards.flatMap((c) => c.tags))].sort();
}

/** Every folder on at least one of the cards (one entry per folder id), sorted by path. */
export function distinctAlbums(cards) {
    const byId = new Map();
    cards.forEach((c) => c.albums.forEach((a) => byId.set(a.id, a)));
    return [...byId.values()].sort((a, b) => String(a.path ?? a.name).localeCompare(String(b.path ?? b.name)));
}

export function removeTagFrom(cards, tag) {
    cards.forEach((c) => { c.tags = c.tags.filter((t) => t !== tag); });
}

export function removeAlbumFrom(cards, albumId) {
    cards.forEach((c) => { c.albums = c.albums.filter((a) => a.id !== albumId); });
}
