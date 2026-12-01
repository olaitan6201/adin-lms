const sections = ['catalogue', 'versions', 'mapping'] as const;

export type Section = (typeof sections)[number];

/**
 * A deep link such as ?section=mapping opens that tab; otherwise the prototype default.
 */
export function requestedSection(url: string): Section {
    const requested = new URLSearchParams(url.split('?')[1] ?? '').get('section');

    return sections.find((id) => id === requested) ?? 'catalogue';
}

export function requestedDrawer(url: string): boolean {
    return new URLSearchParams(url.split('?')[1] ?? '').get('open') === 'mapping';
}
