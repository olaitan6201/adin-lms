import type { StudentDownloadFile } from '@/types/student/downloads';

/**
 * Cache Storage namespace for the copies a learner chose to keep. `public/portal-worker.js` serves
 * material download URLs from this one cache and writes nothing to it.
 */
export const savedMaterialsCache = 'adin-saved-materials';

/**
 * Each entry is self-describing through response headers on the stored copy, so the library is
 * enumerable with `cache.keys()` plus a header read and never needs a server round trip to be listed.
 * Header values are ASCII, so the filename travels percent-encoded.
 */
const entryHeaders = {
    id: 'adin-material-id',
    filename: 'adin-material-filename',
    revision: 'adin-material-revision',
    savedAt: 'adin-material-saved-at',
};

/** One file the browser actually holds. `url` is the server's own authorised download address. */
export type SavedMaterial = {
    id: string;
    filename: string;
    url: string;
    bytes: number;
    revision: number;
    savedAt: number;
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
    const id = headers.get(entryHeaders.id);
    if (!id) {
        return null;
    }

    return {
        id,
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
    headers.set(entryHeaders.id, file.id);
    headers.set(entryHeaders.filename, encodeURIComponent(file.filename));
    headers.set(entryHeaders.revision, String(file.revision));
    headers.set(entryHeaders.savedAt, String(savedAt));

    return new Response(body, { status: 200, statusText: 'OK', headers });
}

/**
 * Fetches the URL the server put in this learner's own list and stores those bytes under that URL.
 * The measured body is the reported size, so a streamed reply with no `Content-Length` still counts.
 */
export async function saveMaterial(file: StudentDownloadFile): Promise<SavedMaterial> {
    const response = await fetch(file.download, { method: 'GET', credentials: 'same-origin', cache: 'no-store' });
    if (!response.ok) {
        throw new Error(`the course server answered ${response.status}`);
    }

    const body = await response.arrayBuffer();
    const savedAt = Date.now();
    const cache = await openLibrary();
    await cache.put(new Request(file.download, { method: 'GET', mode: 'same-origin' }), storedCopy(response, body, file, savedAt));

    return {
        id: file.id,
        filename: file.filename,
        url: file.download,
        bytes: body.byteLength,
        revision: file.revision,
        savedAt,
    };
}

/** Deletes every stored copy of one material and reports whether the device held anything. */
export async function removeSavedMaterial(id: string): Promise<boolean> {
    if (!deviceLibraryAvailable()) {
        return false;
    }

    const cache = await openLibrary();
    const keys = await cache.keys();
    const matches: Request[] = [];
    for (const key of keys) {
        const response = await cache.match(key);
        if (response && response.headers.get(entryHeaders.id) === id) {
            matches.push(key);
        }
    }
    for (const key of matches) {
        await cache.delete(key);
    }

    return matches.length > 0;
}
