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

        if ($name === '') {
            throw new InvalidArgumentException(
                'Subject name cannot be empty.',
            );
        }

        $normalizedName = $this->normalizeName($name);

        return Subject::query()->firstOrCreate(
            [
                'normalized_name' => $normalizedName,
            ],
            [
                'name' => $name,
            ],
        );
    }

    private function normalizeName(string $name): string
    {
        return mb_strtolower($name);
    }
}
