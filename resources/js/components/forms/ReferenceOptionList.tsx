import { cn } from 'cn';
import { Icon } from '@/components/icons/Icon';
import type { ReferenceOption } from './referenceOptions';

type Props = {
    id: string;
    label: string;
    options: ReferenceOption[];
    active: number;
    /** Chosen values make this a multi-select list: rows report their own selection, not the cursor. */
    selected?: string[];
    onChoose: (option: ReferenceOption) => void;
    onHover: (index: number) => void;
};

export function ReferenceOptionList({ id, label, options, active, selected, onChoose, onHover }: Props) {
    const multiple = selected !== undefined;

    return (
        <ul
            id={id}
            role="listbox"
            aria-label={`${label} options`}
            aria-multiselectable={multiple ? true : undefined}
            className="max-h-64 w-full overflow-y-auto rounded-lg border border-ink-200 bg-white py-1 text-sm shadow-lg"
        >
            {options.map((option, index) => {
                const chosen = multiple ? (selected ?? []).includes(option.value) : index === active;

                return (
                    <li
                        key={option.value}
                        id={`${id}-option-${index}`}
                        role="option"
                        aria-selected={chosen}
                        className={cn(
                            'min-h-11 cursor-pointer px-3 py-2 text-ink-800',
                            index === active ? 'bg-brand-50 text-brand-900' : 'hover:bg-ink-50',
                        )}
                        onMouseDown={(event) => event.preventDefault()}
                        onClick={() => onChoose(option)}
                        onMouseEnter={() => onHover(index)}
                    >
                        <span className="flex items-center gap-2">
                            {multiple && (
                                <Icon
                                    name="check"
                                    className={cn('size-4 shrink-0', chosen ? 'text-brand-700' : 'text-transparent')}
                                />
                            )}
                            <span className="min-w-0">
                                <span className="block break-words font-medium">{option.label}</span>
                                {option.description && (
                                    <span className="block break-words text-xs text-ink-500">{option.description}</span>
                                )}
                            </span>
                        </span>
                    </li>
                );
            })}
        </ul>
    );
}
