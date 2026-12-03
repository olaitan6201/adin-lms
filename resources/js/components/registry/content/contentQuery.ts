export const contentTabs = ['modules', 'resources', 'checklist'] as const;

export type ContentTab = (typeof contentTabs)[number];

export interface ContentQuery {
    tab: ContentTab;
    q: string;
    module: string;
    access: string;
}

function params(): URLSearchParams {
    if (typeof window === 'undefined') {
        return new URLSearchParams();
    }

    return new URLSearchParams(window.location.search);
}

/** The desk opens on the tab and filter the address asks for, so a module link can deep-link its resources. */
export function readContentQuery(): ContentQuery {
    const search = params();
    const asked = search.get('tab');

    return {
        tab: contentTabs.find((tab) => tab === asked) ?? 'modules',
        q: search.get('q') ?? '',
        module: search.get('module') ?? '',
        access: search.get('access') ?? '',
    };
}

/** Keeps the address in step with the desk without a server visit; the default tab stays out of the URL. */
export function writeContentQuery(query: ContentQuery): void {
    if (typeof window === 'undefined') {
        return;
    }

    const search = new URLSearchParams();
    if (query.tab !== 'modules') {
        search.set('tab', query.tab);
    }
    if (query.q !== '') {
        search.set('q', query.q);
    }
    if (query.module !== '') {
        search.set('module', query.module);
    }
    if (query.access !== '') {
        search.set('access', query.access);
    }

    const suffix = search.toString();
    const url = suffix === '' ? window.location.pathname : `${window.location.pathname}?${suffix}`;
    window.history.replaceState(window.history.state, '', url);
}
