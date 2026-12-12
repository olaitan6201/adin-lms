import { Link } from '@inertiajs/react';
import { Manuscript } from '@/components/learning/Manuscript';
import { Icon } from '@/components/icons/Icon';
import type { Material, Version } from '@/components/learning/contracts';
import type { StudentPlayerActivity, StudentPlayerResource } from '@/types/student/course-player';

/** The one closed type word → glyph map the design spec allows; an unmapped format keeps the default glyph. */
const TYPE_ICONS: Record<string, string> = {
    PDF: 'document',
    DOCX: 'document',
    XLSX: 'sheet',
    MP3: 'mic',
    AUDIO: 'mic',
    Link: 'link',
};

/**
 * The glyph follows the kind word the read model sends, which is the assessment kind spelled out, so a
 * quiz and a written assignment do not wear the same mark. An unmapped kind keeps the exercise glyph.
 */
const ACTIVITY_ICONS: Record<string, string> = {
    Quiz: 'bolt',
    Assignment: 'clipboard',
    Exam: 'timer',
    Manual: 'award',
    Attendance: 'users',
    Continuous: 'activity',
};

const TILE_CLASS = 'flex items-center gap-3 rounded-xl border border-ink-100 p-3.5 text-left transition-all hover:-translate-y-0.5 hover:shadow-soft';

/** The work the lesson sets, each tile named by the kind of work it is. */
export function PlayerActivities({ activities }: { activities: StudentPlayerActivity[] }) {
    if (activities.length === 0) {
        return null;
    }

    return (
        <section>
            <h3 className="text-[14px] font-semibold text-ink-900">Exercises and revision</h3>
            <div className="mt-2 grid grid-cols-1 gap-3 sm:grid-cols-2">
                {activities.map((activity) => (
                    <Link
                        key={activity.id}
                        id={`item-${activity.id}`}
                        href={activity.href}
                        className={TILE_CLASS}
                    >
                        <span className="flex h-9 w-9 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                            <Icon name={ACTIVITY_ICONS[activity.kindLabel] ?? 'clipboard'} className="h-4 w-4" />
                        </span>
                        <span>
                            <span className="block text-[13px] font-medium text-ink-800">{activity.title}</span>
                            <span className="mt-0.5 block text-xs text-ink-500">{activity.detailLabel}</span>
                        </span>
                    </Link>
                ))}
            </div>
        </section>
    );
}

export type PlayerExternalReading = {
    name: string;
    href: string;
    body: string | null;
};

function externalHost(url: string): string | null {
    try {
        return new URL(url).hostname;
    } catch {
        return null;
    }
}

function isExternal(version: Version): version is Version & { external_url: string } {
    return version.external_url !== null;
}

/**
 * The link the lesson carries but does not embed in its own prose. A material the body already placed is
 * rendered by the reader instead, so it is never opened twice.
 */
export function playerExternalReading(
    materials: Material[],
    resources: StudentPlayerResource[],
    embedded: Set<string>,
): PlayerExternalReading | null {
    for (const material of materials) {
        if (embedded.has(material.id)) {
            continue;
        }

        const version = material.versions.find(isExternal);
        if (version !== undefined) {
            const named = resources.find((resource) => resource.id === material.id);

            return {
                name: named?.name ?? material.title,
                href: version.external_url,
                body: version.body,
            };
        }
    }

    return null;
}

/** The reading keeps its chrome block, its real hostname and the one control a link can honestly offer. */
export function PlayerExternal({ reading }: { reading: PlayerExternalReading }) {
    const host = externalHost(reading.href);

    return (
        <section>
            <h3 className="text-[14px] font-semibold text-ink-900">Embedded external reading</h3>
            <div className="mt-3 overflow-hidden rounded-xl border border-ink-100">
                <div className="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 bg-ink-50/70 px-4 py-2.5">
                    <span className="flex items-center gap-2">
                        <Icon name="link" className="h-4 w-4 text-brand-600" />
                        <span className="text-[12.5px] font-medium text-ink-800">{reading.name}</span>
                    </span>
                    <span className="font-mono text-[11px] text-ink-500">
                        external link{host === null ? '' : ` · ${host}`}
                    </span>
                </div>
                <div className="p-4">
                    {reading.body !== null && reading.body.trim() !== '' && <Manuscript text={reading.body} />}
                    <div className="mt-3 flex flex-wrap items-center gap-2">
                        <a
                            className="btn btn-outline btn-sm"
                            href={reading.href}
                            target="_blank"
                            rel="opener noreferrer"
                        >
                            <Icon name="external" className="h-4 w-4" />
                            <span>Open the live text</span>
                            <span className="sr-only">(opens in a new tab)</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>
    );
}

/** A missing format or size is simply absent from the line; the row never prints a placeholder for one. */
function resourceMeta(resource: StudentPlayerResource) {
    const parts = [resource.typeLabel, resource.sizeLabel].filter((part) => part !== null);

    if (parts.length === 0) {
        return null;
    }

    return <span className="mt-0.5 block text-[11.5px] text-ink-500">{parts.join(' · ')}</span>;
}

/** Files the learner may keep, in the compact list. No download href means no affordance, never a dead one. */
export function PlayerResources({ resources }: { resources: StudentPlayerResource[] }) {
    if (resources.length === 0) {
        return null;
    }

    return (
        <section>
            <h3 className="text-[14px] font-semibold text-ink-900">Resources for this lesson</h3>
            <ul className="mt-2 divide-y divide-ink-100 rounded-xl border border-ink-100">
                {resources.map((resource) => (
                    <li key={resource.id} className="flex items-center gap-3 px-3.5 py-3">
                        <span className="flex h-8 w-8 shrink-0 items-center justify-center rounded-lg bg-ink-50 text-ink-500">
                            <Icon name={TYPE_ICONS[resource.typeLabel ?? ''] ?? 'document'} className="h-4 w-4" />
                        </span>
                        <span className="min-w-0 flex-1">
                            <span className="block truncate text-[13px] font-medium text-ink-800">{resource.name}</span>
                            {resourceMeta(resource)}
                        </span>
                        {resource.downloadHref !== null && (
                            <a
                                download
                                href={resource.downloadHref}
                                aria-label={`Download ${resource.name}`}
                                className="btn btn-ghost btn-sm"
                            >
                                <Icon name="download" className="h-4 w-4" />
                            </a>
                        )}
                    </li>
                ))}
            </ul>
        </section>
    );
}
