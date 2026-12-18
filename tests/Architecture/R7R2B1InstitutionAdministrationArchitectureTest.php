<?php

declare(strict_types=1);

namespace App\Tests\Architecture;

use PHPUnit\Framework\TestCase;

final class R7R2B1InstitutionAdministrationArchitectureTest
    extends TestCase
{
    private function root(): string
    {
        return dirname(__DIR__, 2);
    }

    public function testInstitutionDoesNotDependOnWebLayers(): void
    {
        $source = file_get_contents(
            $this->root()
            . '/src/Tenant/Infrastructure/Persistence/Doctrine/Entity/Institution.php'
        );

        self::assertIsString($source);
        self::assertStringNotContainsString(
            'App\\Controller',
            $source
        );
        self::assertStringNotContainsString(
            'HttpFoundation',
            $source
        );
        self::assertStringNotContainsString(
            'Twig',
            $source
        );
    }

    public function testB1AuthorizedSurfacesHaveNoForbiddenExpansion(): void
    {
        $root = $this->root();

        $paths = [
            '/src/Controller/PlatformController.php',
            '/src/Controller/InstitutionController.php',
            '/templates/institution/form.html.twig',
            '/templates/institution/show.html.twig',
            '/templates/platform/institution/index.html.twig',
            '/templates/platform/institution/show.html.twig',
        ];

        $combined = '';

        foreach ($paths as $path) {
            $absolute = $root . $path;

            if (is_file($absolute)) {
                $content = file_get_contents($absolute);
                self::assertIsString($content);
                $combined .= "\n" . $content;
            }
        }

        self::assertStringNotContainsString(
            'Pal' . 'mira',
            $combined
        );
        self::assertStringNotContainsString(
            'app_platform_institution_delete',
            $combined
        );
        self::assertStringNotContainsString(
            'changeSourceMetadata(',
            $combined
        );
        self::assertStringNotContainsString(
            'Tenant::activate',
            $combined
        );
        self::assertStringNotContainsString(
            'Tenant::suspend',
            $combined
        );
        self::assertStringNotContainsString(
            'Tenant::cancel',
            $combined
        );
    }

    public function testPlatformControllerKeepsAdministrativeBoundary(): void
    {
        $source = file_get_contents(
            $this->root()
            . '/src/Controller/PlatformController.php'
        );

        self::assertIsString($source);
        self::assertStringContainsString(
            "ROLE_SUPER_ADMIN",
            $source
        );
        self::assertStringContainsString(
            "app_platform_institution_index",
            $source
        );
        self::assertStringContainsString(
            "app_platform_institution_registry_status",
            $source
        );
    }
}