<?php

use App\Models\Enrolment;
use App\Models\Grade;
use App\Models\Gradebook;
use App\Models\GradingPolicy;
use App\Models\User;
use App\Services\Assessment\PublishGradebookResults;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpKernel\Exception\HttpException;

require dirname(__DIR__, 2).'/vendor/autoload.php';
$app = require dirname(__DIR__, 2).'/bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();
set_exception_handler(static function (Throwable $failure): never {
    fwrite(STDERR, $failure->getMessage().PHP_EOL);
    exit(1);
});
$root = getenv('QA_ROOT');
$pg = DB::getDriverName() === 'pgsql';
$socket = $pg ? DB::connection()->getConfig('host') : DB::connection()->getConfig('unix_socket');
if (base_path() !== $root.'/app' || ! app()->environment('testing') || DB::getDatabaseName() !== 'qa_source'
    || $socket !== $root.($pg ? '/socket' : '/socket/mysql.sock')) {
    throw new LogicException('Use the disposable extended rehearsal.');
}

if (($argv[1] ?? null) === 'contender') {
    echo DB::scalar($pg ? 'SELECT pg_backend_pid()' : 'SELECT CONNECTION_ID()'), PHP_EOL;
    flush();
    try {
        app(PublishGradebookResults::class)->run(
            Gradebook::findOrFail($argv[2]),
            User::findOrFail($argv[3]),
        );
        echo 'published', PHP_EOL;
    } catch (HttpException $refusal) {
        echo 'refused '.$refusal->getStatusCode().' '.$refusal->getMessage(), PHP_EOL;
    }
    exit;
}

$officer = User::factory()->create();
$peer = User::factory()->create();
$policy = GradingPolicy::forceCreate([
    'name' => 'QA release contention',
    'version' => 1,
    'rounding_rule' => 'half_up',
]);
$sheet = Enrolment::factory()->create();
$book = Gradebook::forceCreate(['offering_id' => $sheet->offering_id, 'policy_id' => $policy->id]);
$learners = [$sheet->id, Enrolment::factory()->create(['offering_id' => $sheet->offering_id])->id];
foreach ($learners as $index => $learner) {
    Grade::forceCreate([
        'enrolment_id' => $learner,
        'policy_id' => $policy->id,
        'revision' => 1,
        'total_percent' => ['70', '85'][$index],
        'grade' => ['B', 'A'][$index],
        'moderated_by' => $officer->id,
        'moderated_at' => now(),
        'moderation_status' => 'approved',
        'moderation_note' => 'Checked at the desk.',
        'approved_by' => $officer->id,
        'approved_at' => now(),
    ]);
}

$waitQuery = $pg
    ? 'SELECT EXISTS(SELECT 1 FROM pg_locks WHERE pid=? AND NOT granted)'
    : 'SELECT EXISTS(SELECT 1 FROM performance_schema.data_lock_waits w
        JOIN performance_schema.threads t ON t.thread_id=w.requesting_thread_id WHERE t.processlist_id=?)';

// PublishGradebookResults opens its own transaction, which nests here on a savepoint, so the first
// officer's release and the sheet lock it took stay uncommitted while the second connection queues.
DB::beginTransaction();
$held = Gradebook::lockForUpdate()->findOrFail($book->id);
app(PublishGradebookResults::class)->run($held, $officer);
$proc = proc_open([PHP_BINARY, __FILE__, 'contender', $book->id, $peer->id], [1 => ['pipe', 'w']], $pipes);
$pid = (int) fgets($pipes[1]);
$until = microtime(true) + 8;
do {
    $waiting = DB::scalar($waitQuery, [$pid]);
    if (! $waiting) {
        usleep(20000);
    }
} while (! $waiting && microtime(true) < $until);
DB::commit();
$outcome = trim(stream_get_contents($pipes[1]));
fclose($pipes[1]);
$publications = DB::table('gradebook_publications')->where('gradebook_id', $book->id)->get();
$stamps = DB::table('grades')->whereIn('enrolment_id', $learners)->pluck('published_at')->unique();

if (proc_close($proc) !== 0 || ! $waiting) {
    throw new RuntimeException('Expected the second publish to queue on the sheet row lock.');
}
if ($outcome !== 'refused 409 Every approved result is already released.' || $publications->count() !== 1
    || (int) $publications[0]->version !== 1 || (int) $publications[0]->results !== 2
    || $stamps->count() !== 1 || $stamps->first() === null) {
    throw new RuntimeException("The queued publish did not land on the released sheet: $outcome");
}
if (DB::table('gradebook_publications')->where('gradebook_id', $book->id)->where('released_by', $peer->id)->exists()) {
    throw new RuntimeException('The refused officer recorded a publication.');
}

echo "PASS gradebook publish: contender $pid waited on the sheet lock; version 1 over 2 results released once,"
    ." one shared stamp; the queued officer was refused 409.\n";
