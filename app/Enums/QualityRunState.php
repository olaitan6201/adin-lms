<?php

namespace App\Enums;

/**
 * Lifecycle of a persisted compliance run. `running` is committed before the checks are
 * written, so an interrupted run stays visible as evidence that a run was started.
 */
enum QualityRunState: string
{
    case Running = 'running';
    case Completed = 'completed';
}
