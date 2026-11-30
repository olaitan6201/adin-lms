import { Head } from '@inertiajs/react';
import PrivacyAction, { type OperationChoice } from '@/components/operations/privacy/PrivacyAction';
import PrivacyCaseRegister, { type CasePage } from '@/components/operations/privacy/PrivacyCaseRegister';
import type { PrivacyRoutes } from '@/components/operations/privacy/privacyOperation';
import { DeskHeading } from '@/components/academics/DeskHeading';

export default function PrivacyDesk({ csrf, operations, cases, routes }: {
    csrf: string;
    operations: OperationChoice[];
    cases: CasePage;
    routes: PrivacyRoutes;
}) {
    return (
        <main className="w-full min-w-0 space-y-5 wrap-anywhere">
            <Head title="Privacy cases" />
            <DeskHeading area="Institution operations" title="Privacy cases">
                Open a case, review its decisions and record the outcome.
            </DeskHeading>
            <div className="grid items-start gap-5 xl:grid-cols-[3fr_2fr]">
                <PrivacyCaseRegister
                    cases={cases}
                    routes={routes}
                />
                <div className="min-w-0 space-y-5">
                    <PrivacyAction
                        mode="approve"
                        csrf={csrf}
                        operations={operations}
                        routes={routes}
                    />
                    <PrivacyAction
                        mode="execute"
                        csrf={csrf}
                        operations={operations}
                        routes={routes}
                    />
                    <PrivacyAction
                        mode="refer"
                        csrf={csrf}
                        operations={operations}
                        routes={routes}
                    />
                </div>
            </div>
        </main>
    );
}
