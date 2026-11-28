import { cn } from 'cn';
import type { ReferenceOption } from './referenceOptions';

type Props = {
    id: string;
    label: string;
    options: ReferenceOption[];
    active: number;
    onChoose: (option: ReferenceOption) => void;
    onHover: (index: number) => void;
};

export function ReferenceOptionList({ id, label, options, active, onChoose, onHover }: Props) {
    return (
        <ul
            id={id}
            role="listbox"
            aria-label={`${label} options`}
            className="max-h-64 w-full overflow-y-auto rounded-lg border border-ink-200 bg-white py-1 text-sm shadow-lg"
        >
            {options.map((option, index) => (
                <li
                    key={option.value}
                    id={`${id}-option-${index}`}
                    role="option"
                    aria-selected={index === active}
                    className={cn(
                        'min-h-11 cursor-pointer px-3 py-2 text-ink-800',
                        index === active ? 'bg-brand-50 text-brand-900' : 'hover:bg-ink-50',
                    )}
                    onMouseDown={(event) => event.preventDefault()}
                    onClick={() => onChoose(option)}
                    onMouseEnter={() => onHover(index)}
                >
                    <span className="block break-words font-medium">{option.label}</span>
                    {option.description && (
                        <span className="block break-words text-xs text-ink-500">{option.description}</span>
                    )}
                </li>
            ))}
        </ul>
    );
}