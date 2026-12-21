<?php

namespace App\Models;

use App\Enums\CurriculumCourseCategory;
use App\Enums\CurriculumRequirementMode;
use App\Enums\CurriculumStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CurriculumCourse extends DomainModel
{
    use HasFactory;

    protected $table = 'curriculum_courses';

    protected function casts(): array
    {
        return [
            'compulsory' => 'boolean',
        ];
    }

    protected function category(): Attribute
    {
        return Attribute::set(fn (CurriculumCourseCategory|string|null $value): ?string => $value instanceof CurriculumCourseCategory ? $value->value : $value);
    }

    protected function requirementMode(): Attribute
    {
        return Attribute::set(fn (CurriculumRequirementMode|string|null $value): ?string => $value instanceof CurriculumRequirementMode ? $value->value : $value);
    }

    protected function pathwayCategory(): Attribute
    {
        return Attribute::get(fn (): ?CurriculumCourseCategory => CurriculumCourseCategory::tryFrom($this->category ?? ''));
    }

    protected function pathwayRequirementMode(): Attribute
    {
        return Attribute::get(fn (): ?CurriculumRequirementMode => CurriculumRequirementMode::tryFrom($this->requirement_mode ?? ''));
    }

    public function scopeEligibleForDelivery(Builder $query): void
    {
        $query->whereHas('curriculum', fn (Builder $plans) => $plans->where('status', CurriculumStatus::Approved))
            ->where(function (Builder $entries): void {
                $entries->where(function (Builder $legacy): void {
                    $legacy->whereNull('curriculum_courses.course_revision_id')
                        ->whereHas('curriculum', fn (Builder $plans) => $plans->whereNull('academic_pathway_id'));
                })->orWhere(function (Builder $pathway): void {
                    $pathway->whereHas('curriculum', fn (Builder $plans) => $plans->whereNotNull('academic_pathway_id')
                        ->whereNotNull('approved_by')->whereNotNull('approved_at'))
                        ->whereHas('courseRevision', fn (Builder $revisions) => $revisions->where('status', CurriculumStatus::Approved)
                            ->whereNotNull('approved_by')->whereNotNull('approved_at'));
                });
            });
    }

    public function courseRevision(): BelongsTo
    {
        return $this->belongsTo(CourseRevision::class);
    }

    public function curriculum(): BelongsTo
    {
        return $this->belongsTo(Curriculum::class, 'curriculum_id');
    }

    public function course(): BelongsTo
    {
        return $this->belongsTo(Course::class, 'course_id');
    }

    public function level(): BelongsTo
    {
        return $this->belongsTo(AcademicLevel::class, 'level_id');
    }
}
