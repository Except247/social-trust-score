<?php

namespace App\Data\Subject;

use DateTimeInterface;

final readonly class SubjectOfficialSourceData
{
    public function __construct(
        public int $id,
        public string $url,
        public ?DateTimeInterface $lastAnalyzedAt,
    ) {}
}
