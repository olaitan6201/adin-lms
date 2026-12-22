<?php

namespace App\Services\Portal;

use RuntimeException;
use Throwable;

/**
 * The portal connection itself would not answer, raised before any query ran.
 *
 * A server that refuses a connection says so at the open, and the error it raises carries no connection name to
 * reason from — so a load that caught it raw could not tell a feed that never answered from a defect that broke on
 * the registers, and would blame whichever it guessed at. The reader is the only thing that dials the portal, so it
 * is the place that can say whose refusal this is.
 */
final class PortalFeedUnreadable extends RuntimeException
{
    public function __construct(
        public readonly string $connection,
        string $reason,
        Throwable $refused,
    ) {
        parent::__construct($reason, 0, $refused);
    }
}
