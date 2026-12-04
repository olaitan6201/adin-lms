import type { ReactNode } from 'react';

/** One bordered group in a drawer form, matching the assessment portal's fieldset style. */
export function DrawerSection({ title, children }: { title: string; children: ReactNode }) {
    return (
        <fieldset className="grid min-w-0 gap-3 rounded-lg border p-4">
            <legend className="px-1 text-base font-semibold">{title}</legend>
            {children}
        </fieldset>
    );
}
