<?php

namespace App\Services\Operations;

use App\Enums\Assessment\QuestionKind;

final class NativeQuestionRules
{
    public static function banks(mixed $banks): void
    {
        NativeRules::rows($banks, 20);
        $topics = [];
        $total = 0;
        foreach ($banks as $bank) {
            NativeRules::fields($bank, ['topic', 'questions']);
            NativeRules::string($bank['topic'], 191);
            $topic = mb_strtolower($bank['topic']);
            NativeRules::check(! isset($topics[$topic]), 'Repeated bank topic.');
            $topics[$topic] = true;
            NativeRules::rows($bank['questions'], 100);
            foreach ($bank['questions'] as $versions) {
                NativeRules::rows($versions, 20, 1);
                $previous = 0;
                foreach ($versions as $version) {
                    NativeRules::check(++$total <= 300);
                    NativeRules::fields($version, ['revision', 'kind', 'prompt', 'options', 'key']);
                    NativeRules::check(is_int($version['revision']) && $version['revision'] > $previous && $version['revision'] <= 2147483647);
                    $previous = $version['revision'];
                    NativeRules::string($version['prompt'], 12000);
                    NativeRules::check(is_string($version['kind']) && ($kind = QuestionKind::tryFrom($version['kind'])) !== null);
                    $options = $version['options'] ?? [];
                    NativeRules::rows($options, 100, $kind->hasChoices() ? 2 : 0);
                    foreach ($options as $option) {
                        NativeRules::string($option, 5000);
                    }

                    if ($version['key'] !== null || $kind->isObjective()) {
                        $key = $version['key'] ?? [];

                        if ($kind === QuestionKind::Matching && isset($key['matching'])) {
                            NativeRules::fields($key, ['accepted', 'matching']);
                            NativeRules::check($key['accepted'] === []);
                            self::matching($key['matching']);

                            continue;
                        }

                        if (isset($key['gaps'])) {
                            NativeRules::fields($key, self::shape($key, 'gaps'));
                            self::gaps($key['gaps'], (string) $version['prompt']);
                            self::guide($key);

                            continue;
                        }

                        NativeRules::fields($key, self::shape($key, 'accepted'));
                        NativeRules::rows($key['accepted'], 100, $kind->isObjective() ? 1 : 0);
                        foreach ($key['accepted'] as $answer) {
                            if ($answer !== null || $kind->isObjective()) {
                                NativeRules::string($answer, 5000);
                            }

                            NativeRules::check(! $kind->hasChoices() || in_array($answer, $options, true));
                        }

                        self::guide($key);
                    }
                }
            }
        }
    }

    /**
     * The keys a stored marking key may carry: the answer field its kind writes, plus whichever guide
     * fields the row has. A package exported before the guide grew keywords stays importable.
     *
     * @param  array<string, mixed>  $key
     * @return list<string>
     */
    private static function shape(array $key, string $answers): array
    {
        $fields = [$answers];

        foreach (['guide', 'keywords'] as $optional) {
            if (array_key_exists($optional, $key)) {
                $fields[] = $optional;
            }
        }

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $key
     */
    private static function guide(array $key): void
    {
        if (array_key_exists('guide', $key)) {
            NativeRules::check(is_string($key['guide']) && mb_strlen($key['guide']) <= 5000 && ! str_contains($key['guide'], "\0"));
        }

        if (! array_key_exists('keywords', $key)) {
            return;
        }

        NativeRules::rows($key['keywords'], 20);
        foreach ($key['keywords'] as $keyword) {
            NativeRules::string($keyword, 191);
        }
    }

    /**
     * One accepted-answer list per gap, lettered the way the prompt marks them.
     */
    private static function gaps(mixed $gaps, string $prompt): void
    {
        NativeRules::check(is_array($gaps) && array_is_list($gaps) && $gaps !== [] && count($gaps) <= 10);
        preg_match_all('/\{\{([a-z])\}\}/', $prompt, $declared);

        foreach ($gaps as $index => $gap) {
            $letter = chr(ord('a') + $index);
            NativeRules::check(
                is_array($gap) && ! array_diff(array_keys($gap), ['slot', 'accepted'])
                && ($gap['slot'] ?? null) === $letter
                && in_array($letter, $declared[1], true),
            );
            NativeRules::rows($gap['accepted'] ?? null, 10, 1);
            foreach (($gap['accepted'] ?? []) as $answer) {
                NativeRules::string($answer, 191);
            }
        }
    }

    private static function matching(mixed $matching): void
    {
        NativeRules::fields($matching, ['left', 'right', 'pairs']);
        $ids = [];
        foreach (['left', 'right'] as $side) {
            NativeRules::rows($matching[$side], 20, 2);
            foreach ($matching[$side] as $row) {
                NativeRules::fields($row, ['id', 'label']);
                NativeRules::string($row['label'], 5000);
                NativeRules::check(is_string($row['id']) && preg_match('/^'.$side.'-[1-9][0-9]?$/D', $row['id']) && ! isset($ids[$side][$row['id']]));
                $ids[$side][$row['id']] = true;
            }
        }

        $pairs = $matching['pairs'];
        NativeRules::check(is_array($pairs) && count($pairs) === count($ids['left']) && count($pairs) === count($ids['right']));
        foreach ($pairs as $left => $right) {
            NativeRules::check(is_string($right) && isset($ids['left'][$left], $ids['right'][$right]));
            unset($ids['right'][$right]);
        }
    }
}
