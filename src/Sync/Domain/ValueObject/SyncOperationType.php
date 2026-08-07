<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncOperationType: string
{
    case CREATE = 'CREATE';
    case UPDATE = 'UPDATE';
    case DELETE = 'DELETE';
}
