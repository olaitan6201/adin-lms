const aliases: Record<string, string> = {
    'admin/qa': 'demo/admin/qa-review',
    'student/downloads': 'student/offline-downloads',
};

export function workspaceUrl(screen: string): string {
    if (screen.startsWith('admin/') && document.body.dataset.shell !== 'live') {
        return `/${aliases[screen] ?? `demo/${screen}`}`;
    }

    return `/${aliases[screen] ?? screen}`;
}
