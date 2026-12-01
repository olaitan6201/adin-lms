const sections = ['catalogue', 'versions'] as const;

export type Section = (typeof sections)[number];

/**
 * A deep link such as ?section=versions opens that tab; otherwise the catalogue.
 */
export function requestedSection(url: string): Section {
    const requested = new URLSearchParams(url.split('?')[1] ?? '').get('section');

    return sections.find((id) => id === requested) ?? 'catalogue';
}

/** Applies query changes to a desk URL; a null value removes the parameter. */
export function queryTarget(url: string, changes: Record<string, string | null>): string {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);

    Object.entries(changes).forEach(([key, value]) => {
        if (value === null) {
            params.delete(key);
        } else {
            params.set(key, value);
        }
    });

    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}

/** The version drawer deep link, which also keeps the versions tab open. */
export function versionTarget(url: string, version: string | null): string {
    return queryTarget(url, { section: 'versions', version });
}
