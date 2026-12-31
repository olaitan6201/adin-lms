<?php

namespace App\Enums;

enum AuthenticationOutcome: string
{
    case PasswordFailed = 'password.failed';
    case PasswordAccepted = 'password.accepted';
    case InstitutionAccepted = 'oidc.accepted';
    case PortalRedirect = 'auth.sso_redirect';
    case PortalDenied = 'oidc.denied';
    case PortalUnavailable = 'oidc.unavailable';
    case PortalRevoked = 'oidc.revoked';
    case AuthenticatorIssued = 'mfa.issued';
    case AuthenticatorEnrolled = 'mfa.enrolled';
    case ChallengeAccepted = 'mfa.accepted';
    case ChallengeFailed = 'mfa.failed';
    case EmailCodeIssued = 'mfa.email_issued';
    case EmailCodeEnrolled = 'mfa.email_enrolled';
    case EmailCodeAccepted = 'mfa.email_accepted';
    case EmailCodeFailed = 'mfa.email_failed';
    case BackupCodesIssued = 'mfa.backup_issued';
    case BackupCodesAcknowledged = 'mfa.backup_acknowledged';
    case BackupCodesRegenerated = 'mfa.backup_regenerated';
    case BackupCodeAccepted = 'mfa.backup_used';
    case BackupCodeRejected = 'mfa.backup_failed';
    case SessionExpired = 'session.expired';
    case SessionRevoked = 'session.revoked';
    case SignedOut = 'session.logout';
}
