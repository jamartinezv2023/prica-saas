<?php

declare(strict_types=1);

namespace App\Tests\Unit\Inclusion;

use App\Academic\Infrastructure\Persistence\Doctrine\Entity\AcademicYear;
use App\Academic\Infrastructure\Persistence\Doctrine\Entity\Student;
use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Inclusion\Infrastructure\Persistence\Doctrine\Entity\PiarPlan;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\Tenant;
use PHPUnit\Framework\TestCase;

final class PiarPlanTest extends TestCase
{
    public function testDraftSections(): void
    {
        $tenant = new Tenant('test', 'Test');
        $plan = new PiarPlan($tenant, new Student($tenant, 'S1', 'Test', 'Student'), new AcademicYear($tenant, 2026), new User($tenant, 'test@example.invalid', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)));
        $plan->setSection('barriers', 'Synthetic barrier');
        self::assertSame(['barriers' => 'Synthetic barrier'], $plan->sections());
        self::assertSame(1, $plan->version());
        $this->expectException(\InvalidArgumentException::class);
        $plan->setSection('unknown', 'test');
    }
    public function testCrossTenantStudentRejected(): void
    {
        $tenant = new Tenant('test', 'Test');
        $other = new Tenant('other', 'Other');
        $this->expectException(\DomainException::class);
        new PiarPlan($tenant, new Student($other, 'S1', 'Test', 'Student'), new AcademicYear($tenant, 2026), new User($tenant, 'test@example.invalid', password_hash(bin2hex(random_bytes(16)), PASSWORD_DEFAULT)));
    }
}
