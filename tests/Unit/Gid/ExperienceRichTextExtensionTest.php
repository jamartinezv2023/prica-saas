<?php

declare(strict_types=1);

namespace App\Tests\Unit\Gid;

use App\Twig\ExperienceRichTextExtension;
use PHPUnit\Framework\TestCase;

final class ExperienceRichTextExtensionTest extends TestCase
{
    public function testLimitedRichFormatting(): void
    {
        self::assertSame(
            '<h4>Resultados</h4><p><strong>Logro</strong> y <em>reflexión</em></p><ul><li>Uno</li><li>Dos</li></ul><ol><li>Tres</li></ol><p>Fin</p>',
            ExperienceRichTextExtension::render("## Resultados\r\n**Logro** y *reflexión*\n- Uno\n- Dos\n1. Tres\nFin")
        );
    }

    public function testUntrustedHtmlAndScriptAreOnlyText(): void
    {
        $html = ExperienceRichTextExtension::render("**<img src=x onerror=alert(1)>**\n<script>alert(1)</script>\n[link](javascript:alert(1))");
        self::assertStringContainsString('<strong>&lt;img src=x onerror=alert(1)&gt;</strong>', $html);
        self::assertStringContainsString('&lt;script&gt;alert(1)&lt;/script&gt;', $html);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('<a ', $html);
    }

    public function testEmptyAndPlainContent(): void
    {
        self::assertSame('', ExperienceRichTextExtension::render(''));
        self::assertSame('<p>Anterior &amp; preservado</p>', ExperienceRichTextExtension::render('Anterior & preservado'));
    }
}
