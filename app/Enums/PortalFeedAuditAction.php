<?php

namespace App\Enums;

/**
 * What the institutional portal feed did to a record, kept separate from the desk actions so a reader
 * can tell a person's edit from a replay of the feed.
 */
enum PortalFeedAuditAction: string
{
    /** One entry per target table per run: the feed placed or corrected something there. */
    case Reconciled = 'portal_feed.reconciled';

    /** The feed moved a descriptive value a record already held, which an officer may have set. */
    case Corrected = 'portal_feed.corrected';
}
