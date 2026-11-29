import { Link } from '@inertiajs/react';
import { Icon } from '@/components/icons/Icon';
import type { ReactNode } from 'react';
import { InstallPortal } from './InstallPortal';
import { SidebarNavigation } from './SidebarNavigation';
import { useWorkspaceShell } from '../workspace/shellModel';
import { InstitutionMark } from '@/components/icons/InstitutionMark';

export function PortalRail({
    path,
    close,
    onNavigate,
}: {
    path: string;
    close?: ReactNode;
    onNavigate?: () => void;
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
            <SidebarNavigation path={path} onNavigate={onNavigate} />
            {live?.signedIn && (
                <footer className="portal-rail-footer">
                    <InstallPortal />
                    <Link href="/logout" method="post" as="button">
                        <Icon name="logout" className="size-4 shrink-0" />
                        Sign out
                    </Link>
                </footer>
            )}
        </>
    );
}
