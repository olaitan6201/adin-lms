export type AuthenticatorSetup = {
    secret: string;
    key: string;
    uri: string;
    account: string;
    issuer: string;
};

export function AuthenticatorSetupPanel({ setup }: { setup: AuthenticatorSetup }) {
    return (
        <section
            className="grid gap-3 rounded-lg border border-ink-200 bg-ink-100 p-4"
            aria-labelledby="setup-heading"
        >
            <h2 id="setup-heading" className="text-sm font-semibold text-ink-900">
                Add an authenticator app
            </h2>
            <p className="text-sm leading-relaxed text-ink-600">
                Enter this setup key manually, or use the setup link below if your authenticator app accepts it.
            </p>
            <div className="grid gap-1">
                <p className="text-xs font-semibold uppercase tracking-wide text-ink-500">Setup key</p>
                <code className="break-all font-mono text-lg font-semibold tracking-[0.08em] text-ink-900">
                    {setup.key}
                </code>
            </div>
            <div className="grid gap-1">
                <p className="text-xs font-semibold uppercase tracking-wide text-ink-500">Setup link</p>
                <code className="break-all font-mono text-xs leading-relaxed text-ink-700">{setup.uri}</code>
            </div>
            <p className="text-xs leading-relaxed text-ink-500">
                Account: {setup.issuer} ({setup.account}). This setup key expires in 15 minutes; if it expires, reload
                this page to get a new one.
            </p>
        </section>
    );
}
