import { Action } from '@/components/ui/controls/Action';
import { Icon } from '@/components/icons/Icon';

/**
 * A desk header control the signed-in role may reach. Where it cannot reach one, the control
 * stays disabled and the reason is visible copy, not only a tooltip (WCAG 2.2 AA).
 */
export function HeaderAction({ label, icon, variant, href, reason, download = false }: {
    label: string;
    icon: string;
    variant: string;
    href: string | null;
    reason: string;
    download?: boolean;
}) {
    if (href === null) {
        return (
            <span className="flex items-center gap-2">
                <Action
                    disabled
                    icon={icon}
                    variant={variant}
                >
                    {label}
                </Action>
                <span className="text-[12px] leading-relaxed text-ink-400">{reason}</span>
            </span>
        );
    }

    if (! download) {
        return (
            <Action
                href={href}
                icon={icon}
                variant={variant}
            >
                {label}
            </Action>
        );
    }

    return (
        <a
            className={`btn ${variant === 'primary' ? 'btn-primary' : 'btn-outline'}`}
            download
            href={href}
        >
            <Icon
                className="h-4 w-4"
                name={icon}
            />
            <span>{label}</span>
        </a>
    );
}
