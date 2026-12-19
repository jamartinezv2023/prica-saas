<?php

declare(strict_types=1);

namespace App\Tracking\Domain\ValueObject;

enum TrackingRecordStatus: string
{
    case ACTIVE = 'ACTIVE';
    case ARCHIVED = 'ARCHIVED';
}
