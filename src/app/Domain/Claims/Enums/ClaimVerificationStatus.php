<?php

declare(strict_types=1);

namespace App\Domain\Claims\Enums;

enum ClaimVerificationStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Completed = 'completed';
    case Failed = 'failed';

    public function isFinished(): bool
    {
        return match ($this) {
            self::Completed,
            self::Failed => true,

            self::Pending,
            self::Processing => false,
        };
    }
}
