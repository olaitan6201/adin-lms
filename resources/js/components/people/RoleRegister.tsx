import { Badge } from '@/components/ui/data-display/Badge';
import { RegistryTable } from '@/components/academics/RegistryPanel';
import { roleLabel, scopeLabel } from './labels';
import type { RoleRegisterRow } from './types';

const columns = ['Role', 'Users', 'Scope', 'Modules', 'MFA'];

function MfaStanding({ required }: { required: boolean }) {
    return required
        ? <Badge tone="emerald">Required</Badge>
        : <Badge tone="slate">Not required</Badge>;
}

function RegisterRow({ role }: { role: RoleRegisterRow }) {
    return (
        <tr>
            <td>
                <strong>{roleLabel(role.code)}</strong>
            </td>
            <td className="tnum">{role.users.toLocaleString()}</td>
            <td>
                <span className="text-[13px] text-ink-600">{scopeLabel(role.scope)}</span>
            </td>
            <td>
                <span className="text-[13px] text-ink-600">{role.modules}</span>
            </td>
            <td>
                <MfaStanding required={role.mfa} />
            </td>
        </tr>
    );
}

function RegisterCard({ role }: { role: RoleRegisterRow }) {
    return (
        <li className="rounded-md border border-ink-100 p-4">
            <h3 className="font-semibold">{roleLabel(role.code)}</h3>
            <dl className="mt-2 space-y-2 text-sm">
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Holders</dt>
                    <dd className="tnum">{role.users.toLocaleString()}</dd>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">Scope</dt>
                    <dd>{scopeLabel(role.scope)}</dd>
                </div>
                <div className="flex items-start justify-between gap-3">
                    <dt className="shrink-0 text-ink-500">Modules</dt>
                    <dd className="wrap-anywhere text-right">{role.modules}</dd>
                </div>
                <div className="flex items-center justify-between gap-3">
                    <dt className="text-ink-500">MFA</dt>
                    <dd>
                        <MfaStanding required={role.mfa} />
                    </dd>
                </div>
            </dl>
        </li>
    );
}

export function RoleRegister({ roles }: { roles: RoleRegisterRow[] }) {
    return (
        <>
            <div className="hidden sm:block">
                <RegistryTable title="Role register" columns={columns}>
                    {roles.map((role) => (
                        <RegisterRow key={role.code} role={role} />
                    ))}
                </RegistryTable>
            </div>
            <ul className="space-y-3 sm:hidden">
                {roles.map((role) => (
                    <RegisterCard key={role.code} role={role} />
                ))}
            </ul>
        </>
    );
}
