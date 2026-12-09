<?php

namespace App\Domain\Social\Enums;

enum MediaType: string
{
    case Image = 'image';
    case Video = 'video';
    case AnimatedGif = 'animated_gif';
    case Audio = 'audio';
    case Unknown = 'unknown';
}
