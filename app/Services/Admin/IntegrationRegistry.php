<?php

namespace App\Services\Admin;

use App\Enums\CoursePackageFormat;
use App\Services\Integrations\PortalRegistration;
use App\Services\Portal\PortalFeedHandshake;
use Carbon\CarbonImmutable;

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
    public function __construct(private readonly PortalFeedHandshake $handshake, private readonly PortalRegistration $portal) {}

    /** @return array<int, array<string, string>> */
    public function connections(): array
    {
        $oidc = config('integrations.oidc');
        $tools = config('integrations.tools');
        $libraries = config('integrations.libraries');
        $feed = $this->handshake->report();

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
            [
                'id' => 'portal-academic-feed',
                'name' => 'Academic portal feed',
                'kind' => 'Inbound institutional reference',
                'state' => $feed['configured'] ? 'configured' : 'not_configured',
                'detail' => $this->portalDetail($feed),
            ],
        ];
    }

    /**
     * The inbound reference, stated as this installation actually has it. A feed that cannot be opened says
     * why rather than showing a knob nobody can turn: there is no integration store to switch it on from.
     * A feed that can be opened is reported from the receipts its own runs filed, which keeps three things apart
     * that one word used to blur — the connection is configured, the portal was actually read at a recorded time,
     * and a walk carried what it read to the end.
     *
     * @param  array{configured: bool, reason: string, checked_at: CarbonImmutable|null, complete_at: CarbonImmutable|null,
     *     generation: int|null, stalled: list<string>, short: list<string>, unread: list<string>,
     *     not_applicable: list<string>, refused: int, publisher_gap: bool}  $feed
     */
    private function portalDetail(array $feed): string
    {
        if (! $feed['configured']) {
            return 'Read-only portal views fill the academic registers from the e-portal. Right now the feed '
                .'cannot be opened because '.$feed['reason'].'.';
        }

        if ($feed['checked_at'] === null) {
            return 'Read-only portal views fill the academic registers from the e-portal. The feed is readable '
                .'here, but no run has filed a receipt yet.';
        }

        return 'Read-only portal views fill the academic registers from the e-portal. Last read '
            .$feed['checked_at']->format('j M Y, H:i')
            .($feed['generation'] === null ? '' : ', at publisher generation '.$feed['generation'])
            .'; '.$this->portalStanding($feed).'.'
            .$this->portalCarried($feed);
    }

    /**
     * How far the receipts say the feed got. A row the registers declined is counted apart from a walk that came
     * up short, because one is a record the desk has to settle and the other is a read the publisher owes.
     *
     * @param  array<string, mixed>  $feed  the standing {@see PortalFeedHandshake::report()} describes
     */
    private function portalStanding(array $feed): string
    {
        $facts = [$feed['short'] !== []
            ? implode(', ', $feed['short']).' did not finish'
            : 'every view it walked finished'];

        if ($feed['stalled'] !== []) {
            $facts[] = implode(', ', $feed['stalled']).' is still filed as running';
        }

        if ($feed['unread'] !== []) {
            $facts[] = 'the feed has never been read for '.count($feed['unread']).' view(s)';
        }

        if ($feed['not_applicable'] !== []) {
            $facts[] = implode(', ', $feed['not_applicable']);
        }

        if ($feed['refused'] > 0) {
            $facts[] = $feed['refused'].' row(s) the registers declined';
        }

        if ($feed['publisher_gap']) {
            $facts[] = 'a snapshot published rows a walk could not order';
        }

        return implode('; ', $facts);
    }

    /**
     * The last walk that finished, named only when the newest read did not, so a short feed still says how far the
     * registers were carried rather than leaving the desk to guess whether anything ever completed.
     *
     * @param  array<string, mixed>  $feed  the standing {@see PortalFeedHandshake::report()} describes
     */
    private function portalCarried(array $feed): string
    {
        if ($feed['short'] === [] && $feed['stalled'] === []) {
            return '';
        }

        if ($feed['complete_at'] === null) {
            return ' No walk has ever finished.';
        }

        return ' The last walk that finished was '.$feed['complete_at']->format('j M Y, H:i').'.';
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
        if (config('student-sso.enabled') === true) {
            return $this->portal->configured();
        }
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
