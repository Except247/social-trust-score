<?php

declare(strict_types=1);

namespace App\Domain\Claims\Enums;

enum ClaimEvidenceRelation: string
{
    case Supports = 'supports';
    case Contradicts = 'contradicts';
    case Insufficient = 'insufficient';
}
