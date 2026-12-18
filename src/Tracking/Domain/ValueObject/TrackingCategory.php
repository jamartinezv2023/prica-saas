<?php

declare(strict_types=1);

namespace App\Tracking\Domain\ValueObject;

/**
 * High-level classification for Integral Tracking.
 *
 * Specific functional modules may extend this shared
 * longitudinal infrastructure without being collapsed into
 * a single generic business model.
 */
enum TrackingCategory: string
{
    case PEDAGOGICAL_HISTORY = 'PEDAGOGICAL_HISTORY';
    case INCLUSION_PIAR = 'INCLUSION_PIAR';
    case ENVIRONMENTAL_MANAGEMENT = 'ENVIRONMENTAL_MANAGEMENT';
    case PEDAGOGICAL = 'PEDAGOGICAL';
    case COEXISTENCE = 'COEXISTENCE';
    case DISCIPLINE = 'DISCIPLINE';
    case AREA_PLAN = 'AREA_PLAN';
    case CLASSROOM_PLAN = 'CLASSROOM_PLAN';
    case PLAN_FOLLOW_UP = 'PLAN_FOLLOW_UP';
    case CARE_ROUTE = 'CARE_ROUTE';
    case GROUP_DIRECTION = 'GROUP_DIRECTION';
}
