import { useEffect, useState } from 'react';
import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';

function nextCode(course: string) {
    const suffix = crypto.randomUUID().slice(0, 6).toUpperCase();
    return `${course}-${suffix}`;
}

interface VerificationProps {
    course: string;
    code: string | null;
    persisted?: boolean;
    rotate?: () => void;
    busy?: boolean;
}

function subtitleFor(persisted: boolean, code: string | null): string {
    if (!persisted) {
        return 'Attendance sample · mark learners in the register';
    }

    return code === null ? 'Not issued for this class yet' : 'Stored with this class';
}

function explanationFor(persisted: boolean, code: string | null): string {
    if (!persisted) {
        return 'This sample code refreshes every 60 seconds. The QR icon is illustrative. Refreshing the code does not change the register.';
    }

    if (code === null) {
        return 'This class has no code yet. Issuing one lets learners check in with it; it does not change the register. The QR icon is illustrative.';
    }

    return 'Refreshing allocates a new code for this class; it does not change the register. The QR icon is illustrative.';
}

export function SessionVerification({
    course,
    code,
    persisted = false,
    rotate,
    busy = false,
}: VerificationProps) {
    const [demoCode, setDemoCode] = useState(code);

    useEffect(() => {
        if (persisted) {
            return;
        }

        const interval = window.setInterval(() => setDemoCode(nextCode(course)), 60_000);
        return () => window.clearInterval(interval);
    }, [course, persisted]);

    const shown = persisted ? code : demoCode;
    const refresh = persisted ? rotate : () => setDemoCode(nextCode(course));

    return (
        <Card
            title="Manual session code"
            subtitle={subtitleFor(persisted, shown)}
        >
            <div className="mb-3 flex items-center gap-4">
                <span className="rounded-xl bg-ink-900 p-4 text-white">
                    <Icon name="qr" className="size-10" />
                </span>
                <div>
                    {shown === null ? (
                        <p className="text-sm font-medium">No session code issued yet</p>
                    ) : (
                        <p className="text-sm font-medium">
                            Session code <output>{shown}</output>
                        </p>
                    )}
                    <p className="my-2 text-sm text-ink-500">{explanationFor(persisted, shown)}</p>
                </div>
            </div>
            <Action size="sm" disabled={busy || !refresh} onClick={() => refresh?.()}>
                {shown === null ? 'Issue code' : 'Refresh code'}
            </Action>
        </Card>
    );
}