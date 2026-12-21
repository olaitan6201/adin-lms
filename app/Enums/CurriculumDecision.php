<?php

namespace App\Enums;

enum CurriculumDecision: string
{
    case Review = 'review';
    case Approve = 'approve';

    public function gate(): string
    {
        return $this === self::Review ? 'edit-academic-core' : 'approve-academic-core';
    }

    public function sourceStatus(): CurriculumStatus
    {
        return $this === self::Review ? CurriculumStatus::Draft : CurriculumStatus::Reviewed;
    }

    public function to(): CurriculumStatus
    {
        return $this === self::Review ? CurriculumStatus::Reviewed : CurriculumStatus::Approved;
    }
}
