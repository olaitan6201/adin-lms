<?php

namespace App\Services\Lookups;

use App\Enums\Assessment\ItemKind;
use App\Models\AssessmentItem;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Student;
use Closure;
use Illuminate\Database\Eloquent\Builder;

final class ReferenceOptions
{
    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function offerings(string $query): array
    {
        return Offering::query()
            ->whereNotNull('external_offering_id')
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'external_offering_id', $query);
                $builder->orWhereHas(
                    'curriculumCourse',
                    fn (Builder $course) => LikeSearch::contains($course, 'title', $query),
                );
                $builder->orWhereHas(
                    'curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with(['curriculumCourse.course:id,code', 'curriculumCourse:id,title,course_id', 'semester:id,session_id,position'])
            ->with('semester.session:id,label')
            ->orderBy('external_offering_id')
            ->limit(20)
            ->get()
            ->map(fn (Offering $offering): array => [
                'value' => (string) $offering->external_offering_id,
                'label' => OfferingLabels::label($offering),
                'description' => OfferingLabels::description($offering),
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function assignmentItems(string $query): array
    {
        return $this->deskItems(ItemKind::Assignment, 'assignments', $query);
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function examItems(string $query): array
    {
        return $this->deskItems(ItemKind::Exam, 'examinations', $query);
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function courses(string $query): array
    {
        return Course::query()
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'code', $query);
                LikeSearch::contains($builder, 'title', $query, or: true);
            })
            ->orderBy('code')
            ->limit(20)
            ->get(['id', 'code', 'title'])
            ->map(fn (Course $course): array => [
                'value' => $course->id,
                'label' => $course->code.' · '.$course->title,
                'description' => $course->code,
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    private function deskItems(ItemKind $kind, string $settingsTable, string $query): array
    {
        return AssessmentItem::query()
            ->where('kind', $kind->value)
            ->whereNotExists(fn ($builder) => $builder->selectRaw('1')
                ->from($settingsTable)
                ->whereColumn($settingsTable.'.item_id', 'assessment_items.id'))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'title', $query);
                $builder->orWhereHas(
                    'gradebook.offering',
                    fn (Builder $offering) => LikeSearch::contains($offering, 'external_offering_id', $query),
                );
                $builder->orWhereHas(
                    'gradebook.offering.curriculumCourse.course',
                    fn (Builder $course) => LikeSearch::contains($course, 'code', $query),
                );
            })
            ->with([
                'gradebook.offering:id,external_offering_id,curriculum_course_id',
                'gradebook.offering.curriculumCourse:id,title,course_id',
                'gradebook.offering.curriculumCourse.course:id,code',
            ])
            ->orderBy('title')
            ->limit(20)
            ->get()
            ->map(fn (AssessmentItem $item): array => [
                'value' => $item->id,
                'label' => $item->title,
                'description' => collect([
                    $item->gradebook?->offering?->curriculumCourse?->course?->code,
                    $item->gradebook?->offering?->external_offering_id,
                ])->filter()->implode(' · ') ?: null,
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function faculties(string $query): array
    {
        return Faculty::query()
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'name', $query);
                LikeSearch::contains($builder, 'code', $query, or: true);
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['code', 'name'])
            ->map(fn (Faculty $faculty): array => [
                'value' => $faculty->code,
                'label' => $faculty->name,
                'description' => $faculty->code,
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function departments(string $query): array
    {
        return $this->departmentRows($query, fn (Department $department): string => $department->code);
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function departmentChoices(string $query): array
    {
        return $this->departmentRows($query, fn (Department $department): string => $department->id);
    }

    /**
     * @param  Closure(Department): string  $value
     * @return list<array{value: string, label: string, description: string|null}>
     */
    private function departmentRows(string $query, Closure $value): array
    {
        return Department::query()
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'name', $query);
                LikeSearch::contains($builder, 'code', $query, or: true);
            })
            ->with('faculty:id,name')
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'code', 'name', 'faculty_id'])
            ->map(fn (Department $department): array => [
                'value' => $value($department),
                'label' => $department->name,
                'description' => trim($department->code.' · '.$department->faculty?->name, ' ·'),
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function students(string $query): array
    {
        return Student::query()
            ->whereNotNull('external_student_id')
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'source_name', $query);
                LikeSearch::contains($builder, 'external_student_id', $query, or: true);
                LikeSearch::contains($builder, 'matric_number', $query, or: true);
            })
            ->orderBy('source_name')
            ->limit(20)
            ->get(['external_student_id', 'source_name', 'matric_number', 'user_id'])
            ->map(fn (Student $student): array => [
                'value' => (string) $student->external_student_id,
                'label' => $student->source_name ?? $student->matric_number ?? 'Student without profile name',
                'description' => trim(implode(' · ', array_filter([
                    $student->matric_number,
                    $student->user_id ? 'LMS account linked' : null,
                ])), ' ·') ?: null,
            ])
            ->all();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function lecturers(string $query): array
    {
        return Lecturer::query()
            ->join('users', 'users.id', '=', 'lecturers.user_id')
            ->join('departments', 'departments.id', '=', 'lecturers.department_id')
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'lecturers.staff_number', $query);
                LikeSearch::contains($builder, 'users.full_name', $query, or: true);
            })
            ->orderBy('users.full_name')
            ->limit(20)
            ->get(['lecturers.staff_number', 'users.full_name', 'departments.name as department'])
            ->map(fn (Lecturer $lecturer): array => [
                'value' => $lecturer->staff_number,
                'label' => $lecturer->full_name,
                'description' => trim($lecturer->staff_number.' · '.$lecturer->department, ' ·'),
            ])
            ->all();
    }
}
