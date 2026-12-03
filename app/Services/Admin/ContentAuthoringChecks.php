<?php

namespace App\Services\Admin;

use Illuminate\Support\Str;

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
    public function rows(array $lessons, array $resources, bool $catalogued): array
    {
        $count = count($lessons);
        $published = count(array_filter($lessons, fn (array $row): bool => $row['published']));
        $objectives = count(array_filter($lessons, fn (array $row): bool => filled($row['objectives'])));
        $tracked = count(array_filter($lessons, fn (array $row): bool => $row['completion'] > 0));
        $scheduled = count(array_filter($lessons, fn (array $row): bool => $row['opensAt'] !== null || $row['closesAt'] !== null));
        $files = count(array_filter($resources, fn (array $row): bool => ! in_array($row['type'], ['Link', 'Text'], true)));
        $revised = count(array_filter($resources, fn (array $row): bool => $row['revisions'] > 1));
        $restricted = count(array_filter($resources, fn (array $row): bool => $row['state'] === 'restricted'));
        $manuscripts = $this->withSection($lessons, ['worked example', 'practical exercise', 'revision questions', 'reading list', 'summary']);
        $worked = $this->withSection($lessons, ['worked example']);
        $practical = $this->withSection($lessons, ['practical exercise']);
        $revision = $this->withSection($lessons, ['revision questions']);
        $references = $this->withSection($lessons, ['reading list', 'summary']);
        $activities = count(array_filter($lessons, fn (array $row): bool => $row['activity'] !== null));
        $quizzes = array_sum(array_column($lessons, 'quizzes'));

        return [
            $this->check('Course overview', $catalogued ? 'Linked to the catalogue course' : 'No catalogue course linked', ! $catalogued),
            $this->check('Topic lessons', "{$count} in the register", $count === 0),
            $this->check('Published lessons', "{$published} of {$count} published", $published < $count),
            $this->check('Lessons with objectives', "{$objectives} of {$count} written", $objectives < $count),
            $this->check('Release windows', "{$scheduled} of {$count} scheduled", false),
            $this->check('Learner progress recorded', "{$tracked} of {$count} lessons started", $count > 0 && $tracked === 0),
            $this->check('Attached resources', count($resources).' in the register', $resources === []),
            $this->check('Resources with a file', "{$files} of ".count($resources).' carry a file', $files === 0),
            $this->check('Revised resources', "{$revised} of ".count($resources).' have more than one revision', false),
            $this->check('Restricted resources', "{$restricted} withheld from learners", $restricted > 0),
            $this->check('Chapter manuscripts', "{$manuscripts} of {$count} drafted", $count > 0 && $manuscripts === 0),
            $this->check('Worked examples', "{$worked} of {$count} chapters include one", $count > 0 && $worked === 0),
            $this->check('Practical examples', "{$practical} of {$count} chapters include one", $count > 0 && $practical === 0),
            $this->check('Exercises and revision questions', "{$revision} of {$count} chapters include them", $count > 0 && $revision === 0),
            $this->check('Activities', "{$activities} ".Str::plural('activity', $activities), false),
            $this->check('Quizzes', "{$quizzes} ".Str::plural('quiz', $quizzes), false),
            $this->check('Summary and references', "{$references} of {$count} chapters include them", $count > 0 && $references === 0),
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $lessons
     * @param  list<string>  $sections
     */
    private function withSection(array $lessons, array $sections): int
    {
        return count(array_filter($lessons, fn (array $row): bool => $this->hasSection($row['objectives'], $sections)));
    }

    /** @param  list<string>  $sections */
    private function hasSection(mixed $body, array $sections): bool
    {
        if (! is_string($body) || $body === '') {
            return false;
        }

        foreach ($sections as $section) {
            if (preg_match('/^#{1,6}\s*'.preg_quote($section, '/').'\b/mi', $body) === 1) {
                return true;
            }
        }

        return false;
    }

    /** @return array{label: string, value: string, attention: bool} */
    private function check(string $label, string $value, bool $attention): array
    {
        return ['label' => $label, 'value' => $value, 'attention' => $attention];
    }
}
