<?php

namespace App\Http\Middleware;

use App\Enums\Assessment\IntegrityEvent;
use App\Models\AuditLog;
use App\Models\Examination;
use App\Models\ExaminationAttempt;
use App\Models\User;
use App\Services\Assessment\ExamIntegrity;
use App\Services\Assessment\SebConfig;
use App\Services\Identity\WorkspaceLanding;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Hold a sitting that requires Safe Exam Browser to the clients its lecturer permitted.
 *
 * The route stays inert while the sitting does not ask for SEB, so a passive paper is sat from any browser.
 * Once it does, the only way through is the request hash a SEB client builds from the URL it is asking for and
 * the Browser Exam Key the sitting lists (see {@see SebConfig::HEADER}), so a copy of the configuration file is
 * not enough: the client has to be the build the key was taken from. Nothing here inspects the browser's
 * claims about itself — a header a page could set would be a door, not a gate.
 *
 * The header is the only shape SEB's Windows client transmits, and the vendor has deprecated the classic
 * WebView that carried it, so their guidance for the modern macOS and iOS web view is the SEB JavaScript API
 * instead. A sitting restricted to those platforms needs that handshake before the gate can read a key at all;
 * no Linux client exists to walk either path from this host.
 *
 * A refused client is turned away before the route runs, which is what keeps the promise the hall makes: no
 * attempt is created and none is continued. The refusal lands on the same integrity ledger the rest of the
 * sitting writes to, and the candidate gets the explained error page rather than a bare 403.
 */
final class EnsureSebSession
{
    /** How long one refused client stays quiet in the ledger, so knocking cannot grow it without bound. */
    private const REFUSAL_WINDOW = 60;

    public function __construct(
        private readonly ExamIntegrity $integrity,
        private readonly WorkspaceLanding $landing,
    ) {}

    /**
     * Handle an incoming request.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $exam = $this->sitting($request);
        $policy = $exam?->lockdown();

        if ($policy === null || ! $policy['require_seb']) {
            return $next($request);
        }

        $actor = $request->user();
        abort_if($actor === null, 403);
        $attempt = $request->route('attempt');
        $attempt = $attempt instanceof ExaminationAttempt ? $attempt : null;
        $presented = $request->header(SebConfig::HEADER);

        if (! SebConfig::matches($request->fullUrl(), $presented, $policy['seb_keys'])) {
            $this->noteRefusal($request, $exam, $actor, $attempt, $policy['seb_keys'], $presented !== null);

            return $this->refusal($request, $exam, $actor);
        }

        $this->noteClient($exam, $actor, $attempt);

        return $next($request);
    }

    /** The sitting this route belongs to, whether it was addressed by attempt or by examination. */
    private function sitting(Request $request): ?Examination
    {
        $attempt = $request->route('attempt');

        if ($attempt instanceof ExaminationAttempt) {
            return $attempt->exam;
        }

        $exam = $request->route('exam');

        return $exam instanceof Examination ? $exam : null;
    }

    /**
     * Note that this attempt is being sat inside SEB — once per attempt, because the invigilator asks which
     * papers ran inside the browser, not how many requests each of them made.
     */
    private function noteClient(Examination $exam, User $actor, ?ExaminationAttempt $attempt): void
    {
        if ($attempt === null || AuditLog::where('attempt_id', $attempt->id)->where('action', IntegrityEvent::SebClient->value)->exists()) {
            return;
        }

        $this->integrity->event(IntegrityEvent::SebClient, $actor, $exam, $attempt->id);
    }

    /**
     * Note the client that was turned away, coalesced per candidate and sitting within the window.
     *
     * The hash itself is never stored: it is the thing that keeps the key secret, and the ledger has readers.
     * What is stored is the door it knocked on, whether a header arrived at all, and how many builds the
     * sitting permits — enough to tell a misconfigured sitting from a candidate outside the browser.
     *
     * @param  list<string>  $keys
     */
    private function noteRefusal(
        Request $request,
        Examination $exam,
        User $actor,
        ?ExaminationAttempt $attempt,
        array $keys,
        bool $presented,
    ): void {
        $recent = AuditLog::where('subject_key', AuditLog::subject($exam))->where('actor_id', $actor->id)
            ->where('action', IntegrityEvent::SebRefused->value)
            ->where('occurred_at', '>', now()->subSeconds(self::REFUSAL_WINDOW));

        if ($recent->exists()) {
            return;
        }

        $this->integrity->event(IntegrityEvent::SebRefused, $actor, $exam, $attempt?->id, [
            'door' => (string) $request->route()->getName(),
            'presented' => $presented,
            'permitted' => count($keys),
        ]);
    }

    /**
     * The existing access-error surface, worded for this gate.
     *
     * SEB locks the browser it runs in and nothing more, so the page says that instead of implying a proctor:
     * no other device, no second monitor, no person, no identity.
     */
    private function refusal(Request $request, Examination $exam, User $actor): Response
    {
        $reason = 'This paper runs inside Safe Exam Browser, and this request did not come from a browser build '
            .'the sitting permits. Open the paper from the SEB configuration offered on your exam hall instead of '
            .'an ordinary browser window. Safe Exam Browser locks the browser it runs in: it does not see another '
            .'device or a second monitor, it does not verify who you are, and it does not replace an invigilator.';

        if ($request->expectsJson() && ! $request->headers->has('X-Inertia')) {
            return response()->json(['message' => $reason], 403);
        }

        $response = Inertia::render('Errors/AccessError', [
            'status' => 403,
            'returnTo' => route($this->landing->routeName($actor), absolute: false),
            'reason' => $reason,
            'helpUrl' => SebConfig::HELP_URL,
            'configUrl' => route('assessment.seb.config', $exam, absolute: false),
        ])->toResponse($request);
        $response->setStatusCode(403);
        $response->headers->set('Cache-Control', 'private, no-store');

        return $response;
    }
}
