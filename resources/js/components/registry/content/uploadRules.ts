import { ALLOW_LIST_REFUSAL, type DraftGroup, type UploadGroupRow, type UploadAllowListPayload } from './uploadAllowList';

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

/** Laravel reads the extension the same way: text after the last dot, and nothing for a dotfile. */
export function extensionOf(name: string): string {
    const dot = name.lastIndexOf('.');

    return dot < 1 ? '' : name.slice(dot + 1).toLowerCase();
}

/** The reason the desk can give before a submit, or an empty string when the file may be sent. */
export function checkRefusal(file: File, payload: UploadAllowListPayload | null): string {
    if (payload === null) {
        return '';
    }

    const extension = extensionOf(file.name);
    if (extension === '') {
        return 'This file has no extension, so the allow-list cannot check which type it claims to be.';
    }

    if (!payload.allowed.includes(extension)) {
        return ALLOW_LIST_REFUSAL;
    }

    if (file.size > payload.sizeLimitMib * 1024 * 1024) {
        return `This file is larger than the ${payload.sizeLimitMib} MiB ceiling the content desk applies.`;
    }

    return '';
}

/** The JSON body UploadAllowListRequest reads: every group is sent, even one admitting no type. */
export function saveBody(draft: DraftGroup[]): { groups: { group: string; extensions: string[] }[] } {
    return { groups: draft.map((row) => ({ group: row.group, extensions: [...row.extensions] })) };
}

/** The prototype dropzone hint, rebuilt from the live allow-list instead of a hard-coded type list. */
export function dropHint(payload: UploadAllowListPayload | null, failed: boolean): string {
    if (payload === null) {
        return failed
            ? 'The allow-list could not be read, so only the server checks the file type.'
            : 'Reading the institution allow-list…';
    }

    const types = payload.allowed.map((extension) => extension.toUpperCase()).join(', ');

    return `${types} up to ${payload.sizeLimitMib} MiB`;
}

/** Guides the operating system's picker only; the server re-checks the type on the write. */
export function dropAccept(payload: UploadAllowListPayload | null): string | undefined {
    if (payload === null) {
        return undefined;
    }

    return payload.allowed.map((extension) => `.${extension}`).join(',');
}

/** A refused visit is shown in the server's words rather than a generic failure. */
export function serverMessage(bag: Record<string, string>): string {
    const messages = Object.values(bag).filter((message) => message !== '');

    return messages.length > 0
        ? messages.join(' ')
        : 'The material was not stored. Check the details above and try again.';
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
