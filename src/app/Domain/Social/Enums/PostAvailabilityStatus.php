<?php

namespace App\Domain\Social\Enums;

enum PostAvailabilityStatus: string
{
    case Active = 'active';
    case Edited = 'edited';
    case DeletedByAuthor = 'deleted_by_author';
    case AuthorSuspended = 'author_suspended';
    case AuthorProtected = 'author_protected';
    case Unavailable = 'unavailable';

    public function isUnavailable(): bool
    {
        return match ($this) {
            self::DeletedByAuthor,
            self::AuthorSuspended,
            self::AuthorProtected,
            self::Unavailable => true,
            self::Active,
            self::Edited => false,
        };
    }
}
