const sections = ['catalogue', 'versions'] as const;

export type Section = (typeof sections)[number];

/**
 * A deep link such as ?section=versions opens that tab; otherwise the catalogue.
 */
export function requestedSection(url: string): Section {
    const requested = new URLSearchParams(url.split('?')[1] ?? '').get('section');

    return sections.find((id) => id === requested) ?? 'catalogue';
}
