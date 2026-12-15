<?php

namespace Tests\Support;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\User;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;

/**
 * A sitting under the strict examination hall: the lockdown switches as their owner sets them, the candidate
 * who accepts them, and the observations the paper reports back.
 *
 * Use inside a class that extends Tests\Feature\Assessment\AssessmentCase, which supplies the taught offering,
 * the enrolled member and the marker who owns the sitting. Every condition is reached through the real doors —
 * the lecturer's integrity post, the candidate's acknowledgement and the start — so nothing here can set a
 * policy the hall would refuse to store.
 */
trait BuildsStrictHall
{
    use BuildsCbtDesk;

    /** The sentence a start carries when its rules were never accepted. */
    protected const HALL_REFUSAL = 'Read and accept the examination rules before you start.';

    /** The sentence a start carries when a full-screen sitting was opened from a window. */
    protected const FULLSCREEN_REFUSAL = 'This paper is sat full screen. Enter full screen, then start it from there.';

    /** The body the hall's own press carries after it took the browser full screen. */
    private const ATTESTED = ['fullscreen_confirmed' => '1'];

    /** The owner's strict hall: full screen, no other tab, no copy, devtools watched, printing left alone. */
    private const LOCKDOWN = [
        'observe_visibility' => 1,
        'require_fullscreen' => 1,
        'block_tab_switching' => 1,
        'prevent_copy' => 1,
        'block_devtools' => 1,
        'prevent_print' => 0,
    ];

    /**
     * A sitting under the strict hall: full screen, no other tab, no copy, devtools watched, printing left
     * alone, and three breaches before the paper ends itself.
     *
     * @param  array<string, mixed>  $shifts  Switches moved away from that starting point.
     */
    protected function strictSitting(array $shifts = []): Examination
    {
        $bank = $this->authorQuestion()->question->bank;
        $this->as($this->marker)->post('/lecturer/cbt/examinations', $this->bankedSitting($this->examItem()->id, [$bank->id]))
            ->assertSessionHasNoErrors();
        $exam = Examination::sole();
        $this->conditions($exam, array_merge(self::LOCKDOWN, ['max_violations' => 3, 'auto_submit_on_breach' => 1], $shifts));

        return $exam;
    }

    /**
     * A paper that only notes when the page vanished — the whole policy the platform shipped before the hall,
     * and the one shape that costs a candidate nothing to sit.
     */
    protected function passiveSitting(): Examination
    {
        return $this->strictSitting([
            'require_fullscreen' => 0,
            'block_tab_switching' => 0,
            'prevent_copy' => 0,
            'block_devtools' => 0,
            'max_violations' => 0,
            'auto_submit_on_breach' => 0,
        ]);
    }

    /** @param array<string, mixed> $changes */
    protected function conditions(Examination $exam, array $changes): void
    {
        $this->as($this->marker)->post("/examinations/$exam->id/integrity", $changes)->assertRedirect();
    }

    /** The candidate the sitting is open to, as the hall sees them. */
    protected function candidate(): User
    {
        return $this->member->student->user;
    }

    /** The candidate's own accepted record of the rules on the page in front of them. */
    protected function accept(Examination $exam): void
    {
        $this->as($this->candidate())->postJson("/examinations/$exam->id/acknowledge")->assertNoContent();
    }

    /**
     * Start the paper outright, which only succeeds once its conditions were accepted.
     *
     * The attestation travels because the strict hall asks for full screen: in the browser the press that
     * carries it follows a real gesture into full screen, so the helper posts what that press posts.
     */
    protected function open(Examination $exam): ExaminationAttempt
    {
        $this->as($this->candidate())->post("/examinations/$exam->id/start", self::ATTESTED)->assertRedirect();

        return ExaminationAttempt::sole();
    }

    protected function start(Examination $exam): TestResponse
    {
        return $this->as($this->candidate())->post("/examinations/$exam->id/start", self::ATTESTED);
    }

    /** A press that never claimed full screen — the shape a windowed browser posts from. */
    protected function bareStart(Examination $exam): TestResponse
    {
        return $this->as($this->candidate())->post("/examinations/$exam->id/start");
    }

    /** One observation from the candidate's paper, under a receipt nobody else has used. */
    protected function breach(ExaminationAttempt $attempt, IntegrityEvent $event, ?string $receipt = null): TestResponse
    {
        return $this->as($this->candidate())->postJson("/attempts/$attempt->id/visibility-signal", [
            'observation_id' => $receipt ?? (string) Str::uuid(),
            'event' => $event->value,
        ]);
    }

    protected function signal(ExaminationAttempt $attempt, array $body): TestResponse
    {
        return $this->as($this->candidate())->postJson("/attempts/$attempt->id/visibility-signal", $body);
    }

    /**
     * A page's props exactly as the browser is handed them, so a leak is caught in the serialized shape.
     *
     * @return array<string, mixed>
     */
    protected function page(User $actor, string $path): array
    {
        $props = $this->as($actor)->get($path)->assertOk()->viewData('page')['props'];

        return json_decode((string) json_encode($props, JSON_THROW_ON_ERROR), JSON_THROW_ON_ERROR);
    }

    /** @return list<string> Every key the canonical policy carries, in the order it is emitted. */
    protected function policyKeys(): array
    {
        return array_keys(Examination::readLockdown([]));
    }
}
