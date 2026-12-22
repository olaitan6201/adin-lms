<?php

namespace Tests\Support;

use Illuminate\Support\Facades\Artisan;

/**
 * Running the load the way an operator does, and leaving the stand-in feed down afterwards.
 *
 * The command is the only place that decides an exit code, and a test that called the pipeline service instead
 * would pass while the terminal still lied. The exit and the printed report come back together because every
 * outcome worth checking is a pair: a load that finished quietly and a load that finished short print the same
 * counters, and only the words around them differ.
 */
trait RunsPortalHydration
{
    protected function tearDown(): void
    {
        PortalFeed::disconnect();

        parent::tearDown();
    }

    /**
     * @param  array<string, mixed>  $options
     * @return array{exit: int, output: string}
     */
    protected function hydrate(array $options = []): array
    {
        $exit = Artisan::call('portal:hydrate', $options);

        return ['exit' => $exit, 'output' => Artisan::output()];
    }
}
