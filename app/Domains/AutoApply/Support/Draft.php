<?php

namespace App\Domains\AutoApply\Support;

/** What the writer made of one advert for one person. */
final class Draft
{
    /**
     * @param  string  $coverBody  new contents for the cover letter's `<body>`
     * @param  array<int, array{find: string, replace: string}>  $cvEdits
     * @param  array<int, string>  $warnings  what the person must know or do themselves
     */
    public function __construct(
        public readonly bool $relevant,
        public readonly string $reason = '',
        public readonly ?string $toEmail = null,
        public readonly string $subject = '',
        public readonly string $body = '',
        public readonly string $coverBody = '',
        public readonly array $cvEdits = [],
        public readonly array $warnings = [],
        public readonly ?string $model = null,
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
    ) {}
}
