<?php

declare(strict_types=1);

namespace App\Academic\Domain\ValueObject;

enum CurriculumScope: string
{
    case BASIC = 'BASIC';
    case MEDIA_ACADEMIC = 'MEDIA_ACADEMIC';
    case MEDIA_TECHNICAL = 'MEDIA_TECHNICAL';
}
