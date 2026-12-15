import { Button } from '@/components/ui/button';
import { Head, Link } from '@inertiajs/react';
import { FileQuestionMark, ShieldAlert } from 'lucide-react';
import { RecordHeading } from '@/components/shared/records/WorkspaceRecord';

type AccessErrorProps = {
    status: 403 | 404;
    returnTo: string;
    /** Why this particular request was refused, in the sender's own words, when it has a reason to give. */
    reason?: string;
    /** The client this refusal asks for, and the settings file it needs: only a gate that names both uses them. */
    helpUrl?: string;
    configUrl?: string;
};

const explanations = {
    403: {
        title: 'This action is restricted',
        detail: 'Your account does not have access to this action. Return to the portal to see the work available to you.',
    },
    404: {
        title: 'This page is unavailable',
        detail: 'The link may be out of date, or the activity may not be available in your current courses.',
    },
} as const;

export default function AccessError({ status, returnTo, reason, helpUrl, configUrl }: AccessErrorProps) {
    const message = explanations[status];
    const Icon = status === 403 ? ShieldAlert : FileQuestionMark;

    /** The sender's reason reads as the account of this refusal; without one, the status stands on its own. */
    const detail = reason ?? message.detail;

    return (
        <main className="card card-pad mx-auto grid w-full max-w-2xl justify-items-start gap-5 wrap-anywhere">
            <Head title={message.title} />
            <span className="rounded-lg bg-amber-50 p-3 text-amber-800">
                <Icon aria-hidden="true" size={24} />
            </span>
            <RecordHeading
                area={`Learning portal · ${status}`}
                title={message.title}
                description={detail}
            />
            {(configUrl || helpUrl) && (
                <div className="flex flex-wrap gap-2">
                    {configUrl && (
                        <a
                            className="btn btn-primary btn-sm"
                            href={configUrl}
                            download
                        >
                            Download the SEB configuration
                        </a>
                    )}
                    {helpUrl && (
                        <a
                            className="btn btn-outline btn-sm"
                            href={helpUrl}
                            target="_blank"
                            rel="opener noreferrer"
                        >
                            Install Safe Exam Browser
                        </a>
                    )}
                </div>
            )}
            <Button asChild>
                <Link href={returnTo}>Return to the portal</Link>
            </Button>
        </main>
    );
}
