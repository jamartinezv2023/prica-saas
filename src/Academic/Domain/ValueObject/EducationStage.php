<?php

declare(strict_types=1);

namespace App\Academic\Domain\ValueObject;

enum EducationStage: string
{
    case PRESCHOOL = 'PRESCHOOL';
    case BASIC_PRIMARY = 'BASIC_PRIMARY';
    case BASIC_SECONDARY = 'BASIC_SECONDARY';
    case MEDIA = 'MEDIA';
}
