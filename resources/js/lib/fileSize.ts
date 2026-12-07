/**
 * The platform's decimal byte figure, moved out of the downloads table unchanged: 860 000 bytes reads
 * `0.9 MB`, not `860 KB`. The register and the device tiles must not disagree about a file's size.
 */
export function fileSize(bytes: number): string {
    if (bytes < 1000) {
        return `${bytes} B`;
    }

    return bytes < 1_000_000 ? `${(bytes / 1000).toFixed(1)} kB` : `${(bytes / 1_000_000).toFixed(1)} MB`;
}
