<?php

declare(strict_types=1);

namespace App\Sync\Domain\ValueObject;

enum SyncEntityType: string
{
    case TENANT = 'TENANT';
    case INSTITUTION = 'INSTITUTION';
    case CAMPUS = 'CAMPUS';

    case PERSON = 'PERSON';
    case USER = 'USER';

    case ACADEMIC_YEAR = 'ACADEMIC_YEAR';
    case ACADEMIC_PERIOD = 'ACADEMIC_PERIOD';
    case SUBJECT_AREA = 'SUBJECT_AREA';

    case EVIDENCE = 'EVIDENCE';
    case EVIDENCE_FILE = 'EVIDENCE_FILE';
}
