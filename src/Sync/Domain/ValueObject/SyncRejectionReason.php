<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncRejectionReason: string
{
    case IDEMPOTENCY_COLLISION = 'IDEMPOTENCY_COLLISION';

    case VERSION_MISMATCH = 'VERSION_MISMATCH';

    case CLIENT_AHEAD = 'CLIENT_AHEAD';

    case ENTITY_NOT_FOUND = 'ENTITY_NOT_FOUND';

    case TENANT_MISMATCH = 'TENANT_MISMATCH';
}
