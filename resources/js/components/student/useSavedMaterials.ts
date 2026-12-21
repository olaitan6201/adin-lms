import { useCallback, useEffect, useMemo, useState } from 'react';
import { usePage } from '@inertiajs/react';
import {
    deviceLibraryAvailable,
    listSavedMaterials,
    removeSavedMaterial,
    saveMaterial,
    type SavedMaterial,
    type SavedMaterialTarget,
} from '@/lib/savedMaterials';
import type { StudentDownloadFile } from '@/types/student/downloads';

/** A remove control's whole ask: which row is in flight, what to name in the notice, which copies to release. */
export type RemoveRequest = SavedMaterialTarget & { rowId: string; filename: string };

export type SavedMaterialLibrary = {
    supported: boolean;
    loaded: boolean;
    entries: SavedMaterial[];
    bytes: number;
    /** Saved copies whose material the courses still offer, at a revision other than the one on the device. */
    outdated: number;
    /** Copies held against no offered file at all, so no tile may call them current. */
    unmatched: number;
    /** When this visit last finished reading the device against the server's list. */
    checkedAt: number | null;
    /** The newest copy of one material, matched by `materials.id` so a replaced file still finds its own bytes. */
    entryFor: (materialId: string) => SavedMaterial | undefined;
    save: (file: StudentDownloadFile) => Promise<SavedMaterial>;
    /** Resolves true only when the browser actually released a copy. */
    remove: (request: RemoveRequest) => Promise<boolean>;
};

/** The newest copy this browser holds of each material it can name, entries arriving newest saved first. */
function newestPerMaterial(entries: readonly SavedMaterial[]): Map<string, SavedMaterial> {
    const found = new Map<string, SavedMaterial>();

    for (const entry of entries) {
        if (entry.materialId !== '' && !found.has(entry.materialId)) {
            found.set(entry.materialId, entry);
        }
    }

    return found;
}

/**
 * The device half of the screen. The server list arrives as props and is never rewritten here; this
 * hook only asks the browser what it holds, so a reload re-reads real bytes rather than a remembered
 * number. Every write re-reads the cache, so the tiles and the tables share one measured picture.
 */
export function useSavedMaterials(materials: readonly StudentDownloadFile[]): SavedMaterialLibrary {
    const owner = usePage<{ offlineOwner: string | null }>().props.offlineOwner;
    const [revoked, setRevoked] = useState(false);
    const supported = owner !== null && !revoked && deviceLibraryAvailable();
    const [library, setLibrary] = useState<{ owner: string | null; entries: SavedMaterial[]; checkedAt: number | null }>({
        owner: null,
        entries: [],
        checkedAt: null,
    });
    const entries = useMemo(() => library.owner === owner && !revoked ? library.entries : [], [library, owner, revoked]);
    const checkedAt = library.owner === owner && !revoked ? library.checkedAt : null;
    const loaded = !supported || library.owner === owner;
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        function identity(event: Event) {
            setRevoked((event as CustomEvent<string | null>).detail !== owner);
        }
        window.addEventListener('adin:identity', identity);
        return () => window.removeEventListener('adin:identity', identity);
    }, [owner]);

    useEffect(() => {
        if (!supported || owner === null) {
            return;
        }

        let active = true;

        listSavedMaterials(owner).then((stored) => {
            if (!active) {
                return;
            }

            setLibrary({ owner, entries: stored, checkedAt: Date.now() });
        });

        return () => {
            active = false;
        };
    }, [attempt, supported, owner]);

    const reload = useCallback(() => setAttempt((previous) => previous + 1), []);

    const save = useCallback(async (file: StudentDownloadFile) => {
        if (!supported || owner === null) {
            throw new Error('Sign in before saving a material.');
        }
        try {
            return await saveMaterial(owner, file);
        } finally {
            reload();
        }
    }, [reload, owner, supported]);

    const remove = useCallback(async (request: RemoveRequest) => {
        if (!supported || owner === null) {
            return false;
        }
        try {
            return await removeSavedMaterial(owner, request);
        } finally {
            reload();
        }
    }, [reload, owner, supported]);

    const byMaterial = useMemo(() => newestPerMaterial(entries), [entries]);
    const offered = useMemo(() => new Map(materials.map((file) => [file.materialId, file.revision])), [materials]);
    const bytes = useMemo(() => entries.reduce((total, entry) => total + entry.bytes, 0), [entries]);
    const standing = useMemo(() => {
        let outdated = 0;
        let unmatched = entries.filter((entry) => entry.materialId === '').length;

        for (const entry of byMaterial.values()) {
            if (!offered.has(entry.materialId)) {
                unmatched += 1;
            } else if (offered.get(entry.materialId) !== entry.revision) {
                outdated += 1;
            }
        }

        return { outdated, unmatched };
    }, [byMaterial, entries, offered]);

    return {
        supported,
        loaded,
        entries,
        bytes,
        outdated: standing.outdated,
        unmatched: standing.unmatched,
        checkedAt,
        entryFor: (materialId: string) => byMaterial.get(materialId),
        save,
        remove,
    };
}
