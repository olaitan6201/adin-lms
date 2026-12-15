<?php

namespace App\Http\Resources\Learning;

use App\Models\LearningMaterial;
use App\Models\MaterialVersion;
use App\Models\Offering;
use App\Services\Learning\ResourceFileFormat;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\URL;

/**
 * A material the desk attached to a lesson, told to the person reading that lesson.
 *
 * Reading and taking away are two permissions and are never one flag here. `media` and `image` are the
 * sources the reader plays or draws, and they follow the release rule alone: whoever may open the lesson
 * may watch its recording. `download` is a file the person may keep, so it needs the lecturer's
 * `download_allowed` consent — and a lecture recording never carries one, whatever that flag says.
 *
 * A caption belongs to the playback rather than the file, so it rides the same signed stream source as the
 * recording it times against. A learner keeps subtitles on a recording the lecturer has shut downloads on.
 *
 * The stream sources are signed and expire, so an address copied out of the page stops working with the
 * visit that minted it instead of becoming a standing link to private teaching.
 */
final class MaterialResource extends JsonResource
{
    /** How long a minted stream source stays good: one sitting at the player, not a permanent link. */
    private const STREAM_SECONDS = 21600;

    public function __construct(
        LearningMaterial $material,
        private Collection $versions,
        private Offering $offering,
        private bool $staff,
    ) {
        parent::__construct($material);
    }

    public function toArray(Request $request): array
    {
        $visibleVersions = $this->staff ? $this->versions : $this->versions->take(1);

        return [
            ...$this->resource->only(['id', 'title', 'download_allowed', 'opens_at', 'closes_at']),
            'versions' => $visibleVersions->values()->map($this->version(...)),
        ];
    }

    private function version(MaterialVersion $version): array
    {
        $mime = $version->file?->media_type;
        $media = ResourceFileFormat::isStreamOnly($mime);
        $image = in_array($mime, ResourceFileFormat::INLINE_IMAGES, true);
        $route = [$this->offering, $version];
        $keepable = $version->file_id && ! $media && ($this->staff || $this->download_allowed);

        return [
            ...$version->only(['revision', 'external_url', 'body', 'transcript']),
            'caption' => $version->caption_file_id ? $this->stream($version, caption: true) : null,
            'media' => $media
                ? ['type' => $mime, 'src' => $this->stream($version)]
                : null,
            'author' => $this->staff ? $version->createdBy->full_name : null,
            'image' => $image ? $this->stream($version) : null,
            'download' => $keepable ? route('learning.download', $route) : null,
        ];
    }

    /**
     * The address the reader streams this revision's recording, picture or caption track from, valid only
     * until the signature expires. The caption flag is signed with the rest of the address, so a person
     * cannot bolt it onto a source that was minted for the media file.
     */
    private function stream(MaterialVersion $version, bool $caption = false): string
    {
        return URL::temporarySignedRoute(
            'learning.stream',
            now()->addSeconds(self::STREAM_SECONDS),
            ['offering' => $this->offering->id, 'version' => $version->id] + ($caption ? ['caption' => 1] : []),
        );
    }
}
