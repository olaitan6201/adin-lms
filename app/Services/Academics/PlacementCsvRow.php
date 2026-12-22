<?php

namespace App\Services\Academics;

final readonly class PlacementCsvRow
{
    public const MAX_UPDATE_NUMBER = 999_999_999;

    /** The number of a snapshot whose place in the review sequence the register has yet to choose. */
    public const ALLOCATED = 0;

    public function __construct(
        public string $registrationId,
        public int $updateNumber,
        public string $studentId,
        public string $pathwayId,
        public string $sessionId,
        public string $cohortId,
        public string $programmeLevelId,
        public string $effectiveOn,
    ) {}

    /**
     * A registration as one source states it, with no number of its own: the sequence a placement is reviewed
     * by belongs to the register, so an adapter hands over the tuple and the register gives it its place.
     */
    public static function snapshot(
        string $registrationId,
        string $studentId,
        string $pathwayId,
        string $sessionId,
        string $cohortId,
        string $programmeLevelId,
        string $effectiveOn,
    ): self {
        return new self($registrationId, self::ALLOCATED, $studentId, $pathwayId, $sessionId, $cohortId, $programmeLevelId, $effectiveOn);
    }

    /** The same tuple standing at another place in the sequence, which is how the register numbers a snapshot. */
    public function numbered(int $number): self
    {
        return new self($this->registrationId, $number, $this->studentId, $this->pathwayId,
            $this->sessionId, $this->cohortId, $this->programmeLevelId, $this->effectiveOn);
    }

    public static function validUpdateNumber(int $number): bool
    {
        return $number >= 1 && $number <= self::MAX_UPDATE_NUMBER;
    }

    /**
     * The shape of an institution's own number, which is what one registration and one learner are recorded
     * under however the row arrived — typed at a desk or published beside a standing.
     */
    public static function validIdentity(?string $code): bool
    {
        return $code !== null && preg_match('/\A[a-zA-Z0-9][a-zA-Z0-9_.:-]{0,127}\z/', $code) === 1;
    }

    public function hasCalendarDate(): bool
    {
        return preg_match('/\A([0-9]{4})-([0-9]{2})-([0-9]{2})\z/', $this->effectiveOn, $date) === 1
            && checkdate((int) $date[2], (int) $date[3], (int) $date[1]);
    }
}
