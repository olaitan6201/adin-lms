<?php

namespace App\Services\Student;

use App\Models\User;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

/**
 * The learner's communication screen: the course forums open to them, the study groups they are entered on
 * and the private messages sent to or by them. Course scope and codes come from the same
 * StudentOverviewCourses build the course register uses, so the panes cannot disagree with it.
 */
final class StudentCommunication
{
    public function __construct(
        private readonly StudentOverviewCourses $courses,
        private readonly StudentCommunicationSpaces $spaces,
        private readonly StudentCommunicationMessages $messages,
    ) {}

    /** @return array<string, mixed> The props, in the order resources/js/types/student/communication.ts declares. */
    public function build(User $user): array
    {
        $scope = $this->courses->build($user);
        $panes = $this->spaces->build($user, $scope);
        $conversations = $this->messages->build($user, $scope);

        return [
            'description' => $this->description($panes['forums'], $panes['groups'], $conversations),
            'forums' => $panes['forums'],
            'groups' => $panes['groups'],
            'conversations' => $conversations,
            'settingsHref' => $this->settingsHref($user),
            'note' => $this->note(),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $forums
     * @param  list<array<string, mixed>>  $groups
     * @param  list<array<string, mixed>>  $conversations
     */
    private function description(array $forums, array $groups, array $conversations): string
    {
        $tallies = array_values(array_filter([
            $this->tally(count($forums), 'course forum'),
            $this->tally(count($groups), 'study group'),
            $this->tally(count($conversations), 'conversation'),
        ]));

        if ($tallies === []) {
            return 'Nothing is open to you yet. Forums, study groups and messages appear here as your courses publish them.';
        }

        return Str::ucfirst($this->joined($tallies)).' across your registered courses.';
    }

    /** An empty pane is stated by its own empty state, so it is not tallied into the lead sentence. */
    private function tally(int $count, string $noun): ?string
    {
        if ($count === 0) {
            return null;
        }

        return (string) Number::spell($count).' '.Str::plural($noun, $count);
    }

    /** @param  list<string>  $parts */
    private function joined(array $parts): string
    {
        $last = array_pop($parts);

        return $parts === [] ? (string) $last : implode(', ', $parts).' and '.$last;
    }

    /**
     * The scope of every pane, stated once: a row disappears with the registration or membership behind
     * it, and the writing doors on each pane are the pages that already serve those records.
     */
    private function note(): string
    {
        return 'A course forum follows your registration on that course and a group space follows your membership'
            .' in the group. Only the two people in a private message read it, and a post a moderator hides'
            .' counts nowhere on this page.';
    }

    /** The settings row the prototype's header carries, cut when this account has no route for it. */
    private function settingsHref(User $user): ?string
    {
        return $user->student()->exists() && Route::has('community.notifications.settings')
            ? route('community.notifications.settings', [], false)
            : null;
    }
}
