<?php

namespace App\Domains\Candidate\Enums;

/**
 * The kinds of section a CV can hold in the step-based builder (Module 4).
 *
 * `content` on a section is a free-form JSON payload whose shape depends on the
 * type (e.g. `experience` is a list of roles with bullet points); the API keeps
 * it flexible so templates can render each type as they see fit.
 */
enum CvSectionType: string
{
    case Summary = 'summary';
    case Experience = 'experience';
    case Education = 'education';
    case Skills = 'skills';
    case Certifications = 'certifications';
    case Projects = 'projects';
    case Languages = 'languages';
    case References = 'references';
    case Custom = 'custom';

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_map(fn (self $t) => $t->value, self::cases());
    }
}
