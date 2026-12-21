<?php

namespace App\Enums;

/**
 * How far one portal feed run got through the view it read, written by the feed and read by an operator.
 *
 * The words describe the load, not the data: a run is Completed when it carried away every row its own
 * snapshot held and the publisher did not move underneath it. A capped load is Partial even when every row it
 * meant to read arrived, because the operator asked for less than the portal publishes and a receipt that
 * called that complete would make a sample read as a population. Refused rows are counted on the run rather
 * than deciding its outcome, because a withdrawn record the registers cannot hold is a correct reading of the
 * feed, not a load that failed to finish.
 */
enum PortalFeedOutcome: string
{
    /** The walk is open and has not reported an end, which is also what an interrupted process leaves behind. */
    case Running = 'running';

    /** Every row the snapshot held was carried away and the publisher stood still. */
    case Completed = 'completed';

    /** The load is short: capped by the operator, or missing rows the seal says the view held. */
    case Partial = 'partial';

    /** The walk did not finish, so the batches it committed are the whole of what the LMS has. */
    case Failed = 'failed';
}
