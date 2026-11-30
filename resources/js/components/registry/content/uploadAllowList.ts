import { useEffect, useState } from 'react';
import type { ContentRoutes } from '@/types/registry/content';

/** One validation the server actually runs for a group, from UploadValidationMode::label(). */
export interface UploadCheck {
    mode: string;
    label: string;
}

/** One row of UploadAllowList::rows(): the group and the extensions currently admitted for it. */
export interface UploadGroupRow {
    group: string;
    label: string;
    extensions: string[];
    accepted: string;
    checks: UploadCheck[];
}

/** One row of ContentUploadLedger::recent(): a write UploadAllowList::guard() refused. */
export interface UploadRejection {
    file: string;
    extension: string;
    reason: string;
    by: string | null;
    at: string | null;
}

export interface UploadAllowListPayload {
    groups: UploadGroupRow[];
    allowed: string[];
    sizeLimitMib: number;
    rejections: UploadRejection[];
}

/** The shape UploadAllowListRequest::groups() expects, held by the editor until it is saved. */
export interface DraftGroup {
    group: string;
    extensions: string[];
}

/**
 * ContentDeskPage publishes the desk route map. The upload endpoints share its prefix, so the panel
 * derives them until the controller publishes an explicit `allowList` entry with the same URL.
 */
export type ContentRouteMap = ContentRoutes & { allowList?: string | null };

export interface UploadAllowListState {
    endpoint: string;
    payload: UploadAllowListPayload | null;
    failed: boolean;
    reload: () => void;
}

/** Verbatim from UploadAllowList::guard(): a refused type is named in the server's own words. */
export const ALLOW_LIST_REFUSAL = 'This file type is not on the institution upload allow-list.';

export function allowListEndpoint(routes: ContentRouteMap): string {
    if (routes.allowList) {
        return routes.allowList;
    }

    return `${routes.page.replace(/\/+$/, '')}/upload`;
}

async function readAllowList(endpoint: string): Promise<UploadAllowListPayload | null> {
    try {
        const response = await fetch(endpoint, {
            headers: { Accept: 'application/json' },
            credentials: 'same-origin',
        });

        return response.ok ? ((await response.json()) as UploadAllowListPayload) : null;
    } catch {
        return null;
    }
}

/** Reads the institution allow-list once per mount and reloads it after a save or a refused read. */
export function useUploadAllowList(routes: ContentRouteMap): UploadAllowListState {
    const endpoint = allowListEndpoint(routes);
    const [payload, setPayload] = useState<UploadAllowListPayload | null>(null);
    const [failed, setFailed] = useState(false);
    const [attempt, setAttempt] = useState(0);

    useEffect(() => {
        let active = true;

        readAllowList(endpoint).then((value) => {
            if (!active) {
                return;
            }

            setPayload(value);
            setFailed(value === null);
        });

        return () => {
            active = false;
        };
    }, [endpoint, attempt]);

    return { endpoint, payload, failed, reload: () => setAttempt((previous) => previous + 1) };
}
