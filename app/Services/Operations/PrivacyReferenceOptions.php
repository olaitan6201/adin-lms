<?php

namespace App\Services\Operations;

use App\Models\PrivacyApprovalReceipt;
use App\Models\User;
use App\Services\Lookups\LikeSearch;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\Exists;

/**
 * Scoped search results for the data-protection desk: the accounts an officer may name as a case
 * subject and the approval receipts that officer is still allowed to execute. The institution grants
 * the desk its authority, so an officer acting outside an institution-scoped privacy mandate reaches
 * neither the search nor the action, and the account scope below is the one predicate both use.
 */
final class PrivacyReferenceOptions
{
    private const LIMIT = 20;

    /**
     * Revalidate a submitted account reference with the same scope the search results offer.
     */
    public static function subjectRule(User $actor): Exists
    {
        return Rule::exists(User::class, 'id')->whereNot('id', $actor->id);
    }

    /**
     * The accounts this officer may name: every account in the institution but their own.
     */
    public static function namedAccounts(User $actor): Builder
    {
        return User::query()->whereKeyNot($actor->id);
    }

    /**
     * Would the account search have listed this reference? Guards every action that names an account.
     */
    public static function offers(User $actor, string $accountId): bool
    {
        return self::namedAccounts($actor)->whereKey($accountId)->exists();
    }

    /**
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function subjects(User $actor, string $query): array
    {
        return self::namedAccounts($actor)
            ->where(function (Builder $builder) use ($query): void {
                LikeSearch::contains($builder, 'full_name', $query);
                LikeSearch::contains($builder, 'email', $query, or: true);
            })
            ->orderBy('full_name')
            ->limit(self::LIMIT)
            ->get(['id', 'full_name', 'email', 'status'])
            ->map(fn (User $account): array => [
                'value' => $account->id,
                'label' => $account->full_name,
                'description' => trim($account->email.' · '.Str::headline($account->status->value), ' ·'),
            ])
            ->all();
    }

    /**
     * Shape the receipts an officer may execute. An unrecognised scope is left out so the desk never
     * offers a receipt the execution guard would refuse.
     *
     * @param  Collection<int, PrivacyApprovalReceipt>  $receipts
     * @return list<array{value: string, label: string, description: string|null}>
     */
    public function approvals(Collection $receipts, string $query): array
    {
        $options = $receipts->map(fn (PrivacyApprovalReceipt $receipt): ?array => $this->approval($receipt))
            ->filter()
            ->values();

        if ($query === '') {
            return $options->all();
        }

        $term = Str::lower($query);

        return $options->filter(fn (array $option): bool => Str::contains(
            Str::lower($option['label'].' '.$option['description']),
            $term,
        ))->values()->all();
    }

    /**
     * @return array{value: string, label: string, description: string|null}|null
     */
    private function approval(PrivacyApprovalReceipt $receipt): ?array
    {
        $operation = PrivacyOperationLabels::find((string) $receipt->operation);
        $reference = (string) $receipt->reference;

        if ($operation === null || $reference === '') {
            return null;
        }

        return [
            'value' => $receipt->id,
            'label' => $operation.' · '.$reference,
            'description' => $this->approvalDetail($receipt),
        ];
    }

    private function approvalDetail(PrivacyApprovalReceipt $receipt): string
    {
        $approver = $receipt->recorder?->full_name ?? 'another officer';

        return 'Recorded by '.$approver.' · '.$receipt->recorded_at->diffForHumans();
    }
}
