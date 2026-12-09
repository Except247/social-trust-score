<?php

namespace App\Domain\Social\Enums;

enum MediaDownloadStatus: string
{
    case Pending = 'pending';
    case Processing = 'processing';
    case Downloaded = 'downloaded';
    case Failed = 'failed';
    case Skipped = 'skipped';
}
