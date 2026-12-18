<?php

declare(strict_types=1);

namespace App\Academic\Domain\ValueObject;

enum CurriculumClassification: string
{
    case MANDATORY_FUNDAMENTAL = 'MANDATORY_FUNDAMENTAL';
    case INSTITUTIONAL_OPTATIVE = 'INSTITUTIONAL_OPTATIVE';
    case TECHNICAL_SPECIALTY = 'TECHNICAL_SPECIALTY';
}
