<?php

namespace App\Services\Roster;

use App\Enums\EnrolmentStatus;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use SplFileObject;

final class ImportRosterFile
{
    /** The header this parser requires, published so a desk can hand out the feed it will accept. */
    public const HEADER = ['student_id', 'offering_id', 'status', 'revision'];

    /**
     * The same feed narrowed to one offering, which is what a registrar exports per course and the
     * delivery desk imports against the offering its operator picked. The offering column is absent
     * because the bound offering supplies it.
     */
    public const SCOPED_HEADER = ['student_id', 'status', 'revision'];

    /**
     * @param  string|null  $offering  the external offering reference every row is bound to
     */
    public function import(string $path, ?string $offering = null): int
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new DomainException('Provide a readable local CSV file.');
        }

        $file = new SplFileObject($path, 'r');
        $wide = $this->shape($file->fgetcsv(',', '"', ''), $offering);

        return DB::transaction(function () use ($file, $offering, $wide): int {
            $changed = 0;
            $record = 1;
            while (! $file->eof()) {
                $row = $file->fgetcsv(',', '"', '');
                $record++;
                if ($row === [null] || $row === false) {
                    continue;
                }

                [$student, $reference, $status, $revision] = $this->entry($row, $record, $wide, $offering);
                $changed += (int) $this->apply($student, $reference, $status, $revision, $record);
            }

            return $changed;
        });
    }

    /**
     * Which feed shape the file carries. A bound import also takes the institution-wide header, so a
     * registrar export that repeats its offering column still replays.
     *
     * @param  list<string>|false  $header
     */
    private function shape(array|false $header, ?string $offering): bool
    {
        if ($header === self::HEADER) {
            return true;
        }

        if ($header === self::SCOPED_HEADER && $offering !== null) {
            return false;
        }

        $accepted = $offering === null
            ? [implode(',', self::HEADER)]
            : [implode(',', self::SCOPED_HEADER), implode(',', self::HEADER)];

        throw new DomainException('Expected CSV header: '.implode(' or ', $accepted).'.');
    }

    /**
     * One row as the four values the reconciliation needs, with the bound offering filling the column
     * a per-offering feed leaves out.
     *
     * @param  list<string>  $row
     * @return array{0: string, 1: string, 2: EnrolmentStatus, 3: int}
     */
    private function entry(array $row, int $record, bool $wide, ?string $offering): array
    {
        if (count($row) !== ($wide ? 4 : 3) || ! $this->validId($row[0]) || ($wide && ! $this->validId($row[1]))) {
            throw new DomainException("Record {$record}: expected ".($wide ? 'four' : 'three').' fields and valid identifiers.');
        }

        $reference = $wide ? $row[1] : (string) $offering;
        if ($offering !== null && $reference !== $offering) {
            throw new DomainException("Record {$record}: names {$reference} while this import is bound to {$offering}.");
        }

        $status = EnrolmentStatus::tryFrom($wide ? $row[2] : $row[1]);
        $revision = $wide ? $row[3] : $row[2];
        if (! $status || ! preg_match('/^[1-9][0-9]{0,8}$/D', $revision)) {
            throw new DomainException("Record {$record}: invalid status or revision.");
        }

        return [$row[0], $reference, $status, (int) $revision];
    }

    private function validId(string $value): bool
    {
        return (bool) preg_match('/^[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,127}$/D', $value);
    }

    private function apply(string $student, string $offering, EnrolmentStatus $status, int $revision, int $record): bool
    {
        $receivedAt = now();
        $timestamps = ['created_at' => $receivedAt, 'updated_at' => $receivedAt];
        DB::table('students')->insertOrIgnore(['id' => (string) Str::uuid7(), 'external_student_id' => $student] + $timestamps);
        $studentId = DB::table('students')->where('external_student_id', $student)->lockForUpdate()->firstOrFail()->id;
        DB::table('offerings')->insertOrIgnore(['id' => (string) Str::uuid7(), 'external_offering_id' => $offering] + $timestamps);
        $offeringId = DB::table('offerings')->where('external_offering_id', $offering)->lockForUpdate()->firstOrFail()->id;
        $key = ['student_id' => $studentId, 'offering_id' => $offeringId];
        $query = DB::table('enrolments')->where($key);
        $current = $query->lockForUpdate()->first();
        if ($current && $current->source_revision >= $revision) {
            if ((int) $current->source_revision === $revision && $current->status !== $status->value) {
                throw new DomainException("Record {$record}: conflicting status at the same revision.");
            }

            return false;
        }

        $values = ['status' => $status->value, 'source_revision' => $revision];
        $id = $current->id ?? (string) Str::uuid7();
        if ($current) {
            $query->update($values + ['updated_at' => $receivedAt]);
        } else {
            DB::table('enrolments')->insert(['id' => $id] + $key + $values + $timestamps);
        }

        if ($status === EnrolmentStatus::Registered) {
            RegistrationInterval::observe($id, $current, $revision, $receivedAt);
        }

        return true;
    }
}
