export type MfaMethod = 'authenticator' | 'email';

export type ChallengeStage = 'choose' | 'setup' | 'challenge';

export function pageCopy(
    stage: ChallengeStage,
    method: MfaMethod | null,
    showBackupCode: boolean,
): { title: string; introduction: string } {
    if (stage === 'choose' || method === null) {
        return {
            title: 'Choose how you sign in',
            introduction: 'Pick one verification method for this account. You will use it every time you sign in.',
        };
    }

    if (showBackupCode) {
        return {
            title: 'Use a backup code',
            introduction: 'Enter one of the single-use backup codes you saved to recover access.',
        };
    }

    if (method === 'email' && stage === 'setup') {
        return {
            title: 'Set up email codes',
            introduction:
                'Enter the six-digit code we emailed to your account to finish setting up email codes, whether this is your first enrollment or you are re-enrolling after recovering access with a backup code.',
        };
    }

    if (method === 'email') {
        return {
            title: 'Verify your sign-in',
            introduction: 'Enter the six-digit code we emailed to your account to finish signing in.',
        };
    }

    if (stage === 'setup') {
        return {
            title: 'Set up your authenticator',
            introduction:
                'Add this account to an authenticator app, then enter the six-digit code it shows to finish securing your sign-in.',
        };
    }

    return {
        title: 'Verify your sign-in',
        introduction: 'Open your authenticator app to finish signing in.',
    };
}

export function backupToggleLabel(method: MfaMethod, useBackupCode: boolean): string {
    if (useBackupCode) {
        return method === 'email' ? 'Use an email code instead' : 'Use an authenticator code instead';
    }

    return 'Use a backup code instead';
}

export function recoveryHelp(method: MfaMethod): string {
    if (method === 'email') {
        return 'If you no longer have access to your email or backup codes, contact ICT for an assisted reset.';
    }

    return 'If you no longer have access to your authenticator or backup codes, contact ICT for an assisted reset.';
}
