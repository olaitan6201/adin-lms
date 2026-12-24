<?php

namespace App\Services\Learning;

use App\Enums\EnrolmentStatus;
use App\Enums\OfferingStatus;
use App\Models\MaterialVersion;
use App\Models\Student;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;

final class StudentDownloads
{
    public function forStudent(Student $student): Collection
    {
        $registered = $student->enrolments()->select('offering_id')->where('status', EnrolmentStatus::Registered);
        // The lesson door — published kind, prerequisite met, window open — is part of the same subquery that
        // already walks the unlocked lessons, so an unreleased lesson never reaches the version list at all.
        $unlocked = TimedRelease::lesson(
            LessonAccess::unlocked($student->user_id)->whereIn('lesson.offering_id', $registered),
            'lesson',
        );

        return MaterialVersion::query()
            ->with(['file', 'material.module.offering.curriculumCourse.course'])
            ->whereHas('material', fn ($query) => TimedRelease::material(
                $query->where('download_allowed', true)->whereIn('module_id', $unlocked),
            ))
            ->whereHas('material.module.offering', fn ($query) => $query->where('status', OfferingStatus::Published))
            // A lecture recording is played, never kept, so it cannot enter the library whatever the
            // material's download flag says. The same classifier the reader and the download door use.
            ->whereHas('file', fn ($query) => $query
                ->where('validation_status', PrivateUpload::VALIDATED)
                ->where('files.object_key', 'like', PrivateUpload::DIRECTORY.'/%')
                ->whereNotIn('media_type', ResourceFileFormat::INLINE_MEDIA))
            ->whereNotExists(fn ($query) => $query->selectRaw('1')->from('material_versions as newer')
                ->whereColumn('newer.material_id', 'material_versions.material_id')
                ->whereColumn('newer.revision', '>', 'material_versions.revision'))
            ->orderByDesc('created_at')->orderBy('id')->get()
            // Only the object store cannot answer from the row: a file the register still names may have
            // been swept, and the academic disk is not necessarily this host's filesystem.
            ->filter(fn (MaterialVersion $version) => Storage::disk('academic')->exists($version->file->object_key))
            ->map(function (MaterialVersion $version): array {
                $offering = $version->material->module->offering;
                $curriculum = $offering->curriculumCourse;
                $courseCode = $curriculum->course->code;

                return [
                    'id' => $version->id,
                    // The material behind this version. A replacement gets a new version id, so this is
                    // what lets a saved copy be recognised as an older revision of the same file.
                    'materialId' => (string) $version->material_id,
                    'title' => $version->material->title,
                    'courseCode' => $courseCode,
                    'course' => $courseCode.' · '.$curriculum->title,
                    'filename' => $version->file->filename,
                    'bytes' => (int) $version->file->size_bytes,
                    // The device library stamps this on a saved copy, so a replaced file is detectable
                    // without downloading either version.
                    'revision' => (int) $version->revision,
                    'download' => route('learning.download', [$offering, $version]),
                ];
            })->values();
    }
}
