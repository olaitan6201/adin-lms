<?php

namespace App\Enums;

/**
 * Who may browse a question bank: examinations officers only, or the lecturer who teaches the course.
 */
enum QuestionBankAccess: string
{
    case Open = 'open';
    case Restricted = 'restricted';
}
