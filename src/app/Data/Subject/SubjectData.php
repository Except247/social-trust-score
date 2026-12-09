<?php

namespace App\Data\Subject;

final readonly class SubjectData
{
    /**
     * @param list<SubjectOfficialSourceData> $officialSources
     */
    public function __construct(
        public int $id,
        public string $name,
        public array $officialSources,
    ) {}
}
