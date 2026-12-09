<?php

declare(strict_types=1);

namespace App\Domain\Claims\Enums;

enum ClaimEvidenceAggregationReason: string
{
    case NoEvidence = 'no_evidence';
    case InsufficientEvidence = 'insufficient_evidence';
    case SupportingEvidence = 'supporting_evidence';
    case ContradictingEvidence = 'contradicting_evidence';
    case ConflictingEvidence = 'conflicting_evidence';
}
