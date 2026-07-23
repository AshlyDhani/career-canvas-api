<?php

namespace App\Domains\Admin\Enums;

/** Stream D — what a moderation-queue item is about (Module 12). */
enum ModerationType: string
{
    case EmployerVerification = 'employer_verification';
    case JobPost = 'job_post';
    case JobReport = 'job_report';
    case Application = 'application';

    /** @return array<int, string> */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
