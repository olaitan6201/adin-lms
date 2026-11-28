import { Form, Head, Link } from '@inertiajs/react';
import { Button } from '@/components/ui/button';
import { DeskHeading } from '@/components/academics/DeskHeading';
import { RegistryPanel } from '@/components/academics/RegistryPanel';
import { GrantAccess } from '@/components/people/GrantAccess';
import { permissionLabel, roleLabel } from '@/components/people/labels';
import type { ReferenceKind } from '@/components/forms/referenceOptions';

type Grant = {
    id: string;
    revoke_href: string;
    role: string;
    scope: string;
    permissions: string[];
};
type Props = {
    account: {
        id: string;
        full_name: string;
        email: string;
    };
    editable: boolean;
    roles: {
        code: string;
        scope: string;
    }[];
    grants: Grant[];
    directory_href: string;
    grants_href: string;
    reference_hrefs: Record<ReferenceKind, string> | null;
};

export default function Access({
    account,
    editable,
    grants,
    roles,
    directory_href,
    grants_href,
    reference_hrefs,
}: Props) {
    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="Account permissions" />
            <Link
                href={directory_href}
                className="inline-flex min-h-6 items-center text-primary underline underline-offset-4"
            >
                Account directory
            </Link>
            <DeskHeading area="Identity and authority" title={`${account.full_name}: roles and permissions`}>
                {account.email}
            </DeskHeading>
            <div className="grid items-start gap-5 xl:grid-cols-[2fr_1fr]">
                <RegistryPanel title="Assigned permissions" subtitle="Current roles and their scope">
                    {!editable && (
                        <p className="text-sm text-ink-600">
                            You can view this account&apos;s roles and permissions but cannot change them.
                        </p>
                    )}
                    {!grants.length && <p>No roles assigned.</p>}
                    <ul className="divide-y">
                        {grants.map((grant) => (
                            <li key={grant.id} className="py-3">
                                <strong>{roleLabel(grant.role)}</strong>{' '}
                                <span className="badge bg-ink-50 text-ink-700">{grant.scope}</span>
                                <p className="my-2 text-sm text-ink-600">
                                    {grant.permissions.map(permissionLabel).join(', ')}
                                </p>
                                {editable && (
                                    <Form action={grant.revoke_href} method="delete">
                                        {({ processing }) => (
                                            <Button
                                                className="h-auto min-h-9 max-w-full whitespace-normal break-words"
                                                variant="destructive"
                                                disabled={processing}
                                            >
                                                Revoke {roleLabel(grant.role)} for {grant.scope}
                                            </Button>
                                        )}
                                    </Form>
                                )}
                            </li>
                        ))}
                    </ul>
                </RegistryPanel>
                {editable && <GrantAccess path={grants_href} referenceHrefs={reference_hrefs} roles={roles} />}
            </div>
        </main>
    );
}