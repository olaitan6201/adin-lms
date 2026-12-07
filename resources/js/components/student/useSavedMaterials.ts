import { useCallback, useEffect, useMemo, useState } from 'react';
import {
    deviceLibraryAvailable,
    listSavedMaterials,
    removeSavedMaterial,
    saveMaterial,
    type SavedMaterial,
} from '@/lib/savedMaterials';
import type { StudentDownloadFile } from '@/types/student/downloads';

export type SavedMaterialLibrary = {
    supported: boolean;
    loaded: boolean;
    entries: SavedMaterial[];
    bytes: number;
    /** Saved copies whose file is still offered at a different revision. */
    outdated: number;
    /** When this visit last finished reading the device against the server's list. */
    checkedAt: number | null;
    entryFor: (id: string) => SavedMaterial | undefined;
    save: (file: StudentDownloadFile) => Promise<SavedMaterial>;
    /** Resolves true only when the browser actually released a copy. */
    remove: (id: string) => Promise<boolean>;
};

/**
 * The device half of the screen. The server list arrives as props and is never rewritten here; this
 * hook only asks the browser what it holds, so a reload re-reads real bytes rather than a remembered
 * number. Every write re-reads the cache, so the tiles and the tables share one measured picture.
 */
export function useSavedMaterials(materials: readonly StudentDownloadFile[]): SavedMaterialLibrary {
    const supported = deviceLibraryAvailable();
    const [entries, setEntries] = useState<SavedMaterial[]>([]);
    const [checkedAt, setCheckedAt] = useState<number | null>(null);
    const [loaded, setLoaded] = useState(!supported);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        if (!supported) {
            return;
        }

        let active = true;

        listSavedMaterials().then((stored) => {
            if (!active) {
                return;
            }

            setEntries(stored);
            setCheckedAt(Date.now());
            setLoaded(true);
        });

        return () => {
            active = false;
        };
    }, [attempt, supported]);

    const reload = useCallback(() => setAttempt((previous) => previous + 1), []);

    const save = useCallback(async (file: StudentDownloadFile) => {
        try {
            return await saveMaterial(file);
        } finally {
            reload();
        }
    }, [reload]);

    const remove = useCallback(async (id: string) => {
        try {
            return await removeSavedMaterial(id);
        } finally {
            reload();
        }
    }, [reload]);

    const byId = useMemo(() => new Map(entries.map((entry) => [entry.id, entry])), [entries]);
    const offered = useMemo(() => new Map(materials.map((file) => [file.id, file.revision])), [materials]);
    const bytes = useMemo(() => entries.reduce((total, entry) => total + entry.bytes, 0), [entries]);
    const outdated = useMemo(() => entries.filter((entry) => {
        return offered.has(entry.id) && offered.get(entry.id) !== entry.revision;
    }).length, [entries, offered]);

    return {
        supported,
        loaded,
        entries,
        bytes,
        outdated,
        checkedAt,
        entryFor: (id: string) => byId.get(id),
        save,
        remove,
    };
}
