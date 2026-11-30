type SwitchProps = {
    name: string;
    label: string;
    description: string;
    checked: boolean;
    change: (checked: boolean) => void;
};

export function PreferenceSwitch({ name, label, description, checked, change }: SwitchProps) {
    return (
        <label className="flex items-start justify-between gap-6 py-3">
            <span>
                <span className="block text-[13.5px] font-medium text-ink-800">{label}</span>
                <span className="mt-0.5 block text-xs leading-relaxed text-ink-500">{description}</span>
            </span>
            <span className="relative inline-flex shrink-0 items-center">
                <input
                    type="checkbox"
                    name={name}
                    className="peer sr-only"
                    checked={checked}
                    onChange={(event) => change(event.target.checked)}
                />
                <span
                    aria-hidden="true"
                    className="h-5 w-9 rounded-full bg-ink-200 transition-colors peer-checked:bg-brand-600 peer-focus-visible:ring-2 peer-focus-visible:ring-brand-500 peer-focus-visible:ring-offset-2"
                />
                <span
                    aria-hidden="true"
                    className="absolute left-0.5 h-4 w-4 rounded-full bg-white shadow transition-transform peer-checked:translate-x-4"
                />
            </span>
        </label>
    );
}
