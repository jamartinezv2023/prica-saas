<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncConflictType: string
{
    case VERSION_MISMATCH = 'VERSION_MISMATCH';
    case ENTITY_NOT_FOUND = 'ENTITY_NOT_FOUND';
    case TENANT_MISMATCH = 'TENANT_MISMATCH';
    case VALIDATION_FAILED = 'VALIDATION_FAILED';
    case ALREADY_DELETED = 'ALREADY_DELETED';
}
