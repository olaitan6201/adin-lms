<?php

namespace App\Policies;

use App\Enums\AccountStatus;
use App\Enums\PermissionCode;
use App\Models\Offering;
use App\Models\User;
use App\Services\Academics\DeliveryLinkOfferings;
use App\Services\Authority\ScopedAuthority;
use Illuminate\Auth\Access\Response;

class OfferingPolicy
{
    public function __construct(private readonly ScopedAuthority $authority) {}

    public function viewRoster(User $user, Offering $offering): bool
    {
        return $this->authority->rosterAllows($user, $offering);
    }

    /** Hand intake is an institution delivery duty: a scoped operator may not invent a new offering. */
    public function create(User $user): bool
    {
        return $this->managesOfferings($user);
    }

    /** The registrar roster feed is consumed by the same officers who register offerings. */
    public function importRoster(User $user): bool
    {
        return $this->managesOfferings($user);
    }

    /**
     * A structure copy writes an entire teaching skeleton into one offering, so it stays an
     * institution delivery duty. Which offering may receive a copy is a data question, answered by
     * DeliveryCopy::into(), so the failure is reported as a validation error rather than a 403.
     */
    public function copyStructure(User $user, Offering $offering): bool
    {
        return $this->managesOfferings($user);
    }

    public function manageDeliveryLinks(User $user, ?Offering $offering = null): bool|Response
    {
        if (! $this->managesOfferings($user)) {
            return false;
        }

        if ($offering !== null && ! DeliveryLinkOfferings::supports($offering)) {
            return Response::denyAsNotFound();
        }

        return true;
    }

    /** Delivery authority only counts while the account itself is active. */
    private function managesOfferings(User $user): bool
    {
        return $this->authority->institutionAllows($user, PermissionCode::OfferingsManage)
            && User::query()->whereKey($user->id)->where('status', AccountStatus::Active)->exists();
    }
}
