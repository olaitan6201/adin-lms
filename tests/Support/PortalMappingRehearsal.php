<?php

namespace Tests\Support;

use App\Services\Integrations\PortalStudent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

final class PortalMappingRehearsal
{
    /**
     * @param  list<array{issuer: string, subject: string, student_code: string, user_id: string}>  $approved
     * @param  list<array{issuer: string, subject: string, student_code: string, user_id: string}>  $candidate
     * @return array{matched: int, missing: int, duplicate: int, conflict: int, unexpected: int}
     */
    public function reconcile(array $approved, array $candidate): array
    {
        $counts = ['matched' => 0, 'missing' => 0, 'duplicate' => 0, 'conflict' => 0, 'unexpected' => count($candidate)];
        $previous = config('student-sso.mappings');

        try {
            config(['student-sso.mappings' => $candidate]);
            $resolver = app(PortalStudent::class);

            foreach ($approved as $expected) {
                $rows = count(array_filter($candidate, static fn (mixed $row): bool => is_array($row)
                    && ($row['issuer'] ?? null) === $expected['issuer']
                    && ($row['subject'] ?? null) === $expected['subject']));
                $counts['unexpected'] -= $rows;

                try {
                    $user = $resolver->resolve($expected['issuer'], $expected['subject']);
                } catch (HttpExceptionInterface $exception) {
                    if ($exception->getStatusCode() !== 403) {
                        throw $exception;
                    }

                    $user = null;
                }

                $outcome = match (true) {
                    $rows === 0 => 'missing',
                    $rows > 1 => 'duplicate',
                    $user === null,
                    $user->getKey() !== $expected['user_id'],
                    $user->student()->value('external_student_id') !== $expected['student_code'] => 'conflict',
                    default => 'matched',
                };
                $counts[$outcome]++;
            }

            return $counts;
        } finally {
            config(['student-sso.mappings' => $previous]);
        }
    }
}
