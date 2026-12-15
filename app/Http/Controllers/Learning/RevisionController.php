<?php

namespace App\Http\Controllers\Learning;

use App\Http\Requests\Learning\RevisionRequest;
use App\Models\File;
use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Module;
use App\Models\Offering;
use App\Models\User;
use App\Policies\LearningPolicy;
use App\Services\Learning\InlineStream;
use App\Services\Learning\LessonAccess;
use App\Services\Learning\PrivateUpload;
use App\Services\Learning\ResourceFileFormat;
use App\Services\Learning\RevisionWriter;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The desk's material writes and the two ways a stored file leaves the private disk.
 *
 * They are separate doors on purpose. `download` answers with `Content-Disposition: attachment` and is the
 * only way a person takes a file away, so a lecture recording is refused there whatever flag or query was
 * sent. `stream` answers inline for the player and carries a signature that expires, so an address pasted
 * out of a page dies with the visit that minted it. A caption track is part of the playback rather than a
 * file to keep, so it is read from `stream` too and never offered at the attachment door.
 */
final class RevisionController
{
    public function store(
        RevisionRequest $request,
        Offering $offering,
        Module $lesson,
        RevisionWriter $writer,
        ?LearningMaterial $material = null,
    ): RedirectResponse {
        abort_unless(
            $lesson->offering_id === $offering->id &&
                (! $material || $material->module_id === $lesson->id),
            404,
        );
        $writer->append($request, $lesson, $material);

        return to_route('learning.index', $offering);
    }

    /**
     * Hand over a file to keep. Video and audio is never handed over at all: it is played, not saved.
     */
    public function download(
        Request $request,
        Offering $offering,
        MaterialVersion $version,
        LearningPolicy $policy,
        InlineStream $media,
    ): StreamedResponse {
        $material = $version->material;
        abort_unless($material->module->offering_id === $offering->id, 404);
        $staff = $policy->audience($request->user(), $offering);
        abort_unless(
            $staff || ($material->download_allowed && $this->released($request->user(), $material, $version, $policy)),
            404,
        );
        $file = $this->stored($version->file);
        abort_if(ResourceFileFormat::isStreamOnly($file->media_type), 404);

        return Storage::disk('academic')->download($file->object_key, $file->filename, [
            'Content-Type' => 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Play the recording, draw the picture or read the caption track behind a revision, inline and for as
     * long as the signature holds.
     *
     * The signature is checked by the route's `signed` middleware before this runs, and the release rule is
     * re-checked here because the signed address names a version rather than a permission. The player asks for
     * the span behind the position bar, and {@see InlineStream} answers that span rather than the whole file,
     * which is what makes seeking work. The `caption` flag is carried inside the signature, so the same door
     * answers for the track without letting anybody widen a media source into the caption beside it.
     */
    public function stream(
        Request $request,
        Offering $offering,
        MaterialVersion $version,
        LearningPolicy $policy,
        InlineStream $media,
    ): StreamedResponse {
        $material = $version->material;
        abort_unless($material->module->offering_id === $offering->id, 404);
        $staff = $policy->audience($request->user(), $offering);
        abort_unless($staff || $this->released($request->user(), $material, $version, $policy), 404);
        $caption = $request->boolean('caption');
        $file = $this->stored($caption ? $version->captionFile : $version->file);
        $playable = $caption
            ? $file->media_type === 'text/vtt'
            : in_array($file->media_type, [...ResourceFileFormat::INLINE_IMAGES, ...ResourceFileFormat::INLINE_MEDIA], true);
        abort_unless($playable, 404);

        return $media->response($file, $request->headers->get('Range'));
    }

    /** The learner's release rule for reading a revision: unlocked lesson, open window, no newer revision. */
    private function released(User $user, LearningMaterial $material, MaterialVersion $version, LearningPolicy $policy): bool
    {
        return $policy->released($material->module) &&
            LessonAccess::unlocked($user->id)->where('lesson.id', $material->module_id)->exists() &&
            $policy->released($material) &&
            ! MaterialVersion::where('material_id', $material->id)
                ->where('revision', '>', $version->revision)
                ->exists();
    }

    /** The only stored files this controller serves: a validated upload under the learning prefix. */
    private function stored(?File $file): File
    {
        abort_unless(
            $file !== null &&
                $file->validation_status === PrivateUpload::VALIDATED &&
                str_starts_with($file->object_key, PrivateUpload::DIRECTORY.'/'),
            404,
        );

        return $file;
    }
}
