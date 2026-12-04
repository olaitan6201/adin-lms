import { Icon } from '@/components/icons/Icon';
import { Action } from '@/components/ui/controls/Action';
import { Card } from '@/components/ui/layout/Card';

interface VerificationProps {
    code: string | null;
    busy: boolean;
    rotate: () => void;
}

/** The class's check-in code, issued and rotated against the real session. */
export function VerificationCard({ code, busy, rotate }: VerificationProps) {
    return (
        <Card
            title="Controlled verification"
            subtitle="Optional QR check-in for the session"
        >
            <div className="flex items-start gap-4">
                <div className="flex h-24 w-24 shrink-0 items-center justify-center rounded-xl bg-ink-900 text-white">
                    <Icon name="qr" className="h-12 w-12" />
                </div>
                <div>
                    <p className="text-[13px] font-medium text-ink-800">
                        {code === null ? 'No session code issued yet' : `Session code ${code}`}
                    </p>
                    <p className="mt-1 text-xs leading-relaxed text-ink-500">
                        A learner who enters this code while the class is running is marked present, with
                        check-in recorded as the source.
                    </p>
                    <div className="mt-3">
                        <Action
                            size="sm"
                            variant="outline"
                            disabled={busy}
                            onClick={rotate}
                        >
                            {code === null ? 'Issue code' : 'Refresh code'}
                        </Action>
                    </div>
                </div>
            </div>
        </Card>
    );
}
