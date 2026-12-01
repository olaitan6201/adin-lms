import type { AccountSummary } from './types';

const palette = [
    'bg-brand-100 text-brand-800',
    'bg-sky-100 text-sky-800',
    'bg-amber-100 text-amber-800',
    'bg-rose-100 text-rose-800',
    'bg-ink-200 text-ink-700',
];

function initials(name: string): string {
    return name
        .split(' ')
        .filter(Boolean)
        .slice(0, 2)
        .map((part) => part.charAt(0).toUpperCase())
        .join('');
}

export function InitialsAvatar({ name, large = false }: {
    name: string;
    large?: boolean;
}) {
    const tone = palette[name.length % palette.length];
    const size = large ? 'h-11 w-11 text-sm' : 'h-7 w-7 text-[10px]';

    return (
        <span
            aria-hidden="true"
            className={`inline-flex shrink-0 items-center justify-center rounded-full font-semibold ${size} ${tone}`}
        >
            {initials(name)}
        </span>
    );
}

export function PersonAvatar({ account, large = false }: {
    account: AccountSummary;
    large?: boolean;
}) {
    return <InitialsAvatar name={account.full_name} large={large} />;
}
