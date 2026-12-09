<?php

declare(strict_types=1);

namespace App\Domain\Claims\Enums;

enum ClaimVerdict: string
{
    case Confirmed = 'confirmed';
    case Refuted = 'refuted';
    case Unresolved = 'unresolved';
}
