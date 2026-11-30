<?php

namespace App\Services\Admin;

use App\Enums\CoursePackageFormat;

/**
 * Institution-level connection points as they are actually provisioned today:
 * every entry is read from the integrations configuration and the implemented
 * transfer services. There is no institution-level integration settings
 * store, so "configured" here means the environment document is present and
 * complete enough for the callbacks to serve. Nothing is listed as connected
 * without a real config read behind it.
 */
final class IntegrationRegistry
{
    /** @return array<int, array<string, string>> */
    public function connections(): array
    {
        $oidc = config('integrations.oidc');
        $tools = config('integrations.tools');
        $libraries = config('integrations.libraries');

        return [
            [
                'id' => 'institution-login',
                'name' => 'Institution sign-in (OIDC)',
                'kind' => 'Single sign-on',
                'state' => $this->oidcConfigured($oidc) ? 'configured' : 'not_configured',
                'detail' => 'Authorisation code with PKCE; the callback routes serve only while the registration document is complete.',
            ],
            [
                'id' => 'lti-platform',
                'name' => 'LTI 1.3 platform',
                'kind' => 'External tool launches',
                'state' => $this->ltiConfigured() ? 'configured' : 'not_configured',
                'detail' => 'Signed launch with the published key set; '.count(is_array($tools) ? $tools : []).' tool registration(s) in the environment document.',
            ],
            [
                'id' => 'content-libraries',
                'name' => 'Course content libraries',
                'kind' => 'Per-offering resource links',
                'state' => count(is_array($libraries) ? $libraries : []) > 0 ? 'configured' : 'not_configured',
                'detail' => 'Links are scoped per offering and role at launch; '.count(is_array($libraries) ? $libraries : []).' librar(y/ies) in the environment document.',
            ],
            [
                'id' => 'course-exchange',
                'name' => 'Course package exchange',
                'kind' => 'Import and export',
                'state' => 'available',
                'detail' => 'SCORM-manifest and native packages move through the portability desk with a written audit entry on every run.',
            ],
        ];
    }

    /** @return array<int, array<string, string>> */
    public function portability(): array
    {
        return array_map(fn (CoursePackageFormat $format): array => [
            'format' => $format->value,
            'manifest' => $format->manifestName(),
            'support' => 'supported',
            'validation' => $format === CoursePackageFormat::Native
                ? 'Restores into an empty draft offering; assessments are re-authorised at import.'
                : 'Export rejects forums and lesson prerequisites; import unpacks the chapter tree.',
        ], CoursePackageFormat::cases());
    }

    private function oidcConfigured(mixed $oidc): bool
    {
        if (! is_array($oidc) || $oidc === [] || ! is_string(config('integrations.oidc_secret')) || config('integrations.oidc_secret') === '') {
            return false;
        }

        foreach (['issuer', 'authorization', 'token', 'callback'] as $field) {
            if (! is_string($oidc[$field] ?? null) || $oidc[$field] === '') {
                return false;
            }
        }

        return is_string($oidc['client'] ?? null) && $oidc['client'] !== '';
    }

    private function ltiConfigured(): bool
    {
        $file = config('integrations.private_key_file');

        return is_string(config('integrations.issuer')) && config('integrations.issuer') !== ''
            && is_string(config('integrations.kid')) && config('integrations.kid') !== ''
            && is_string($file) && $file !== '' && is_readable($file);
    }
}
