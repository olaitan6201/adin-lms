<?php

namespace App\Services\Admin;

/**
 * Authoring completeness for one offering, derived from the lesson and resource rows the desk
 * already holds so the checklist cannot disagree with the tables above it.
 */
final class ContentAuthoringChecks
{
    /**
     * @param  list<array<string, mixed>>  $lessons
     * @param  list<array<string, mixed>>  $resources
     * @return list<array{label: string, value: string, attention: bool}>
     */
    public function rows(array $lessons, array $resources): array
    {
        $count = count($lessons);
        $published = count(array_filter($lessons, fn (array $row): bool => $row['published']));
        $objectives = count(array_filter($lessons, fn (array $row): bool => filled($row['objectives'])));
        $tracked = count(array_filter($lessons, fn (array $row): bool => $row['completion'] > 0));
        $scheduled = count(array_filter($lessons, fn (array $row): bool => $row['opensAt'] !== null || $row['closesAt'] !== null));
        $files = count(array_filter($resources, fn (array $row): bool => ! in_array($row['type'], ['Link', 'Text'], true)));
        $revised = count(array_filter($resources, fn (array $row): bool => $row['revisions'] > 1));
        $restricted = count(array_filter($resources, fn (array $row): bool => $row['state'] === 'restricted'));

        return [
            $this->check('Topic lessons', "{$count} in the register", $count === 0),
            $this->check('Published lessons', "{$published} of {$count} published", $published < $count),
            $this->check('Lessons with objectives', "{$objectives} of {$count} written", $objectives < $count),
            $this->check('Release windows', "{$scheduled} of {$count} scheduled", false),
            $this->check('Learner progress recorded', "{$tracked} of {$count} lessons started", $count > 0 && $tracked === 0),
            $this->check('Attached resources', count($resources).' in the register', $resources === []),
            $this->check('Resources with a file', "{$files} of ".count($resources).' carry a file', $files === 0),
            $this->check('Revised resources', "{$revised} of ".count($resources).' have more than one revision', false),
            $this->check('Restricted resources', "{$restricted} withheld from learners", $restricted > 0),
        ];
    }

    /** @return array{label: string, value: string, attention: bool} */
    private function check(string $label, string $value, bool $attention): array
    {
        return ['label' => $label, 'value' => $value, 'attention' => $attention];
    }
}
