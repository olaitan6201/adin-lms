import type { WorkspaceShellModel } from '@/types/navigation/shell';
import { adminIcon } from '../portal/adminIcons';
import { navigationGroups, type Destination } from '../portal/navigationGroups';

type AdminGroup = {
    label: string;
    links: { label: string; href: string; icon: string }[];
};

export type PortalProps = {
    signedIn?: boolean;
    workspaceHome?: string;
    branding?: { institution: string; logoWhite: string; logoFull: string };
    portalIdentity?: { name: string; role: string } | null;
    topbarTitle?: string;
    academicLinks?: Destination[];
    adminNavigation?: AdminGroup[];
    academicPeriod?: { year: string; semester: string } | null;
};

export function liveWorkspaceShell(props: PortalProps): WorkspaceShellModel {
    const signedIn = props.signedIn === true;
    const routes = document.body.dataset;
    const home = signedIn ? props.workspaceHome ?? '/dashboard' : '/portal';
    const adminGroups = signedIn ? props.adminNavigation ?? [] : [];
    const groups = adminGroups.length
        ? adminGroups.map(({ label, links }) => ({
              label,
              links: links.map(({ href, label: text, icon }) => ({ href, label: text, Icon: adminIcon(icon) })),
          }))
        : navigationGroups(signedIn, props.academicLinks ?? [], home).map(({ label, links }) => ({
              label,
              links: links.flatMap(({ href, label, Icon }) => href ? [{ href, label, Icon }] : []),
          }));

    return {
        brand: {
            name: 'AdinOpen LMS',
            institution: props.branding?.institution ?? 'AdinOpen LMS',
            crest: props.branding?.logoWhite
                ? { kind: 'image', src: props.branding.logoWhite }
                : { kind: 'symbol', href: '/brand/adin/crest.svg#crest-art' },
        },
        academicPeriod: props.academicPeriod ?? undefined,
        notices: [],
        live: {
            groups,
            account: signedIn ? props.portalIdentity ?? null : null,
            home,
            notifications: signedIn ? routes.inbox : undefined,
            settings: signedIn
                ? props.academicLinks?.find(link => link.label === 'Notification settings')?.href
                : undefined,
            profile: signedIn ? routes.profile : undefined,
            signedIn,
        },
    };
}
