import { useState } from 'react';
import { Button } from '@/components/ui/button';
import { Icon } from '@/components/icons/Icon';

export type AuthenticatorSetup = {
    secret: string;
    key: string;
    uri: string;
    qr_data_uri: string;
    account: string;
    issuer: string;
};

export function AuthenticatorSetupPanel({ setup }: { setup: AuthenticatorSetup }) {
    const [copyStatus, setCopyStatus] = useState<'idle' | 'copied' | 'failed'>('idle');
    let copyMessage = '';

    if (copyStatus === 'copied') {
        copyMessage = 'Setup key copied.';
    }

    if (copyStatus === 'failed') {
        copyMessage = 'Could not copy automatically. Select the key and copy it.';
    }

    async function copySetupKey() {
        try {
            await navigator.clipboard.writeText(setup.secret);
            setCopyStatus('copied');
        } catch {
            setCopyStatus('failed');
        }
    }

    return (
        <section
            className="grid gap-4 rounded-lg border border-ink-200 bg-ink-100 p-4"
            aria-labelledby="setup-heading"
        >
            <div className="grid gap-1">
                <h2 id="setup-heading" className="text-sm font-semibold text-ink-900">
                    Add an authenticator app
                </h2>
                <p className="text-sm leading-relaxed text-ink-600">
                    Open your authenticator app, scan this QR code, then enter the six-digit code it shows.
                </p>
            </div>
            <div className="w-full max-w-[298px] justify-self-center rounded-xl border border-ink-200 bg-white p-2 shadow-sm">
                <img
                    src={setup.qr_data_uri}
                    alt={`QR code to add ${setup.account} to an authenticator app`}
                    width={280}
                    height={280}
                    className="block h-auto w-full"
                />
            </div>
            <div className="grid gap-2 rounded-lg border border-ink-200 bg-white p-4">
                <p className="text-xs font-semibold uppercase tracking-wide text-ink-500">
                    Can’t scan the code?
                </p>
                <p className="text-sm leading-relaxed text-ink-600">
                    Add the account manually using this setup key.
                </p>
                <div className="flex flex-wrap items-center gap-2">
                    <code className="min-w-0 font-mono text-base font-semibold tracking-[0.08em] text-ink-900">
                        {setup.key}
                    </code>
                    <Button
                        type="button"
                        variant="outline"
                        className="min-h-11"
                        onClick={copySetupKey}
                    >
                        <Icon name="copy" className="size-4" aria-hidden="true" />
                        {copyStatus === 'copied' ? 'Copied' : 'Copy key'}
                    </Button>
                </div>
                <p role="status" aria-live="polite" className="min-h-4 text-xs text-ink-600">
                    {copyMessage}
                </p>
            </div>
            <p className="text-xs leading-relaxed text-ink-500">
                Account: {setup.issuer} ({setup.account}). This setup key expires in 15 minutes; if it expires, reload
                this page to get a new one.
            </p>
        </section>
    );
}
