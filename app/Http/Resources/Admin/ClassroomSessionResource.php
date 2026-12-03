<?php

namespace App\Http\Resources\Admin;

use App\Enums\Learning\ClassAnnouncementAudience;
use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

final class ClassroomSessionResource extends JsonResource
{
    public function __construct(
        ClassSession $resource,
        private CarbonImmutable $now,
        private bool $readContent,
        private bool $writeContent,
        private bool $attendance,
        private ClassAnnouncementAudience $announcement,
    ) {
        parent::__construct($resource);
    }

    /** @return array<string, mixed> */
    public function toArray(Request $request): array
    {
        $starts = $this->starts_at->timezone(config('app.timezone'));
        $material = $this->recordingMaterial;
        $hasRecording = $material !== null && $material->module->offering_id === $this->offering_id;
        $contentUrl = $this->readContent ? route('admin.content', ['offering' => $this->offering_id], absolute: false) : null;

        return [
            'id' => $this->id,
            'title' => $this->title,
            'course' => $this->offering->curriculumCourse?->course?->code ?? $this->offering->external_offering_id,
            'starts' => $this->startsLabel($starts),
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
            ],
            'recordingUrl' => $hasRecording && $contentUrl !== null ? route('admin.content', [
                'offering' => $this->offering_id, 'tab' => 'resources', 'module' => $material->module_id, 'q' => $material->title,
            ], absolute: false) : null,
            ...($this->writeContent ? ['recordingLookup' => route('admin.classroom.recordings', ['offering' => $this->offering_id], absolute: false)] : []),
            'attendanceUrl' => $this->attendance ? route('admin.attendance.register', ['session' => $this->id], absolute: false) : null,
            'questionsUrl' => route('learning.questions.index', ['offering' => $this->offering_id, 'session' => $this->id], absolute: false),
            'contentUrl' => $contentUrl,
        ];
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
