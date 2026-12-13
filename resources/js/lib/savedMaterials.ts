import type { StudentDownloadFile } from '@/types/student/downloads';

/**
 * Cache Storage namespace for the copies a learner chose to keep. `public/portal-worker.js` serves
 * material download URLs from this one cache and writes nothing to it.
 */
export const savedMaterialsCache = 'adin-saved-materials';

/**
 * Each entry is self-describing through response headers on the stored copy, so the library is
 * enumerable with `cache.keys()` plus a header read and never needs a server round trip to be listed.
 * Header values are ASCII, so the filename travels percent-encoded. `adin-material-id` is kept as the
 * version key: a copy already on a device has no material header, and renaming the pair would orphan it.
 */
const entryHeaders = {
    versionId: 'adin-material-id',
    materialId: 'adin-material-key',
    filename: 'adin-material-filename',
    revision: 'adin-material-revision',
    savedAt: 'adin-material-saved-at',
};

/** One file the browser actually holds. `url` is the server's own authorised download address. */
export type SavedMaterial = {
    /** `material_versions.id` — the exact bytes this copy is, so two revisions never share a key. */
    id: string;
    /**
     * `materials.id` — what the register lists and what staleness is judged against. Empty on a copy
     * saved before the key existed: unknown, never assumed current.
     */
    materialId: string;
    filename: string;
    url: string;
    bytes: number;
    revision: number;
    savedAt: number;
};

/** One stored copy the learner is pointing at: its material, and the address its bytes live under. */
export type SavedMaterialTarget = {
    materialId: string;
    url: string;
};

/**
 * Cache Storage is only exposed in a secure context, so an `http` deployment or an older browser
 * reports the gap instead of showing a saved state that cannot exist.
 */
export function deviceLibraryAvailable(): boolean {
    if (typeof window === 'undefined') {
        return false;
    }

    return window.isSecureContext && 'caches' in window;
}

function headerNumber(headers: Headers, name: string): number {
    const value = Number(headers.get(name));

    return Number.isFinite(value) ? value : 0;
}

function storedFilename(headers: Headers): string {
    const raw = headers.get(entryHeaders.filename) ?? '';
    try {
        return decodeURIComponent(raw);
    } catch {
        return raw;
    }
}

function savedEntry(url: string, response: Response): SavedMaterial | null {
    const headers = response.headers;
    const id = headers.get(entryHeaders.versionId);
    if (!id) {
        return null;
    }

    return {
        id,
        materialId: headers.get(entryHeaders.materialId) ?? '',
        filename: storedFilename(headers),
        url,
        bytes: headerNumber(headers, 'content-length'),
        revision: headerNumber(headers, entryHeaders.revision),
        savedAt: headerNumber(headers, entryHeaders.savedAt),
    };
}

async function openLibrary(): Promise<Cache> {
    return caches.open(savedMaterialsCache);
}

/**
 * Releases every stored address that holds one copy: each keyed to the same material, plus the exact
 * address the learner pointed at. A copy taken before material keys existed has nothing to match on, so
 * its own address is the only honest way to reach it. Reports how many copies the device gave back.
 */
async function releaseCopies(cache: Cache, target: SavedMaterialTarget): Promise<number> {
    const held: Request[] = [];

    for (const key of await cache.keys()) {
        const response = await cache.match(key);
        const material = response?.headers.get(entryHeaders.materialId) ?? '';
        const sameMaterial = target.materialId !== '' && material === target.materialId;

        if (sameMaterial || key.url === target.url) {
            held.push(key);
        }
    }

    for (const key of held) {
        await cache.delete(key);
    }

    return held.length;
}

/** Every file this browser holds for this site, newest first. */
export async function listSavedMaterials(): Promise<SavedMaterial[]> {
    if (!deviceLibraryAvailable()) {
        return [];
    }

    const cache = await openLibrary();
    const keys = await cache.keys();
    const entries: SavedMaterial[] = [];
    for (const key of keys) {
        const response = await cache.match(key);
        const entry = response ? savedEntry(key.url, response) : null;
        if (entry) {
            entries.push(entry);
        }
    }

    return entries.sort((first, second) => second.savedAt - first.savedAt);
}

/**
 * Keeps the type and disposition so the copy arrives as the same named file, records the measured
 * byte length rather than a promised one, and stamps the server revision it was taken at.
 */
function storedCopy(response: Response, body: ArrayBuffer, file: StudentDownloadFile, savedAt: number): Response {
    const headers = new Headers();
    for (const name of ['content-type', 'content-disposition']) {
        const value = response.headers.get(name);
        if (value) {
            headers.set(name, value);
        }
    }
    headers.set('content-length', String(body.byteLength));
    headers.set(entryHeaders.versionId, file.id);
    headers.set(entryHeaders.materialId, file.materialId);
    headers.set(entryHeaders.filename, encodeURIComponent(file.filename));
    headers.set(entryHeaders.revision, String(file.revision));
    headers.set(entryHeaders.savedAt, String(savedAt));

    return new Response(body, { status: 200, statusText: 'OK', headers });
}

/**
 * Fetches the URL the server put in this learner's own list and stores those bytes under that URL.
 * The measured body is the reported size, so a streamed reply with no `Content-Length` still counts.
 * Any older copy of the same material is released first: a replacement arrives at a new address, and
 * two live copies of one file would make every count on the screen a guess.
 */
export async function saveMaterial(file: StudentDownloadFile): Promise<SavedMaterial> {
    const response = await fetch(file.download, { method: 'GET', credentials: 'same-origin', cache: 'no-store' });
    if (!response.ok) {
        throw new Error(`the course server answered ${response.status}`);
    }

    const body = await response.arrayBuffer();
    const savedAt = Date.now();
    const cache = await openLibrary();
    await releaseCopies(cache, { materialId: file.materialId, url: file.download });
    await cache.put(new Request(file.download, { method: 'GET', mode: 'same-origin' }), storedCopy(response, body, file, savedAt));

    return {
        id: file.id,
        materialId: file.materialId,
        filename: file.filename,
        url: file.download,
        bytes: body.byteLength,
        revision: file.revision,
        savedAt,
    };
}

/** Deletes every stored copy of one material and reports whether the device held anything. */
export async function removeSavedMaterial(target: SavedMaterialTarget): Promise<boolean> {
    if (!deviceLibraryAvailable()) {
        return false;
    }

    const cache = await openLibrary();

    return (await releaseCopies(cache, target)) > 0;
}
