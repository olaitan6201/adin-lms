<?php

namespace App\Console\Commands;

use App\Enums\Learning\ClassStatus;
use App\Models\ClassSession;
use Illuminate\Console\Command;

class HoldClasses extends Command
{
    protected $signature = 'learning:hold-classes';

    protected $description = 'Mark scheduled classes held once their session has ended';

    public function handle(): int
    {
        ClassSession::query()
            ->where('status', ClassStatus::Scheduled->value)
            ->where('ends_at', '<=', now())
            ->update(['status' => ClassStatus::Held->value]);

        return self::SUCCESS;
    }
}
