import type { DraftGroup, UploadGroupRow } from './uploadAllowList';

/** Badge tone per UploadValidationMode wire value. */
export const checkTones: Record<string, string> = {
    'file-signature': 'sky',
    'office-package': 'emerald',
    'text-content': 'slate',
    'link-scheme': 'emerald',
    unsupported: 'amber',
};

/** UploadAllowListRequest caps one group at 40 extensions. */
export const MAX_TYPES = 40;

/** The JSON body UploadAllowListRequest reads: every group is sent, even one admitting no type. */
export function saveBody(draft: DraftGroup[]): { groups: { group: string; extensions: string[] }[] } {
    return { groups: draft.map((row) => ({ group: row.group, extensions: [...row.extensions] })) };
}

/** Turns the save error bag into readable rows carrying the group label and the server's own message. */
export function allowListErrors(errors: Record<string, unknown>, groups: UploadGroupRow[]): string[] {
    return Object.entries(errors)
        .filter(([field]) => field.startsWith('groups.'))
        .map(([field, message]) => {
            const index = Number(field.split('.')[1]);

            return `${groups[index]?.label ?? 'Allow-list'}: ${String(message)}`;
        });
}
