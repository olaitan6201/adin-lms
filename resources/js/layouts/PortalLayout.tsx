import { usePage } from '@inertiajs/react';
import { useEffect, useRef, type ReactNode } from 'react';
import type { WorkspaceShellModel } from '@/types/navigation/shell';
import { ConnectionStatus } from './portal/ConnectionStatus';
import { PortalChrome } from './portal/PortalChrome';
import { liveWorkspaceShell, type PortalProps } from './workspace/liveWorkspaceShell';
import { WorkspaceShellContext } from './workspace/shellModel';
import { WorkspaceOverlays } from './workspace/WorkspaceOverlays';

export function PortalLayout({ children }: { children: ReactNode }) {
    const { component, props, url } = usePage<PortalProps>();
    const path = url.split(/[?#]/)[0];
    const previous = useRef(path);
    const authContent = useRef<HTMLDivElement>(null);

    useEffect(() => {
        if (previous.current !== path) {
            previous.current = path;
            authContent.current?.focus({ preventScroll: true });
        }
    }, [path]);

    if (component.startsWith('Auth/') || component === 'Security/Challenge' || component === 'Security/BackupCodes') {
        return (
            <div className="portal-bare">
                <ConnectionStatus />
                <div
                    id="portal-content"
                    className="outline-none"
                    tabIndex={-1}
                    ref={authContent}
                >
                    {children}
                </div>
            </div>
        );
    }

    const model = liveWorkspaceShell(props);
    const destination = model.live?.groups
        .flatMap(group => group.links)
        .filter(link => path === link.href || path.startsWith(`${link.href}/`))
        .sort((a, b) => b.href.length - a.href.length)[0];
    const segments = component.split('/');
    const componentName = segments.at(-1) ?? '';
    const componentLabel = componentName.replace(/([a-z])([A-Z])/g, '$1 $2');
    const title = props.topbarTitle ?? destination?.label ?? componentLabel;

    return (
        <PortalContent path={path} title={title} model={model}>
            {children}
        </PortalContent>
    );
}

function PortalContent({ path, title, model, children }: {
    path: string;
    title: string;
    model: WorkspaceShellModel;
    children: ReactNode;
}) {
    return (
        <WorkspaceShellContext.Provider value={model}>
            <WorkspaceOverlays>
                <PortalChrome
                    path={path}
                    title={title}
                >
                    {children}
                </PortalChrome>
            </WorkspaceOverlays>
        </WorkspaceShellContext.Provider>
    );
}
