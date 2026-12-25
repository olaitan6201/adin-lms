<?php

namespace Tests\Feature\Insights;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Content, class registers and lesson visits for every offering of the departmental campus. Each offering
 * carries two lessons of unequal progress, two held registers marking every seat in every attendance state, one
 * register saved on a class that was called off, a class still on the calendar, and a published notice beside a
 * draft one.
 *
 * @requires the caller to use DepartmentalCampus first (it does, through departmentalCampus()).
 */
trait DepartmentalDelivery
{
    use CampusHandles;

    /** Records the teaching surface of the campus. */
    private function departmentalDelivery(): void
    {
        foreach (['live', 'draft', 'archive', 'cs101'] as $handle) {
            $this->teachOffering($this->campus($handle), $this->lecturerFor($handle));
        }

        $this->formGroups();
    }

    /** One study pod on the live offering, so the class drill-down counts members beside their lessons. */
    private function formGroups(): void
    {
        $group = $this->record('study_groups', ['offering_id' => $this->campus('live'), 'name' => 'Practicals pod']);
        foreach (array_slice($this->pod($this->campus('live')), 0, 2) as $seat) {
            $this->record('group_members', ['group_id' => $group, 'enrolment_id' => $seat['id']]);
        }
    }

    private function teachOffering(string $offering, string $author): void
    {
        $opening = $this->lesson($offering, 'Week one workshop');
        $second = $this->lesson($offering, 'Week two practicum');
        $this->resource($opening, $author, 'Slides for week one', file: true);
        $this->resource($second, $author, 'Reading for week two', file: false);
        $this->markRegisters($offering, $author);
        $this->classRoom($offering, 'Scheduled clinic', 'scheduled', 2);
        $this->visitLessons($offering, $opening, $second);
        $this->notice($offering, $author, 'Practicals move to the annex.', published: true);
        $this->notice($offering, $author, 'Draft notice no learner may read.', published: false);
    }

    /**
     * Four held registers the pod is marked in, arranged so one learner ends below the threshold and the other
     * exactly on the standing boundary, beside an excused mark the report must leave out of both counts. The
     * fifth register carries marks a class that was called off must not let reach the report.
     */
    private function markRegisters(string $offering, string $author): void
    {
        $registers = [
            ['Held seminar', 'held', ['excused', 'absent', 'present']],
            ['Held practicum', 'held', ['absent', 'present', 'absent']],
            ['Held workshop', 'held', ['present', 'present', 'absent']],
            ['Held clinic', 'held', ['absent', 'present', 'absent']],
            ['Called-off clinic', 'cancelled', ['present', 'present', 'present']],
        ];
        $pod = $this->pod($offering);
        $days = -5;

        foreach ($registers as [$title, $status, $marks]) {
            $class = $this->classRoom($offering, $title, $status, $days++);

            foreach ($pod as $index => $seat) {
                $this->saveMark($class, $seat, $author, $marks[$index % count($marks)]);
            }
        }
    }

    /** A lesson appended after whatever the demo seeder already placed on the offering. */
    private function lesson(string $offering, string $title): string
    {
        $position = 1 + (int) DB::table('modules')->where('offering_id', $offering)->max('position');

        return (string) Module::factory()->create([
            'offering_id' => $offering, 'title' => $title, 'position' => $position,
        ])->id;
    }

    private function resource(string $module, string $author, string $title, bool $file): void
    {
        $material = LearningMaterial::factory()->create(['module_id' => $module, 'title' => $title]);
        MaterialVersion::factory()->create([
            'material_id' => $material->id, 'revision' => 1, 'created_by' => $author, 'body' => "Open $title.",
        ]);

        if (! $file) {
            return;
        }

        MaterialVersion::factory()->create([
            'material_id' => $material->id, 'revision' => 2, 'created_by' => $author,
            'file_id' => $this->uploaded($title), 'body' => "Revised $title.",
        ]);
    }

    private function uploaded(string $name): string
    {
        return $this->record('files', [
            'object_key' => 'insights/'.(string) Str::uuid7(), 'filename' => "$name.pdf",
            'media_type' => 'application/pdf', 'size_bytes' => 1024,
            'checksum' => hash('sha256', $name), 'validation_status' => 'clean',
        ]);
    }

    private function classRoom(string $offering, string $title, string $status, int $days): string
    {
        return $this->record('classes', [
            'offering_id' => $offering, 'title' => $title, 'status' => $status,
            'starts_at' => now()->addDays($days), 'ends_at' => now()->addDays($days)->addHour(),
        ]);
    }

    private function saveMark(string $class, array $seat, string $author, string $status): void
    {
        $this->record('attendance', [
            'class_id' => $class, 'user_id' => $seat['user'], 'status' => $status,
            'method' => 'manual', 'recorded_by' => $author, 'recorded_at' => now(),
        ]);
    }

    /** @return list<array{id: string, user: string, registered: bool}> the seats a register may mark */
    private function pod(string $offering): array
    {
        return array_values(array_filter($this->seats($offering), fn (array $seat): bool => $seat['registered']));
    }

    /** Every seat visits the opening lesson, a withdrawn seat included so the register filter has to bite. */
    private function visitLessons(string $offering, string $opening, string $second): void
    {
        foreach ($this->seats($offering) as $index => $seat) {
            $this->record('lesson_progress', [
                'enrolment_id' => $seat['id'], 'module_id' => $opening,
                'last_seen' => now()->subDays(2), 'completed_at' => $index === 0 ? now()->subDay() : null,
            ]);

            if (! $seat['registered'] || $index === 0) {
                continue;
            }

            $this->record('lesson_progress', [
                'enrolment_id' => $seat['id'], 'module_id' => $second,
                'last_seen' => now()->subHour(), 'completed_at' => null,
            ]);
        }
    }

    private function notice(string $offering, string $author, string $body, bool $published): void
    {
        $this->record('announcements', [
            'offering_id' => $offering, 'author_id' => $author, 'body' => $body,
            'published_at' => $published ? now()->subHour() : null,
        ]);
    }
}
