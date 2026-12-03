import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icons/Icon';
import type { ReactNode } from 'react';
import type { LinkPicker } from '@/types/navigation/shell';
import { InstallPortal } from './InstallPortal';
import { SidebarNavigation } from './SidebarNavigation';
import { useWorkspaceShell } from '../workspace/shellModel';
import { InstitutionMark } from '@/components/icons/InstitutionMark';

const ROLE_SHORT_CODES: Record<string, string> = {
    'super admin': 'ICT',
    'ict admin': 'ICT',
    lecturer: 'LECT',
    student: 'STU',
    guardian: 'GUARD',
};

function roleCode(role: string): string {
    const primary = role.split(',')[0].trim().toLowerCase();
    const known = ROLE_SHORT_CODES[primary];

    if (known) {
        return known;
    }

    return primary
        .split(/\s+/)
        .filter(Boolean)
        .slice(0, 2)
        .map(part => part[0])
        .join('')
        .toUpperCase();
}

function IdentityCard({ name, role, href }: { name: string; role: string; href?: string }) {
    const body = (
        <>
            <span className="flex size-8 shrink-0 items-center justify-center rounded-lg bg-brand-500/20 text-[10px] font-bold text-brand-300">
                {roleCode(role)}
            </span>
            <span className="min-w-0 flex-1">
                <span className="block truncate text-[13px] font-medium text-white">{name}</span>
                <span className="block truncate text-[11px] text-ink-400">{role}</span>
            </span>
            {href && <Icon name="chevronDown" className="size-4 shrink-0 text-ink-400" />}
        </>
    );

    const className = 'portal-identity-card mx-3 mt-3 flex items-center gap-3 rounded-xl border border-white/10 bg-white/5 px-3 py-2.5 text-left';

    return href ? (
        <Link href={href} className={`${className} hover:bg-white/10`} aria-label={`Signed in as ${name}`}>
            {body}
        </Link>
    ) : (
        <div className={className} aria-label={`Signed in as ${name}`}>
            {body}
        </div>
    );
}

export function PortalRail({
    path,
    close,
    onNavigate,
    onPick,
}: {
    path: string;
    close?: ReactNode;
    onNavigate?: () => void;
    onPick?: (picker: LinkPicker) => void;
}) {
    const { brand, live } = useWorkspaceShell();
    const home = live?.home ?? '/portal';

    return (
        <>
            <div className="portal-brand-row">
                <Link href={home} className="portal-brand" onClick={onNavigate}>
                    <InstitutionMark source={brand.crest} className="h-9 w-auto shrink-0" />
                    <span>
                        <strong>{brand.name}</strong>
                        <small>{brand.institution}</small>
                    </span>
                </Link>
                {close}
            </div>
            {live?.signedIn && live.account && (
                <IdentityCard name={live.account.name} role={live.account.role} href={live.profile} />
            )}
            <SidebarNavigation path={path} onNavigate={onNavigate} onPick={onPick} />
            {live?.signedIn && (
                <footer className="portal-rail-footer">
                    <div>
                        <Icon name="shield" className="size-4 shrink-0" />
                        <span>
                            <strong>Protected session</strong>
                            <small>MFA enforced for privileged roles</small>
                        </span>
                    </div>
                    <InstallPortal />
                    <Link href="/logout" method="post" as="button">
                        <Icon name="logout" className="size-4 shrink-0" />
                        Sign out of this session
                    </Link>
                </footer>
            )}
        </>
    );
}
