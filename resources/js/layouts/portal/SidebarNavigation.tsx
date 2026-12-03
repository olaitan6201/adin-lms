import { Link } from '@inertiajs/react';
import type { LinkPicker } from '@/types/navigation/shell';
import { useWorkspaceShell } from '../workspace/shellModel';

export function SidebarNavigation({ path, onNavigate, onPick }: {
    path: string;
    onNavigate?: () => void;
    onPick?: (picker: LinkPicker) => void;
}) {
    const { live } = useWorkspaceShell();
    const activeHref = live?.groups
        .flatMap(group => group.links)
        .map(link => link.href)
        .filter(href => href === path || (href !== '/' && path.startsWith(`${href}/`)))
        .sort((a, b) => b.length - a.length)[0];
    const groups = (live?.groups ?? []).map(({ label, links }) => ({
        label,
        links: links.map(({ href, label: text, Icon: Mark, picker }) => ({
            href,
            label: text,
            picker,
            mark: <Mark className="size-4 shrink-0" aria-hidden="true" />,
            current: href === activeHref ? (path === href ? 'page' as const : 'location' as const) : undefined,
        })),
    }));
    const visibleGroups = groups.filter(group => group.links.length);

    return (
        <nav className="min-h-0 flex-1 overflow-y-auto px-3 pb-4" data-scroll aria-label="Primary">
            {visibleGroups.map(({ label, links }) => (
                <div className="mt-4" key={label}>
                    <p className="rail-section">{label}</p>
                    <ul className="mt-1 space-y-0.5">
                        {links.map(({ href, mark, label: text, current, picker }) => (
                            <li key={href}>
                                {picker ? (
                                    <button
                                        type="button"
                                        aria-haspopup="dialog"
                                        aria-current={current}
                                        className={`rail-link w-full text-left ${current ? 'rail-link-active' : ''}`}
                                        onClick={() => onPick?.(picker)}
                                    >
                                        {mark}
                                        <span className="truncate">{text}</span>
                                    </button>
                                ) : (
                                    <Link
                                        href={href}
                                        onClick={onNavigate}
                                        aria-current={current}
                                        className={`rail-link ${current ? 'rail-link-active' : ''}`}
                                    >
                                        {mark}
                                        <span className="truncate">{text}</span>
                                    </Link>
                                )}
                            </li>
                        ))}
                    </ul>
                </div>
            ))}
        </nav>
    );
}
