export type SwitchList = readonly (readonly [string, string, boolean])[];

export function Switches({ items }: { items: SwitchList }) {
    return (
        <div>
            {items.map(([label, hint, checked]) => (
                <label
                    key={label}
                    className="flex cursor-pointer items-start justify-between gap-6 border-ink-100 py-3 not-first:border-t"
                >
                    <span>
                        <strong className="block text-[13.5px] font-medium text-ink-800">{label}</strong>
                        <small className="mt-0.5 block text-xs leading-relaxed text-ink-500">{hint}</small>
                    </span>
                    <span className="relative inline-flex shrink-0 items-center">
                        <input
                            aria-label={label}
                            type="checkbox"
                            role="switch"
                            defaultChecked={checked}
                            className="peer sr-only"
                        />
                        <span
                            aria-hidden
                            className="h-5 w-9 rounded-full bg-ink-200 transition-colors peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2"
                        />
                        <span
                            aria-hidden
                            className="absolute left-0.5 size-4 rounded-full bg-white shadow-sm transition-transform peer-checked:translate-x-4"
                        />
                    </span>
                </label>
            ))}
        </div>
    );
}