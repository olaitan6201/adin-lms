type TextFieldProps = {
    name: string;
    label: string;
    value?: string | number | null;
    type?: string;
    required?: boolean;
    hint?: string;
};

export function DeskText({ name, label, value, type = 'text', required = false, hint }: TextFieldProps) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            <input
                className="input block w-full"
                type={type}
                name={name}
                defaultValue={value ?? ''}
                required={required}
                aria-describedby={hint ? `${name}-hint` : undefined}
            />
            {hint && (
                <span id={`${name}-hint`} className="text-xs text-ink-500">
                    {hint}
                </span>
            )}
        </label>
    );
}

export function DeskArea({ name, label, value, hint }: Omit<TextFieldProps, 'type' | 'required'>) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            <textarea
                className="input block w-full"
                rows={3}
                name={name}
                defaultValue={value ?? ''}
                aria-describedby={hint ? `${name}-hint` : undefined}
            />
            {hint && (
                <span id={`${name}-hint`} className="text-xs text-ink-500">
                    {hint}
                </span>
            )}
        </label>
    );
}

export function DeskFile({ name, label, hint }: Omit<TextFieldProps, 'type' | 'value' | 'required'>) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            <input
                className="input block w-full"
                type="file"
                name={name}
                aria-describedby={`${name}-hint`}
            />
            <span id={`${name}-hint`} className="text-xs text-ink-500">
                {hint}
            </span>
        </label>
    );
}

export function DeskSelect({
    name,
    label,
    value,
    options,
}: {
    name: string;
    label: string;
    value?: string | null;
    options: { value: string; label: string }[];
}) {
    return (
        <label className="block">
            <span className="label">{label}</span>
            <select className="select block w-full" name={name} defaultValue={value ?? options[0]?.value}>
                {options.map((option) => (
                    <option key={option.value} value={option.value}>
                        {option.label}
                    </option>
                ))}
            </select>
        </label>
    );
}
