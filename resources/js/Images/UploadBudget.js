// What one image costs the upload queue (M15). The server and the Pi share one upload pipe, and a big photo takes far longer
// and more memory than a thumbnail-sized one, so the queue sends several small images at once but big ones alone.
// The costs are points of a budget (UploadQueue's budgetPoints, default 6, set by UPLOAD_BUDGET_POINTS in .env):
// small images cost 2 (three at once), medium 3 (two at once), large 6 (one at a time), and mixes fit by their sum.

const BYTES_PER_MB = 1024 * 1024;

export const SMALL_FILE_MAX_BYTES = 1 * BYTES_PER_MB;
export const MEDIUM_FILE_MAX_BYTES = 10 * BYTES_PER_MB;

export const COST_SMALL_POINTS = 2;
export const COST_MEDIUM_POINTS = 3;
export const COST_LARGE_POINTS = 6;

export const DEFAULT_BUDGET_POINTS = 6;

/** Points one image of this original size takes while it is being sent. */
export function costOfFile(sizeBytes) {
    if (sizeBytes < SMALL_FILE_MAX_BYTES) return COST_SMALL_POINTS;
    if (sizeBytes < MEDIUM_FILE_MAX_BYTES) return COST_MEDIUM_POINTS;

    return COST_LARGE_POINTS;
}
