<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncDecisionType: string
{
    case APPLY = 'APPLY';

    case ALREADY_PROCESSED = 'ALREADY_PROCESSED';

    case ALREADY_APPLIED = 'ALREADY_APPLIED';

    case CONFLICT = 'CONFLICT';

    case REJECT = 'REJECT';
}
