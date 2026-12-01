import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';
import { Icon } from '@/components/icons/Icon';
import { Note } from '@/components/ui/feedback/Note';

const SHIPPED: [string, string][] = [
    [
        'Landmarks and skip link',
        'A skip link sits at the top of the portal chrome, and each page puts its content in a main landmark.',
    ],
    ['Named controls', 'Icon-only buttons carry accessible labels; dialogs and drawers close by name and Escape.'],
    ['Visible focus', 'Focus rings are preserved for keyboard users, including inside tabs and segmented controls.'],
    ['Keyboard reachability', 'Tabs, tables and panels move with Tab; Enter or Space activates the focused control.'],
    ['Command search', 'Ctrl or Cmd with K opens the portal search, except while another dialog or sheet is open.'],
    ['Text scale', 'The workspace top bar offers a three-step text size control that persists per device.'],
    ['Reduced motion', 'Animation and transition durations collapse when the platform asks for reduced motion.'],
];

const NOT_EVIDENCED: [string, string][] = [
    ['Automated accessibility checks', 'No axe-style scan runs in the build pipeline, so no rule set is checked across the portal.'],
    ['Screen reader behaviour', 'Announcement order and live-region wording need testing with assistive technology.'],
    [
        'Colour contrast',
        'Contrast is computed for shell text, form borders and submit buttons in the Playwright suite; no page-wide ratio pass exists.',
    ],
    [
        '320 pixel reflow',
        'The shell, structure, examination setup and report pages are reflowed at 320 pixels; the other desks are not.',
    ],
    ['Target size', 'Pointer targets are not measured against the 24 by 24 CSS pixel criterion.'],
    [
        'Examination keyboard behaviour',
        'The portal has no in-browser examination paper yet, so there is no candidate keyboard flow to assess.',
    ],
];

function tile(label: string, value: string, tone: string) {
    return (
        <div
            className="rounded-xl border border-ink-100 p-3.5"
            key={label}
        >
            <p className="text-[11px] font-medium uppercase tracking-wide text-ink-400">{label}</p>
            <p className={`mt-1 text-xl font-semibold tracking-[-0.02em] tnum ${tone}`}>{value}</p>
        </div>
    );
}

function checkItem([item, detail]: [string, string], ok: boolean) {
    return (
        <li
            className="flex items-start gap-2.5"
            key={item}
        >
            <span
                className={`mt-0.5 flex h-4 w-4 shrink-0 items-center justify-center rounded-full ${
                    ok ? 'bg-brand-100 text-brand-700' : 'bg-amber-100 text-amber-700'
                }`}
            >
                <Icon
                    name={ok ? 'check' : 'alert'}
                    className="h-3 w-3"
                />
            </span>
            <span>
                <span className="block text-[13px] font-medium text-ink-800">{item}</span>
                <span className="mt-0.5 block text-[12.5px] leading-relaxed text-ink-500">{detail}</span>
            </span>
        </li>
    );
}

export function AccessibilityTab() {
    return (
        <div className="space-y-5">
            <Note tone="amber">
                This is a statement of what the build ships and what it has not yet proven. No accessibility test
                harness runs in this pipeline and no conformance report has been published, so nothing here is a
                conformance claim.
            </Note>
            <RegistryPanel
                title="Accessibility target"
                subtitle="The standard the institution has adopted for the platform"
                actions={
                    <>
                        <Badge tone="sky">WCAG 2.2 AA</Badge>
                        <a
                            className="btn btn-outline btn-sm"
                            href="https://www.w3.org/WAI/WCAG22/quickref/?currentsidebar=%23col_overview&grades=aa"
                            rel="noreferrer"
                            target="_blank"
                        >
                            Open the standard
                        </a>
                    </>
                }
            >
                <p className="max-w-3xl text-[13.5px] leading-relaxed text-ink-700">
                    The platform is designed against Web Content Accessibility Guidelines 2.2 at level AA, with the
                    comparable European standard EN 301 549 and the Section 508 rules noted where a US-funded
                    programme requires them.
                </p>
                <div className="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-3">
                    {tile('Automated checks in builds', 'None yet', 'text-amber-700')}
                    {tile('Assistive-technology testing', 'Not scheduled', 'text-amber-700')}
                    {tile('Conformance report published', 'No', 'text-rose-700')}
                </div>
            </RegistryPanel>
            <div className="grid grid-cols-1 gap-5 xl:grid-cols-2">
                <RegistryPanel
                    title="Shipped in this build"
                    subtitle="Controls present in the application source, not yet independently verified"
                >
                    <ul className="space-y-2.5">{SHIPPED.map((row) => checkItem(row, true))}</ul>
                </RegistryPanel>
                <RegistryPanel
                    title="Target, not yet evidenced"
                    subtitle="Requires a test with assistive technology or a measurement pass before any claim"
                >
                    <ul className="space-y-2.5">{NOT_EVIDENCED.map((row) => checkItem(row, false))}</ul>
                </RegistryPanel>
            </div>
            <RegistryPanel
                title="Keyboard map"
                subtitle="The shortcuts a keyboard user needs in this build"
            >
                <div
                    className="overflow-x-auto"
                    data-scroll
                >
                    <table className="tbl">
                        <thead>
                            <tr>
                                <th scope="col">Keys</th>
                                <th scope="col">Action</th>
                            </tr>
                        </thead>
                        <tbody>
                            {[
                                ['Ctrl K', 'Open the portal search'],
                                ['Tab', 'Move between the rail, the top bar and the main region'],
                                ['Escape', 'Close the search, the drawer and any open dialog'],
                                ['Enter or Space', 'Activate the focused control'],
                            ].map(([keys, action]) => (
                                <tr key={keys}>
                                    <td>
                                        <span className="kbd">{keys}</span>
                                    </td>
                                    <td className="text-[13px] text-ink-700">{action}</td>
                                </tr>
                            ))}
                        </tbody>
                    </table>
                </div>
            </RegistryPanel>
        </div>
    );
}
