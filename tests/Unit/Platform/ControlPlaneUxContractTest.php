<?php

declare(strict_types=1);

namespace App\Tests\Unit\Platform;

use PHPUnit\Framework\TestCase;

final class ControlPlaneUxContractTest extends TestCase
{
    public function testPlatformTemplatesDeclareSeparatedSaasContext(): void
    {
        $root = dirname(__DIR__, 3);
        $base = file_get_contents($root . '/templates/platform/base.html.twig');
        $index = file_get_contents($root . '/templates/platform/index.html.twig');
        $show = file_get_contents($root . '/templates/platform/show.html.twig');

        self::assertIsString($base);
        self::assertIsString($index);
        self::assertIsString($show);
        self::assertStringContainsString('administraci&oacute;n global de la plataforma', $base);
        self::assertStringContainsString('no expone por defecto PIAR', $base);
        self::assertStringContainsString('Workspace institucional', $base);
        self::assertStringContainsString('Identity Studio', $show);
        self::assertStringContainsString('No se admite CSS arbitrario', $show);
        self::assertStringContainsString('Alta de tenant', $index);
    }

    public function testWriteFormsRemainCsrfProtected(): void
    {
        $root = dirname(__DIR__, 3);
        $new = file_get_contents($root . '/templates/platform/new.html.twig');
        $show = file_get_contents($root . '/templates/platform/show.html.twig');

        self::assertStringContainsString("csrf_token('platform_tenant_new')", (string) $new);
        self::assertStringContainsString("csrf_token('profile_' ~ tid)", (string) $show);
        self::assertStringContainsString("csrf_token('status_' ~ tid)", (string) $show);
        self::assertStringContainsString("csrf_token('branding_' ~ tid)", (string) $show);
        self::assertStringContainsString("csrf_token('institution_' ~ tid)", (string) $show);
    }
}
