import { useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Note } from '@/components/ui/feedback/Note';
import { Card } from '@/components/ui/layout/Card';
import { PageHeader } from '@/components/ui/layout/PageHeader';
import type { CalendarEvent as Entry, ScheduleData } from '@/types/calendar/calendar';
import { Drawer } from '@/components/ui/overlays/DialogDrawer';
import { type TeachingRole } from '@/types/identity/roles';
import { calendarMonth } from './calendarMonth';
import { EventDetail } from './EventDetail';
import { EventEditor } from './EventEditor';
import { exportCalendar } from './exportCalendar';
import { WorkspaceMonthGrid } from './WorkspaceMonthGrid';

import { CalendarAgenda } from './CalendarAgenda';

/** The order the shared calendar offers the date filters, not the store's declaration order. */
const FILTER_ORDER = ['Examination', 'Deadline', 'Teaching'];

function filterLabels(kinds: ScheduleData['kinds']): string[] {
    const available = kinds.map(({ kind }) => kind);
    const ordered = FILTER_ORDER.filter((kind) => available.includes(kind));

    return ['All', ...ordered, ...available.filter((kind) => !FILTER_ORDER.includes(kind))];
}

export function Calendar({ role, data }: {
    data: ScheduleData;
    role: TeachingRole;
}) {
    const { today, term, events, kinds, milestones, flash } = data;
    const [offset, setOffset] = useState(0);
    const [filter, setFilter] = useState('All');
    const [selected, setSelected] = useState<Entry | 'new' | null>(null);
    const { title: month, days, firstDate } = calendarMonth(today, offset);
    const visibleEvents = filter === 'All' ? events : events.filter((event) => event.kind === filter);
    const createHref = data.create_href;
    const referenceHref = data.reference_href;
    const adding = selected === 'new';
    const detail = selected && selected !== 'new' ? selected : null;

    function recorded() {
        setFilter('All');
        setSelected(null);
    }

    const add = createHref ? (
        <Action icon="plus" variant="primary" onClick={() => setSelected('new')}>
            Add event
        </Action>
    ) : null;
    const upcoming = events
        .filter((e) => e.date >= today)
        .sort((a, b) => (a.date + a.time).localeCompare(b.date + b.time))
        .slice(0, 8);
    return (
        <main className="engagement-workspace engagement-calendar space-y-5">
            <PageHeader
                eyebrow="Schedule"
                title="Calendar"
                description={`Teaching sessions, examinations, deadlines and institutional dates ${role === 'student' ? 'that apply to your registrations' : 'across the institution'}.`}
                actions={
                    <>
                        <Action icon="download" onClick={() => exportCalendar(events)}>
                            Export calendar
                        </Action>
                        {add}
                    </>
                }
            />
            {flash && (
                <Note role="status" aria-live="polite" tone="emerald">
                    {flash}
                </Note>
            )}
            <div className="grid grid-cols-1 items-start gap-5 xl:grid-cols-[minmax(0,2fr)_minmax(0,1fr)]">
                <Card
                    title={month}
                    subtitle={`${term} - dates recorded on this desk, with classes, deadlines and examinations alongside them`}
                    bodyClassName="p-0"
                    actions={
                        <>
                            <Action icon="calendar" size="sm" onClick={() => setOffset(0)}>
                                Today
                            </Action>
                            {createHref && (
                                <Action
                                    icon="plus"
                                    size="sm"
                                    variant="primary"
                                    onClick={() => setSelected('new')}
                                >
                                    Add event
                                </Action>
                            )}
                        </>
                    }
                >
                    <div className="flex flex-wrap items-center justify-between gap-3 border-b border-ink-100 px-5 py-3">
                        <div className="flex items-center gap-2">
                            <button
                                className="btn btn-ghost btn-sm"
                                type="button"
                                aria-label="Previous month"
                                onClick={() => setOffset(offset - 1)}
                            >
                                <Icon name="chevronLeft" className="size-4" />
                            </button>
                            <span className="text-[13px] font-semibold text-ink-800">{month}</span>
                            <button
                                className="btn btn-ghost btn-sm"
                                type="button"
                                aria-label="Next month"
                                onClick={() => setOffset(offset + 1)}
                            >
                                <Icon name="chevronRight" className="size-4" />
                            </button>
                        </div>
                        <div className="max-w-full min-w-0 overflow-x-auto" data-scroll>
                            <div className="inline-flex items-center gap-0.5 rounded-lg bg-ink-100 p-0.5">
                                {filterLabels(kinds).map((kind) => (
                                    <button
                                        key={kind}
                                        type="button"
                                        aria-pressed={filter === kind}
                                        onClick={() => setFilter(kind)}
                                        className={`rounded-md px-2.5 py-1 text-xs font-semibold transition-colors ${filter === kind ? 'bg-white text-ink-900 shadow-sm' : 'text-ink-500 hover:text-ink-800'}`}
                                    >
                                        {kind === 'Deadline' || kind === 'Examination' ? `${kind}s` : kind}
                                    </button>
                                ))}
                            </div>
                        </div>
                    </div>
                    <WorkspaceMonthGrid
                        today={today}
                        days={days}
                        events={visibleEvents}
                        onSelect={setSelected}
                    />
                </Card>
                <CalendarAgenda
                    upcoming={upcoming}
                    calendarKinds={kinds}
                    milestones={milestones}
                    onSelect={setSelected}
                />
            </div>
            {selected && (
                <Drawer
                    title={detail ? detail.title : 'Add event'}
                    close={() => setSelected(null)}
                >
                    {adding && createHref !== null && referenceHref !== null && (
                        <EventEditor
                            action={createHref}
                            kinds={kinds}
                            defaultDate={offset === 0 ? today : firstDate}
                            defaultTime={data.defaultTime}
                            referenceHref={referenceHref}
                            onRecorded={recorded}
                        />
                    )}
                    {detail && <EventDetail event={detail} />}
                </Drawer>
            )}
        </main>
    );
}
