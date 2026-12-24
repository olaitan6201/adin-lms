<?php

namespace App\Enums;

/**
 * Audit outcomes for course delivery writes made from the admin delivery desk.
 */
enum OfferingAuditAction: string
{
    case OfferingCreated = 'delivery.offering.created';
    case StructureCopied = 'delivery.structure.copied';
    case AllocationUpdated = 'delivery.allocation.updated';

    /** Published is the wire value the existing activity ledger already uses for this decision. */
    case OfferingPublished = 'delivery.offering.published';
    case OfferingUnpublished = 'delivery.offering.unpublished';
    case OfferingArchived = 'delivery.offering.archived';

    /** Shared with the registrar feed importer: the wire value of existing reconciliation rows. */
    case RosterFeedReconciled = 'feed.reconciled';
}
