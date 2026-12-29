import { Form } from '@inertiajs/react';
import { PortalField, SubmitButton } from '@/components/forms/PortalForm';

export function BackupCodeChallengeForm() {
    return (
        <Form
            action="/security/challenge/backup-code"
            method="post"
            resetOnError={['backup_code']}
            className="grid gap-4"
        >
            {({ errors, processing }) => (
                <>
                    <PortalField
                        label="Backup code"
                        name="backup_code"
                        type="text"
                        autoComplete="off"
                        autoCapitalize="characters"
                        spellCheck={false}
                        maxLength={16}
                        required
                        aria-describedby="backup-code-help"
                        error={errors.backup_code}
                    />
                    <p id="backup-code-help" className="-mt-3 text-xs leading-relaxed text-ink-500">
                        Enter one unused backup code, including hyphens if present.
                    </p>
                    <SubmitButton processing={processing}>
                        {processing ? 'Verifying…' : 'Verify backup code'}
                    </SubmitButton>
                </>
            )}
        </Form>
    );
}
