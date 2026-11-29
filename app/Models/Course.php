<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Course extends DomainModel
{
    use HasFactory;

    protected $table = 'courses';

    public const UPDATED_AT = null;

    public function department(): BelongsTo
    {
        return $this->belongsTo(Department::class, 'department_id');
    }

    /** A course is titled per curriculum, so the catalogue rows carry the display names. */
    public function curriculumCourses(): HasMany
    {
        return $this->hasMany(CurriculumCourse::class, 'course_id')->orderBy('title');
    }
}
