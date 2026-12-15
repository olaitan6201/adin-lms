<?php

namespace App\Services\Assessment;

use App\Enums\Assessment\ObservationTrigger;
use App\Models\AttemptObservation;
use App\Models\ExaminationAttempt;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The webcam frames a running paper sends, held privately and read only by someone who marks the paper.
 *
 * Nothing in here looks inside a frame: the service stores the bytes the platform received and hands back
 * the same bytes, and every gate is about whether a frame may exist at all, not what it shows. A frame is
 * accepted only under the locked attempt row it belongs to, so the budget the sitting promised cannot be
 * raced past by two requests that each counted the old rows.
 */
final class PrivateFrames
{
    public const DIRECTORY = 'proctor';

    /** The JPEG marker every real JPEG starts with; anything else is not a frame the platform wrote. */
    private const JPEG_MAGIC = "\xFF\xD8\xFF";

    /**
     * Keep one frame for a running attempt, under every gate the sitting's promise is made of.
     *
     * The trigger is the platform's own inference, never the page's claim: the frame that opens an attempt
     * is a `start`, every later one is the interval the config named. The attempt is re-read under a lock
     * because a stale bound row would let a finished paper keep posting frames.
     *
     * @param  mixed  $upload  the `frame` field a Form Request already validated.
     */
    public function capture(ExaminationAttempt $attempt, mixed $upload): AttemptObservation
    {
        abort_unless($upload instanceof UploadedFile, 422, 'Attach the picture the camera captured.');

        return DB::transaction(function () use ($attempt, $upload): AttemptObservation {
            $locked = ExaminationAttempt::lockForUpdate()->findOrFail($attempt->id);
            $policy = $locked->exam->lockdown();
            abort_unless($policy['record_snapshots'], 403);
            abort_if($locked->submitted_at || now()->gte($locked->expires_at), 409);
            abort_unless($locked->acknowledged_at !== null, 403, 'The rules were never accepted for this attempt.');
            $held = $this->held($locked);
            abort_if($held >= self::maxFrames(), 409, 'Frame limit reached.');

            $key = self::DIRECTORY.'/'.$locked->id.'/'.((string) Str::uuid7()).'.jpg';
            $written = Storage::disk('academic')->put($key, file_get_contents($upload->getRealPath()), 'private');
            throw_unless($written, \RuntimeException::class, 'Private storage write failed.');
            $now = now();
            // A copy, not the same instance: `addDays` moves the capture stamp it was taken from, and the
            // candidate was promised a retention measured from the moment the frame was taken.
            $expiry = $now->copy()->addDays(self::retentionDays());

            return AttemptObservation::forceCreate([
                'examination_attempt_id' => $locked->id,
                'object_key' => $key,
                'checksum' => hash_file('sha256', $upload->getRealPath()),
                'bytes' => $upload->getSize(),
                'trigger' => $held === 0 ? ObservationTrigger::Start : ObservationTrigger::Interval,
                'captured_at' => $now,
                'expires_at' => $expiry,
            ]);
        }, 3);
    }

    /**
     * Hand the stored frame to a reader the mark gate has already accepted, as the bytes it is.
     *
     * The row alone is not trusted: the object must still sit under this service's own directory, still
     * hash to the checksum taken at write time, and still open with the JPEG marker. A frame that fails
     * any of those is answered as absent rather than served.
     */
    public function frame(AttemptObservation $observation): StreamedResponse
    {
        $data = $this->verified($observation);

        return response()->stream(function () use ($data): void {
            echo $data;
        }, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Disposition' => 'inline; filename="'.$observation->id.'.jpg"',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /** How many frames the hall will ever hold for one attempt. */
    public static function maxFrames(): int
    {
        return max(1, (int) config('integrity.proctoring.max_frames'));
    }

    /** How many days a frame outlives the sitting that wrote it. */
    public static function retentionDays(): int
    {
        return max(1, (int) config('integrity.proctoring.retention_days'));
    }

    private function held(ExaminationAttempt $attempt): int
    {
        return AttemptObservation::where('examination_attempt_id', $attempt->id)->count();
    }

    private function verified(AttemptObservation $observation): string
    {
        abort_unless(str_starts_with($observation->object_key, self::DIRECTORY.'/'), 404);
        $data = Storage::disk('academic')->get($observation->object_key);

        if ($data === null || ! hash_equals((string) $observation->checksum, hash('sha256', $data)) || ! str_starts_with($data, self::JPEG_MAGIC)) {
            abort(404);
        }

        return $data;
    }
}
