<?php

namespace App\Console\Commands;

use App\Models\AttemptObservation;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Take back the frames the retention promise said the hall would keep only so long.
 *
 * A candidate was told a number of days before the camera was ever asked to run; this command is where
 * that promise is kept rather than merely printed. One transaction per attempt bounds what a crash can
 * leave half-done, and objects go before their rows because a row without bytes reads as absent while a
 * byte blob with no row is private data nobody can account for.
 */
class PurgeProctorFrames extends Command
{
    protected $signature = 'proctor:purge';

    protected $description = 'Delete webcam frames past their retention date and the rows that named them';

    public function handle(): int
    {
        $attempts = AttemptObservation::where('expires_at', '<=', now())
            ->distinct()
            ->orderBy('examination_attempt_id')
            ->pluck('examination_attempt_id');

        foreach ($attempts as $attemptId) {
            $this->purgeAttempt((string) $attemptId);
        }

        return self::SUCCESS;
    }

    private function purgeAttempt(string $attemptId): void
    {
        DB::transaction(function () use ($attemptId): void {
            $expired = AttemptObservation::where('examination_attempt_id', $attemptId)
                ->where('expires_at', '<=', now())
                ->lockForUpdate()
                ->get(['id', 'object_key']);
            $disk = Storage::disk('academic');

            foreach ($expired as $observation) {
                $disk->delete($observation->object_key);
            }

            AttemptObservation::whereIn('id', $expired->pluck('id'))->delete();
        });
    }
}
