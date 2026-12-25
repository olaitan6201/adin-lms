<?php

namespace Tests\Feature\Insights;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Content, class registers and lesson visits for every offering of the departmental campus. Each offering
 * carries two lessons of unequal progress, a held register in every mark state plus one learner left unmarked,
 * a class still on the calendar, and a notice beside a notice nobody may read yet.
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
    }

    /** The account that authored this offering's material, which the lecturer report counts per author. */
    private function lecturerFor(string $handle): string
    {
        return in_array($handle, ['live', 'draft', 'archive'], true)
            ? $this->campus('user-eelect')
            : $this->campus('lecturer');
    }

    private function teachOffering(string $offering, string $author): void
    {
        $opening = $this->lesson($offering, 'Week one workshop');
        $second = $this->lesson($offering, 'Week two practicum');
        $this->resource($opening, $author, 'Slides for week one', file: true);
        $this->resource($second, $author, 'Reading for week two', file: false);
        $held = $this->classRoom($offering, 'Held seminar', 'held', -3);
        $this->classRoom($offering, 'Scheduled clinic', 'scheduled', 2);
        $this->markRegister($held, $offering);
        $this->visitLessons($offering, $opening, $second);
        $this->notice($offering, $author, 'Practicals move to the annex.', published: true);
        $this->notice($offering, $author, 'Draft notice no learner may read.', published: false);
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

    /** Marks the held class in every state the attendance report tallies, leaving the last learner unmarked. */
    private function markRegister(string $class, string $offering): void
    {
        $marks = ['present', 'absent', 'excused'];
        $cohort = array_values(array_filter($this->seats($offering), fn (array $seat): bool => $seat['registered']));

        foreach ($cohort as $index => $seat) {
            if ($index === count($cohort) - 1) {
                continue;
            }

            $this->record('attendance', [
                'class_id' => $class, 'user_id' => $seat['user'], 'status' => $marks[$index % 3],
                'method' => 'manual', 'recorded_at' => now()->subDays(3),
            ]);
        }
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
