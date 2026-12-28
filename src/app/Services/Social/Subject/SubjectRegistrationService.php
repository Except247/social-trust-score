<?php

declare(strict_types=1);

namespace App\Services\Social\Subject;

use App\Models\Subject;
use InvalidArgumentException;

final readonly class SubjectRegistrationService
{
    public function register(string $subjectName): Subject
    {
        $name = trim($subjectName);

        $normalizedName = $this->normalizeName($name);

        return Subject::query()->sharedLock()->firstOrCreate(
            [
                'normalized_name' => $normalizedName,
            ],
            [
                'name' => $name,
            ],
        );
    }

    public function normalizeName(string $name): string
    {
        $name = trim($name);
        if ($name === '') {
            throw new InvalidArgumentException('Subject name cannot be empty.');
        }

        return mb_strtolower($name);
    }
}
