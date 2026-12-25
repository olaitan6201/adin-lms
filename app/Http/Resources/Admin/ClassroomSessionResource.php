<?php

namespace App\Http\Resources\Admin;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use App\Models\LearningMaterial;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ClassroomSessionResource extends JsonResource
{
    public function __construct(
        ClassSession $resource,
        protected CarbonImmutable $now,
        protected bool $readContent,
        protected bool $writeContent,
        protected bool $attendance,
        protected ClassAnnouncementAudience $announcement,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $starts = $this->starts_at->timezone(config('app.timezone'));
        $material = $this->recordingMaterial;
        $hasRecording = $material !== null && $material->module->offering_id === $this->offering_id;
        $recordingLookup = $this->recordingLookupUrl();

        return [
            'id' => $this->id,
            'title' => $this->title,
            'course' => $this->offering->curriculumCourse?->course?->code ?? $this->offering->external_offering_id,
            'starts' => $this->startsLabel($starts),
            // The label above is the institution's own clock. This is the moment itself, offset-bearing, so a
            // reader in another zone — or one whose session straddles a DST change — is shown their own time
            // for the same class rather than somebody else's.
            'startsAt' => $this->starts_at->toIso8601String(),
            'duration' => $this->starts_at->diffInMinutes($this->ends_at).' min',
            'mode' => match (true) {
                $this->meeting_provider !== null => $this->meeting_provider->label(),
                $this->meeting_url !== null => 'Conferencing link',
                $hasRecording => 'Recording available',
                default => 'In person',
            },
            'attendees' => (int) $this->attendees,
            'capacity' => (int) $this->capacity,
            'state' => match (true) {
                $this->status === ClassStatus::Cancelled => 'cancelled',
                $this->status === ClassStatus::Held || $this->ends_at->isPast() => 'completed',
                default => 'scheduled',
            },
            'details' => [
                'offering' => $this->offering->external_offering_id,
                'date' => $starts->format('Y-m-d'),
                'start' => $starts->format('H:i'),
                'meetingProvider' => $this->meeting_provider?->value,
                'meetingLink' => (string) $this->meeting_url,
                'announcement' => $this->announcement->value,
                'status' => $this->status->value,
                'recordingMaterialId' => $hasRecording ? $material->id : null,
                'revision' => (int) $this->revision,
                'lastEditedBy' => $this->updatedBy?->full_name,
            ],
            'recordingUrl' => $hasRecording ? $this->recordingUrl($material) : null,
            ...($recordingLookup === null ? [] : ['recordingLookup' => $recordingLookup]),
            ...$this->attendanceLinks(),
            'questionsUrl' => $this->questionsUrl(),
            'contentUrl' => $this->contentUrl(),
            ...$this->extraLinks(),
        ];
    }

    protected function contentUrl(): ?string
    {
        if (! $this->readContent) {
            return null;
        }

        return route('admin.content', ['offering' => $this->offering_id], absolute: false);
    }

    protected function recordingUrl(LearningMaterial $material): ?string
    {
        if (! $this->readContent) {
            return null;
        }

        return route('admin.content', [
            'offering' => $this->offering_id, 'tab' => 'resources', 'module' => $material->module_id, 'q' => $material->title,
        ], absolute: false);
    }

    protected function recordingLookupUrl(): ?string
    {
        if (! $this->writeContent) {
            return null;
        }

        return route('admin.classroom.recordings', ['offering' => $this->offering_id], absolute: false);
    }

    /**
     * The history page and the in-place register read share the attendance gate, so an actor without
     * it receives neither and the classroom never offers a control that answers 403.
     *
     * @return array{attendanceUrl: string|null, attendanceDataUrl: string|null}
     */
    protected function attendanceLinks(): array
    {
        if (! $this->attendance) {
            return ['attendanceUrl' => null, 'attendanceDataUrl' => null];
        }

        return [
            'attendanceUrl' => route('admin.attendance.register', ['session' => $this->id], absolute: false),
            'attendanceDataUrl' => route('admin.attendance.data', ['session' => $this->id], absolute: false),
        ];
    }

    protected function questionsUrl(): string
    {
        return route('learning.questions.index', ['offering' => $this->offering_id, 'session' => $this->id], absolute: false);
    }

    /** @return array<string, string|null> */
    protected function extraLinks(): array
    {
        return [];
    }

    private function startsLabel(CarbonImmutable $starts): string
    {
        $label = $starts->format('H:i');

        return match (true) {
            $starts->isSameDay($this->now) => "Today, {$label}",
            $starts->isSameDay($this->now->addDay()) => "Tomorrow, {$label}",
            $starts->isSameDay($this->now->subDay()) => "Yesterday, {$label}",
            default => $starts->format('d M Y, H:i'),
        };
    }
}
