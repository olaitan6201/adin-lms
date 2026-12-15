<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\PeerInfluence;
use App\Models\Assignment;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Validation\ValidationException;

/**
 * The reading and writing of one assignment's peer review plan, kept in the jsonb column the settings desk
 * already owns the way `late_policy` is kept: this class is the only place that decides what a stored plan
 * means, so a half-filled or unknown plan reads as "off" rather than as a rule nobody agreed to.
 *
 * A readable plan is the array `off` describes: `enabled`, `reviewers`, `blind`, `opens_at` and `closes_at` as
 * Carbon instants or null, `influence` as a PeerInfluence case, and `weight`.
 */
final class PeerReviewSettings
{
    public const MAX_REVIEWERS = 10;

    /**
     * A plan that was never written, and the floor every unreadable value falls back to. An assignment with no
     * peer review is off, anonymous and advisory: nothing a learner can type reaches a mark without a lecturer
     * deciding it, and a plan that cannot be parsed cannot quietly grant that reach.
     *
     * @return array<string, mixed>
     */
    public static function off(): array
    {
        return [
            'enabled' => false,
            'reviewers' => 2,
            'blind' => true,
            'opens_at' => null,
            'closes_at' => null,
            'influence' => PeerInfluence::Advisory,
            'weight' => 0,
        ];
    }

    /**
     * @param  array<string, mixed>|null  $raw
     * @return array<string, mixed>
     */
    public static function read(?array $raw, ?string $timezone = null): array
    {
        if ($raw === null || ! ($raw['enabled'] ?? false)) {
            return self::off();
        }

        $zone = $timezone ?? (string) config('app.timezone');
        $influence = PeerInfluence::tryFrom((string) ($raw['influence'] ?? '')) ?? PeerInfluence::Advisory;
        $counts = max(1, min(self::MAX_REVIEWERS, (int) ($raw['reviewers_per_submission'] ?? 2)));

        return [
            'enabled' => true,
            'reviewers' => $counts,
            'blind' => (bool) ($raw['blind'] ?? true),
            'opens_at' => self::instant($raw['opens_at'] ?? null, $zone),
            'closes_at' => self::instant($raw['closes_at'] ?? null, $zone),
            'influence' => $influence,
            'weight' => $influence === PeerInfluence::Weighted
                ? max(0, min(100, (int) ($raw['weight'] ?? 0)))
                : 0,
        ];
    }

    /**
     * The stored column, in the shape `read` accepts back. Only a live plan carries reviewers, an influence or
     * a weight: switching peer review off drops them, so an assignment cannot hold a weight nobody enabled.
     *
     * @param  array<string, mixed>  $data  validated request values
     * @return array<string, mixed>
     */
    public static function write(array $data, string $timezone): array
    {
        $enabled = (bool) ($data['peer_review_enabled'] ?? false);
        if (! $enabled) {
            return [];
        }

        $influence = PeerInfluence::tryFrom((string) ($data['peer_review_influence'] ?? '')) ?? PeerInfluence::Advisory;

        return [
            'enabled' => true,
            'reviewers_per_submission' => max(1, min(self::MAX_REVIEWERS, (int) ($data['peer_review_reviewers'] ?? 2))),
            'blind' => (bool) ($data['peer_review_blind'] ?? true),
            'opens_at' => self::stamp($data['peer_review_opens_at'] ?? null, $timezone),
            'closes_at' => self::stamp($data['peer_review_closes_at'] ?? null, $timezone),
            'influence' => $influence->value,
            'weight' => $influence === PeerInfluence::Weighted ? max(0, min(100, (int) ($data['peer_review_weight'] ?? 0))) : 0,
        ];
    }

