// The folder picker's tree. Pure functions (no browser needed) so the rules can be tested with Node.
//
// A folder from the server: { id, name, parentId (null for a root), section: 'mine' | 'shared',
//                             note (shared roots only, e.g. "Anna · contributor"), canAdd (may create a subfolder here) }.
// Only folders the person may add images to are sent, so every row here is pickable.

const byName = (a, b) => a.name.toLowerCase().localeCompare(b.name.toLowerCase()) || a.id - b.id;
const PATH_SEPARATOR = ' / ';

/** Names from the root down to (not including) `folder`, joined: "Family / 2025". Empty for a root. */
function parentPath(byId, folder) {
    const names = [];
    for (let walker = byId.get(folder.parentId); walker; walker = byId.get(walker.parentId)) names.unshift(walker.name);
    return names.join(PATH_SEPARATOR);
}

/** The full path of a folder, its own name included: "Family / 2025 / Holiday". Tells apart folders that share a name. */
export function fullPath(byId, folder) {
    const above = parentPath(byId, folder);
    return above === '' ? folder.name : above + PATH_SEPARATOR + folder.name;
}

/**
 * The rows to draw, in order: section headings and folders with their indent level.
 * Without a filter a folder shows its children only when it is open. With a filter, folders whose name contains the
 * text are kept together with their ancestors, everything kept is open, and matches carry their path.
 */
export function buildRows(folders, openIds, filterText = '') {
    const byId = new Map(folders.map((f) => [f.id, f]));
    const childrenOf = new Map();
    const roots = [];
    for (const folder of folders) {
        // A folder whose parent was not sent (should not happen) is treated as a root so it is never lost.
        if (folder.parentId === null || !byId.has(folder.parentId)) {
            roots.push(folder);
        } else {
            if (!childrenOf.has(folder.parentId)) childrenOf.set(folder.parentId, []);
            childrenOf.get(folder.parentId).push(folder);
        }
    }

    const text = filterText.trim().toLowerCase();
    const matched = new Set();
    let kept = null;
    if (text !== '') {
        kept = new Set();
        for (const folder of folders) {
            if (!folder.name.toLowerCase().includes(text)) continue;
            matched.add(folder.id);
            for (let walker = folder; walker; walker = byId.get(walker.parentId)) kept.add(walker.id);
        }
    }

    const rows = [];
    const walk = (folder, level) => {
        if (kept && !kept.has(folder.id)) return;
        const children = (childrenOf.get(folder.id) ?? []).filter((c) => !kept || kept.has(c.id)).sort(byName);
        const open = kept ? children.length > 0 : openIds.has(folder.id);
        rows.push({
            type: 'folder', id: folder.id, name: folder.name, level, hasChildren: children.length > 0, open,
            canAdd: folder.canAdd === true, note: folder.note ?? '', path: kept && matched.has(folder.id) ? parentPath(byId, folder) : '',
            fullPath: fullPath(byId, folder),
        });
        if (open) children.forEach((child) => walk(child, level + 1));
    };

    for (const [section, heading] of [['mine', 'My folders'], ['shared', 'Shared with me']]) {
        const sectionRoots = roots.filter((r) => r.section === section && (!kept || kept.has(r.id))).sort(byName);
        if (sectionRoots.length === 0) continue;
        rows.push({ type: 'heading', label: heading });
        sectionRoots.forEach((root) => walk(root, 0));
    }

    return rows;
}

/** The folders above `id`, root first (empty for a root or an unknown id): the branches to open so `id` is in view. */
export function ancestorIds(folders, id) {
    const byId = new Map(folders.map((f) => [f.id, f]));
    const ids = [];
    for (let walker = byId.get(byId.get(id)?.parentId); walker; walker = byId.get(walker.parentId)) ids.unshift(walker.id);

    return ids;
}

/** Alpine data: the folder picker. It tells its surroundings what happened through two events and does nothing else. */
/** The address of a folder from a template like "/collection/albums/__ID__" (the server knows the real route). */
export function openUrlFor(template, id) {
    return template.replace('__ID__', String(id));
}

/**
 * options.mode: 'choose' (default, the pickers) reports `folder-picked`; 'open' (the phone's Folders modal) goes to the
 * folder at options.openUrl; there the + still creates a subfolder (the surroundings answer `folder-add`).
 * options.hereId = the folder the page shows now: its branches start open and its row is marked.
 */
export default (folders, options = {}) => ({
    folders,
    filter: '',
    open: options.hereId ? ancestorIds(folders, options.hereId) : [],
    here: options.hereId ?? null,
    mode: options.mode ?? 'choose',
    openUrl: options.openUrl ?? null,

    rows() {
        return buildRows(this.folders, new Set(this.open), this.filter);
    },
    toggle(id) {
        this.open = this.open.includes(id) ? this.open.filter((o) => o !== id) : [...this.open, id];
    },
    pick(row) {
        if (this.mode === 'open') {
            this.$dispatch('folder-opened', { id: row.id });
            window.Livewire.navigate(openUrlFor(this.openUrl, row.id));
            return;
        }
        this.$dispatch('folder-picked', { id: row.id, name: row.name, path: row.fullPath });
    },
    add(row) {
        this.$dispatch('folder-add', { parentId: row.id, parentName: row.name });
    },
});
