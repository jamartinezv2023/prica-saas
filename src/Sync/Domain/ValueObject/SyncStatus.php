<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncStatus: string
{
    case ACCEPTED = 'ACCEPTED';
    case REJECTED = 'REJECTED';
    case PENDING = 'PENDING';
    case CONFLICT = 'CONFLICT';
}