    /**
     * Whether a reviewer may act now. An unset opening means the plan starts with the assignment itself and an
     * unset closing means it runs to the assignment's own closing instant, so each end falls back to the matching
     * edge of the window the lecturer set — never to the other one, which would report an unopened plan as shut.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function open(array $plan, CarbonImmutable $now, ?Assignment $window = null): bool
    {
        if (! $plan['enabled']) {
            return false;
        }

        $starts = $plan['opens_at'] ?? $window?->opens_at;
        $ends = $plan['closes_at'] ?? $window?->closes_at;

        if ($starts !== null && $now->lt($starts)) {
            return false;
        }

        return $ends === null || $now->lte($ends);
    }

    /**
     * Whether the reviewing time has run out, which is what makes an outstanding booking dead rather than late and
     * what lets a written comment reach its author. A plan switched off is not a closed one: it authorises nothing,
     * so a reviewer's words stay withheld until a lecturer puts a live window back around them.
     *
     * @param  array<string, mixed>  $plan
     */
    public static function closed(array $plan, ?Assignment $window = null, ?CarbonImmutable $now = null): bool
    {
        if (! $plan['enabled']) {
            return false;
        }

        $moment = $now ?? CarbonImmutable::now(config('app.timezone'));
        $ends = $plan['closes_at'] ?? $window?->closes_at;

        return $ends !== null && $moment->gt($ends);
    }

    /**
     * The plan an assignment was given, refused outright when it has none. Pairing books reviewers, which is a
     * decision about a future window and so answers to the setting alone.
     *
     * @return array<string, mixed>
     */
    public static function plan(Assignment $assignment): array
    {
        $plan = $assignment->peerReview();

        if (! $plan['enabled']) {
            throw ValidationException::withMessages([
                'peer_review_enabled' => 'Peer review is not enabled for this assignment.',
            ]);
        }

        return $plan;
    }

    /**
     * The refusal every review write consults, stated in the terms the lecturer set. Booking, submitting and
     * declining answer to one window, so a screen cannot be talked into accepting work the plan excludes.
     *
     * @return array<string, mixed>
     */
    public static function gate(Assignment $assignment, ?CarbonImmutable $now = null): array
    {
        $plan = self::plan($assignment);

        if (! self::open($plan, $now ?? CarbonImmutable::now(config('app.timezone')), $assignment)) {
            throw ValidationException::withMessages([
                'peer_review_opens_at' => 'The review window for this assignment is closed.',
            ]);
        }

        return $plan;
    }

    /**
     * The plan as a screen reads it: enum values rather than objects, instants with an offset so the browser can
     * shift them into the editor's own clock, and the one derived answer the desk is allowed to state — whether
     * reviewers may act at this instant.
     *
     * @param  array<string, mixed>  $plan
     * @return array<string, mixed>
     */
    public static function wire(array $plan, ?Assignment $window = null, ?CarbonImmutable $now = null): array
    {
        $moment = $now ?? CarbonImmutable::now(config('app.timezone'));

        return [
            'enabled' => $plan['enabled'],
            'reviewers' => $plan['reviewers'],
            'blind' => $plan['blind'],
            'influence' => $plan['influence']->value,
            'influenceLabel' => $plan['influence']->label(),
            'weight' => $plan['weight'],
            'opens_at' => self::iso($plan['opens_at']),
            'closes_at' => self::iso($plan['closes_at']),
            'open' => self::open($plan, $moment, $window),
            'closed' => self::closed($plan, $window, $moment),
        ];
    }

    private static function iso(?CarbonImmutable $moment): ?string
    {
        return $moment?->timezone((string) config('app.timezone'))->toIso8601String();
    }

    private static function stamp(mixed $value, string $timezone): ?string
    {
        $instant = self::instant($value, $timezone);

        return $instant?->format('Y-m-d H:i:s');
    }

    private static function instant(mixed $value, ?string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || trim($value) === '') {
            return null;
        }

        try {
            return CarbonImmutable::parse($value, $timezone ?? (string) config('app.timezone'));
        } catch (InvalidFormatException) {
            return null;
        }
    }
}
