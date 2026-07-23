<?php

namespace App\Domains\Candidate\Enums;

/**
 * Category of an uploaded document stored on the private disk (Module 3).
 */
enum DocumentType: string
{
    case CvUpload = 'cv_upload';
    case CoverLetter = 'cover_letter';
    case Certificate = 'certificate';
    case Other = 'other';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
