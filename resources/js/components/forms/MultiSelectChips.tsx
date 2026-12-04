import { Icon } from '@/components/icons/Icon';
import type { ReferenceOption } from './referenceOptions';

type Props = {
    label: string;
    selected: ReferenceOption[];
    drop: (value: string) => void;
};

/** The chosen records, each a chip that removes itself. */
export function MultiSelectChips({ label, selected, drop }: Props) {
    return (
        <ul
            className="flex flex-wrap gap-2"
            aria-label={`${label} chosen`}
            hidden={selected.length === 0}
        >
            {selected.map((option) => (
                <li
                    key={option.value}
                    className="flex items-center gap-1 rounded-full bg-ink-100 py-1 pr-1 pl-3 text-[13px] text-ink-800"
                >
                    <span className="break-words">{option.label}</span>
                    <button
                        className="btn btn-ghost btn-sm size-7 shrink-0 p-0"
                        type="button"
                        aria-label={`Remove ${option.label}`}
                        onClick={() => drop(option.value)}
                    >
                        <Icon name="close" className="size-3.5" />
                    </button>
                </li>
            ))}
        </ul>
    );
}
