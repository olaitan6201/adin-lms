<?php

namespace App\Services\Learning;

use App\Enums\ContentUploadAction;
use App\Enums\UploadRuleGroup;
use App\Enums\UploadValidationMode;
use App\Models\AuditLog;
use App\Models\SystemConfiguration;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Institution upload allow-list: the persisted set of file types a resource revision may carry.
 * RevisionWriter asks this service before any file is written to private storage, so a type that
 * is not admitted never reaches a disk, and the rejection is audited outside the write transaction.
 */
final class UploadAllowList
{
    public const KEY = 'content.upload_allow_list';

    /** The size ceiling RevisionRequest applies to a material file, in mebibytes. */
    public const MAX_SIZE_MIB = 50;

    public function __construct(private ResourceFileFormat $format) {}

    /** @return list<array{group: string, label: string, extensions: list<string>, accepted: string, checks: list<array{mode: string, label: string}>}> */
    public function rows(): array
    {
        $saved = $this->saved();

        return array_map(function (UploadRuleGroup $group) use ($saved): array {
            $extensions = $saved[$group->value];

            return [
                'group' => $group->value,
                'label' => $group->label(),
                'extensions' => $extensions,
                'accepted' => $this->accepted($group, $extensions),
                'checks' => $this->checks($group, $extensions),
            ];
        }, UploadRuleGroup::cases());
    }

    /** @return list<string> */
    public function allowed(): array
    {
        return array_values(array_unique(array_merge(
            ...array_map(fn (array $extensions): array => $extensions, array_values($this->saved())),
        )));
    }

    /** @param list<array{group: string, extensions: list<string>}> $groups */
    public function save(User $actor, array $groups): void
    {
        $value = ['groups' => $this->normalise($groups)];

        DB::transaction(function () use ($actor, $value): void {
            $before = $this->saved();
            SystemConfiguration::unguarded(fn () => SystemConfiguration::updateOrCreate(
                ['key' => self::KEY],
                ['value' => $value, 'updated_by' => $actor->id],
            ));
            AuditLog::forceCreate([
                'actor_id' => $actor->id,
                'subject_key' => self::KEY,
                'action' => ContentUploadAction::AllowListSaved->value,
                'occurred_at' => now(),
                'details' => ['before' => $before, 'after' => $value['groups']],
            ]);
        }, 3);
    }

    /** Rejects a file outside the allow-list before storage, and records the security event. */
    public function guard(UploadedFile $upload, string $subjectKey, User $actor): void
    {
        $extension = strtolower($upload->getClientOriginalExtension());
        $reason = match (true) {
            $extension === '' => 'missing-extension',
            in_array($extension, UploadRuleGroup::NEVER, true) => 'executable-type',
            ! in_array($extension, $this->allowed(), true) => 'outside-allow-list',
            default => null,
        };

        if ($reason === null) {
            return;
        }

        AuditLog::forceCreate([
            'actor_id' => $actor->id,
            'subject_key' => $subjectKey,
            'action' => ContentUploadAction::UploadRejected->value,
            'occurred_at' => now(),
            'details' => ['reason' => $reason, 'extension' => $extension, 'filename' => mb_substr($upload->getClientOriginalName(), 0, 191)],
        ]);

        throw ValidationException::withMessages([
            'file' => 'This file type is not on the institution upload allow-list.',
        ]);
    }

    /** @return array<string, list<string>> */
    private function saved(): array
    {
        $stored = SystemConfiguration::query()->where('key', self::KEY)->first()?->value['groups'] ?? [];
        $saved = [];

        foreach (UploadRuleGroup::cases() as $group) {
            $extensions = $stored[$group->value] ?? $group->extensions();
            $saved[$group->value] = array_values(array_filter(
                is_array($extensions) ? $extensions : [],
                fn (string $ext): bool => $this->format->accepts($ext) && ! in_array($ext, UploadRuleGroup::NEVER, true),
            ));
        }

        return $saved;
    }

    /** @param list<string> $extensions @return list<array{mode: string, label: string}> */
    private function checks(UploadRuleGroup $group, array $extensions): array
    {
        $modes = $extensions === []
            ? [$group->admitsLinks() ? UploadValidationMode::LinkScheme : UploadValidationMode::Unsupported]
            : array_map(fn (string $ext): UploadValidationMode => $this->format->validationFor($ext), $extensions);

        return $this->distinct($modes);
    }

    /** @param list<UploadValidationMode> $modes @return list<array{mode: string, label: string}> */
    private function distinct(array $modes): array
    {
        $values = array_values(array_unique(array_map(fn (UploadValidationMode $mode): string => $mode->value, $modes)));
        sort($values);

        return array_map(
            fn (string $mode): array => [
                'mode' => $mode,
                'label' => UploadValidationMode::from($mode)->label(),
            ],
            $values,
        );
    }

    /** @param list<string> $extensions */
    private function accepted(UploadRuleGroup $group, array $extensions): string
    {
        if ($extensions !== []) {
            return implode(', ', array_map(fn (string $ext): string => mb_strtoupper($ext), $extensions));
        }

        return $group->admitsLinks() ? 'External https link' : 'None admitted';
    }

    /**
     * @param  list<array{group: string, extensions: list<string>}>  $groups
     * @return array<string, list<string>>
     */
    private function normalise(array $groups): array
    {
        $normalised = [];

        foreach (UploadRuleGroup::cases() as $group) {
            $submitted = array_filter(array_map(
                fn (string $ext): string => strtolower(trim($ext)),
                $this->extensionsFor($groups, $group),
            ), fn (string $ext): bool => $ext !== '');

            if ($group === UploadRuleGroup::LinksAndEmbeds) {
                $normalised[$group->value] = [];

                continue;
            }

            $normalised[$group->value] = array_values(array_unique($submitted));
        }

        return $normalised;
    }

    /** @param list<array{group: string, extensions: list<string>}> $groups @return list<string> */
    private function extensionsFor(array $groups, UploadRuleGroup $group): array
    {
        foreach ($groups as $row) {
            if (($row['group'] ?? null) === $group->value) {
                return $row['extensions'];
            }
        }

        return $group->extensions();
    }
}
