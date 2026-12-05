<?php

namespace App\Services\Lookups;

use App\Models\AcademicProgramme;
use App\Models\Course;
use App\Models\Department;
use App\Models\Faculty;
use App\Models\Lecturer;
use App\Models\Offering;
use App\Models\Specialization;
use App\Models\Student;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as QueryBuilder;

final class ReferenceOptions
{
    /**
     * The reference value stays the external code, which schedules and registers are written against;
     * record is the offering uuid the desks route on, so a picker can build a path link without a
     * second lookup. Supplying ids narrows the lookup to the offerings an actor is allocated to.
     *
     * @param  list<string>|null  $ids
     * @return list<array{value: string, record: string, label: string, description: string|null}>
     */
    public function offerings(string $query, ?array $ids = null): array
    {
        if ($ids === []) {
            return [];
        }

        return Offering::query()
            ->whereNotNull('external_offering_id')
            ->when($ids !== null, fn (Builder $builder) => $builder->whereIn('offerings.id', $ids))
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
                'record' => $offering->id,
                'label' => OfferingLabels::label($offering),
                'description' => OfferingLabels::description($offering),
            ])
            ->all();
    }

    /**
     * Another term of the same course is the only admissible structure-copy source. The submit
     * still revalidates the pair in DeliveryCopy::into(); this lookup only narrows the choice.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function copySources(Offering $destination, string $query): array
    {
        $courseId = $destination->curriculumCourse?->course_id;
        if ($courseId === null) {
            return [];
        }

        return Offering::query()
            ->whereKeyNot($destination->id)
            ->whereNotNull('semester_id')
            ->where('semester_id', '!=', $destination->semester_id)
            ->whereHas('curriculumCourse', fn (Builder $course) => $course->where('course_id', $courseId))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'external_offering_id', $query);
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
                'value' => $offering->id,
                'label' => OfferingLabels::label($offering),
                'description' => OfferingLabels::description($offering),
            ])
            ->all();
    }

    /**
     * The course catalogue a desk authors a bank into. Naming course ids narrows it to the courses the
     * actor teaches; an empty list is nobody.
     *
     * @param  list<string>|null  $ids
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function courses(string $query, ?array $ids = null): array
    {
        return Course::query()
            ->when($ids !== null, fn (Builder $builder) => $builder->whereIn('courses.id', $ids))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'code', $query);
                $builder->orWhereHas(
                    'curriculumCourses',
                    fn (Builder $curriculum) => LikeSearch::contains($curriculum, 'title', $query),
                );
            })
            ->with('curriculumCourses:id,course_id,title')
            ->orderBy('code')
            ->limit(20)
            ->get(['id', 'code'])
            ->map(fn (Course $course): array => [
                'value' => $course->id,
                'label' => trim($course->code.' · '.$course->curriculumCourses->first()?->title, ' ·'),
                'description' => $course->code,
            ])
            ->all();
    }

    /**
     * The same catalogue rows, keyed by course code instead of the course uuid, for
     * references that persist the code an operator recognises, such as a calendar date
     * recorded against one course.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function courseCodes(string $query): array
    {
        return array_map(
            static fn (array $option): array => [...$option, 'value' => (string) $option['description']],
            $this->courses($query),
        );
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
     * Programmes that already carry at least one pathway curriculum version, for the
     * Curriculum versions filter. The picker narrows a long register; the desk filters
     * the loaded rows by the programme code the option returns.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function curriculumProgrammes(string $query): array
    {
        return AcademicProgramme::query()
            ->whereExists(fn (QueryBuilder $exists) => $exists
                ->selectRaw('1')
                ->from('curricula')
                ->join('academic_pathways', 'academic_pathways.id', '=', 'curricula.academic_pathway_id')
                ->whereColumn('academic_pathways.academic_programme_id', 'academic_programmes.id')
                ->whereNotNull('curricula.academic_pathway_id'))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'name', $query);
                LikeSearch::contains($builder, 'code', $query, or: true);
            })
            ->orderBy('name')
            ->limit(20)
            ->get(['code', 'name'])
            ->map(fn (AcademicProgramme $programme): array => [
                'value' => $programme->code,
                'label' => $programme->name,
                'description' => $programme->code,
            ])
            ->all();
    }

    /**
     * Specialisations used by a pathway curriculum version. The value is the same
     * department/specialisation code the versions table shows.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function curriculumSpecialisations(string $query): array
    {
        return Specialization::query()
            ->whereExists(fn (QueryBuilder $exists) => $exists
                ->selectRaw('1')
                ->from('curricula')
                ->join('academic_pathways', 'academic_pathways.id', '=', 'curricula.academic_pathway_id')
                ->whereColumn('academic_pathways.specialization_id', 'specializations.id')
                ->whereNotNull('curricula.academic_pathway_id'))
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'name', $query);
                LikeSearch::contains($builder, 'code', $query, or: true);
            })
            ->with('department:id,code')
            ->orderBy('name')
            ->limit(20)
            ->get(['id', 'department_id', 'code', 'name'])
            ->map(fn (Specialization $specialization): array => [
                'value' => "{$specialization->department->code}/{$specialization->code}",
                'label' => $specialization->name,
                'description' => "{$specialization->department->code}/{$specialization->code}",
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

    /**
     * The same staff records keyed by the lecturer uuid an allocation row stores, for the delivery
     * desk pickers that write an allocation rather than name a staff number.
     *
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function lecturerChoices(string $query): array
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
            ->get(['lecturers.id', 'lecturers.staff_number', 'users.full_name', 'departments.name as department'])
            ->map(fn (Lecturer $lecturer): array => [
                'value' => $lecturer->id,
                'label' => $lecturer->full_name,
                'description' => trim($lecturer->staff_number.' · '.$lecturer->department, ' ·'),
            ])
            ->all();
    }
}
