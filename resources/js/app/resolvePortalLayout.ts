import { PortalLayout } from '@/layouts/PortalLayout';

export function resolvePortalLayout() {
    document.body.dataset.shell = 'live';

    return PortalLayout;
}
