import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { Badge } from '@/components/ui/data-display/Badge';

const PWA_AREAS: [string, string][] = [
    [
        'manifest.webmanifest',
        'Name, icons, colours and standalone display for the installed application, served from the portal shell.',
    ],
    [
        'Service worker',
        'Registered in secure contexts. Same-origin page requests are fetched live; a failed visit falls back to a'
        + ' static offline page.',
    ],
    [
        'Icon set',
        '192, 512 and maskable PNG icons plus the Apple touch icon, shipped with the build.',
    ],
    [
        'Install control',
        'In the portal rail, with a plain explanation when the browser cannot offer a prompt.',
    ],
];

const NOT_SETTLED = [
    'A store-published native build is a separate procurement decision and is not implied here.',
    'Push delivery needs a push service; the bundled outbox records email deliveries only.',
    'Offline mode answers with the connection notice. Previously opened material is not cached for reuse.',
];

export function InstallableAppCard() {
    return (
        <RegistryPanel
            title="Progressive web app"
            subtitle="The decided mobile strategy for the platform"
            actions={
                <>
                    <Badge tone="emerald">Installable</Badge>
                    <Badge tone="sky">Offline notice</Badge>
                </>
            }
        >
            <div className="grid grid-cols-1 gap-3 lg:grid-cols-2">
                {PWA_AREAS.map(([title, body]) => (
                    <div
                        className="rounded-xl border border-ink-100 p-3.5"
                        key={title}
                    >
                        <p className="text-[13px] font-semibold text-ink-800">{title}</p>
                        <p className="mt-1 text-[12.5px] leading-relaxed text-ink-500">{body}</p>
                    </div>
                ))}
            </div>
            <div className="mt-4 rounded-xl border border-amber-200 bg-amber-50/70 p-3.5">
                <p className="text-[13px] font-semibold text-amber-900">What the PWA route does not settle</p>
                <ul className="mt-1.5 space-y-1 text-[12.5px] leading-relaxed text-amber-900">
                    {NOT_SETTLED.map((line) => (
                        <li key={line}>{line}</li>
                    ))}
                </ul>
            </div>
        </RegistryPanel>
    );
}
