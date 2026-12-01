import { Check, X } from 'lucide-react';
import { permissionLabel, roleLabel, scopeLabel } from './labels';
import type { RoleMatrixRow } from './types';

export function RoleMatrix({ rows, permissionCodes }: {
    rows: RoleMatrixRow[];
    permissionCodes: string[];
}) {
    return (
        <>
            <div
                className="hidden overflow-x-auto focus-visible:ring-inset focus-visible:ring-offset-0 md:block"
                tabIndex={0}
                role="region"
                aria-label="Permission matrix, role columns"
            >
                <table className="tbl min-w-full">
                    <caption className="sr-only">
                        Permission grants by role. Permitted means the role carries the permission.
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col" className="sticky left-0 z-10 bg-white text-left">
                                Permission
                            </th>
                            {rows.map((role) => (
                                <th
                                    key={role.code}
                                    scope="col"
                                    className="whitespace-normal align-bottom"
                                >
                                    <span className="block">{roleLabel(role.code)}</span>
                                    <span className="block text-xs font-normal text-ink-500">
                                        {scopeLabel(role.scope)}
                                    </span>
                                </th>
                            ))}
                        </tr>
                    </thead>
                    <tbody>
                        {permissionCodes.map((code) => (
                            <tr key={code} className="group">
                                <th
                                    scope="row"
                                    className="sticky left-0 z-10 border-t border-r border-ink-100 bg-white px-4 py-3 text-left font-normal group-hover:bg-ink-50/70"
                                >
                                    {permissionLabel(code)}{' '}
                                    <code className="text-xs text-ink-500">{code}</code>
                                </th>
                                {rows.map((role) => (
                                    <td key={role.code}>
                                        {role.permissions.includes(code) ? (
                                            <>
                                                <Check size={16} aria-hidden="true" className="text-brand-700" />
                                                <span className="sr-only">Permitted</span>
                                            </>
                                        ) : (
                                            <>
                                                <X size={14} aria-hidden="true" className="text-ink-300" />
                                                <span className="sr-only">Not permitted</span>
                                            </>
                                        )}
                                    </td>
                                ))}
                            </tr>
                        ))}
                    </tbody>
                </table>
            </div>
            <ul className="space-y-3 md:hidden">
                {rows.map((role) => (
                    <li key={role.code} className="rounded-md border border-ink-100 p-4">
                        <h3 className="font-semibold">{roleLabel(role.code)}</h3>
                        <p className="text-xs text-ink-500">{scopeLabel(role.scope)}</p>
                        {role.permissions.length > 0 ? (
                            <ul className="mt-2 list-disc pl-5 text-sm">
                                {role.permissions.map((code) => (
                                    <li key={code}>
                                        {permissionLabel(code)} <code className="text-xs text-ink-500">{code}</code>
                                    </li>
                                ))}
                            </ul>
                        ) : (
                            <p className="mt-2 text-sm">No permissions.</p>
                        )}
                    </li>
                ))}
            </ul>
        </>
    );
}