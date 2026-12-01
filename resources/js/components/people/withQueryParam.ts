/** Points the desk URL at one drawer payload, or at the plain list when the value is null. */
export function withQueryParam(url: string, key: string, value: string | null): string {
    const [path, query = ''] = url.split('?');
    const params = new URLSearchParams(query);
    if (value === null) {
        params.delete(key);
    } else {
        params.set(key, value);
    }
    const search = params.toString();

    return search === '' ? path : `${path}?${search}`;
}
