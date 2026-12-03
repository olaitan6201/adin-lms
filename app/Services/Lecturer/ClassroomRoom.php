<?php

namespace App\Services\Lecturer;

use App\Models\ClassSession;
use App\Models\TeachingAllocation;
use App\Services\Learning\Conferencing\ClassroomMeeting;
use Carbon\CarbonImmutable;

/**
 * The one class inside its start/end window, presented as the page's live room.
 */
final class ClassroomRoom
{
    public function __construct(
        private readonly ClassroomMeeting $meeting,
        private readonly ClassroomSessions $sessions,
    ) {}

    /** @return array<string, mixed> */
    public function build(ClassSession $session, string $code, int $capacity, CarbonImmutable $now): array
    {
        $meeting = $this->meeting->view($session->meeting_provider, $session->meeting_url);
        $starts = $session->starts_at->timezone(config('app.timezone'));

        return [
            'id' => $session->id,
            'code' => $code,
            'title' => $session->title,
            'starts' => $this->sessions->startsLabel($starts, $now),
            'ends' => $session->ends_at->timezone(config('app.timezone'))->format('H:i'),
            'elapsed' => $session->starts_at->diffForHumans($now, true).' since scheduled start',
            'presenter' => $this->presenter($session),
            'presentLabel' => $session->attendees.' marked present',
            'enrolledLabel' => 'of '.$capacity.' registered learners; not a connected count',
            'meeting' => $meeting === null ? null : [
                'label' => $meeting['label'],
                'embeddable' => $meeting['embeddable'],
                'embedUrl' => $meeting['embedUrl'],
                'joinUrl' => $meeting['joinUrl'],
            ],
            'meetingNote' => $this->meetingNote($meeting),
            'meetingAction' => $this->meetingAction($meeting),
        ];
    }

    private function presenter(ClassSession $session): string
    {
        $presenter = TeachingAllocation::query()
            ->where('offering_id', $session->offering_id)
            ->join('lecturers', 'lecturers.id', '=', 'teaching_allocations.lecturer_id')
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->orderBy('users.full_name')->value('users.full_name');

        if ($presenter === null) {
            return 'No lecturer is allocated to this session';
        }

        return 'Allocated lecturer: '.$presenter;
    }

    /** @param array<string, mixed>|null $meeting */
    private function meetingNote(?array $meeting): string
    {
        if ($meeting === null) {
            return 'This session has no meeting link; the register is its record.';
        }

        if ($meeting['embeddable']) {
            return 'Meeting controls live inside the '.$meeting['label'].' room.';
        }

        return 'Meeting controls live in '.$meeting['label'].'.';
    }

    /** @param array<string, mixed>|null $meeting */
    private function meetingAction(?array $meeting): string
    {
        if ($meeting === null || $meeting['joinUrl'] === null) {
            return '';
        }

        if ($meeting['embeddable']) {
            return 'Open '.$meeting['label'].' in a new tab';
        }

        return 'Join '.$meeting['label'];
    }
}
