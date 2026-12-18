<?php

declare(strict_types=1);

namespace App\Twig;

use App\Identity\Infrastructure\Persistence\Doctrine\Entity\User;
use App\Tenant\Infrastructure\Persistence\Doctrine\Entity\TenantBranding;
use Doctrine\ORM\EntityManagerInterface;
use Twig\Extension\AbstractExtension;
use Twig\TwigFunction;

final class InstitutionIdentityExtension extends AbstractExtension
{
    public function __construct(private readonly EntityManagerInterface $em) {}

    public function getFunctions(): array
    {
        return [new TwigFunction('prica_institution_identity', $this->identity(...))];
    }

    /** @return array{name:string,short:string,primary:string,secondary:string,accent:string,logo:?string,favicon:string} */
    public function identity(?object $user): array
    {
        $default = ['name' => '', 'short' => '', 'primary' => '#115B70', 'secondary' => '#183D71',
            'accent' => '#087F89', 'logo' => null, 'favicon' => 'favicon.svg'];
        if (!$user instanceof User) {
            return $default;
        }
        $tenant = $user->tenant();
        $branding = $this->em->getRepository(TenantBranding::class)->findOneBy(['tenant' => $tenant]);
        $default['name'] = $tenant->name();
        $default['short'] = $tenant->name();
        if (!$branding instanceof TenantBranding) {
            return $default;
        }
        $default['short'] = $branding->institutionShortName() ?: $default['name'];
        foreach (['primary' => $branding->primaryColor(), 'secondary' => $branding->secondaryColor(),
            'accent' => $branding->accentColor()] as $key => $color) {
            if (preg_match('/\A#[0-9a-fA-F]{6}\z/D', $color) === 1) {
                $default[$key] = $color;
            }
        }
        $prefix = 'brand/tenants/' . $tenant->id()->toRfc4122() . '/';
        $default['logo'] = self::localAsset($branding->logoPath(), $prefix);
        $default['favicon'] = self::localAsset($branding->faviconPath(), $prefix) ?? 'favicon.svg';
        return $default;
    }

    public static function localAsset(?string $path, string $prefix): ?string
    {
        if ($path === null) {
            return null;
        }
        $path = ltrim($path, '/');
        // Only provisioned, tenant-specific raster images; no URL, SVG scripts, traversal or query.
        if (!str_starts_with($path, $prefix)) {
            return null;
        }
        $name = substr($path, strlen($prefix));
        if (preg_match('/\A[A-Za-z0-9_-]{1,80}\.(?:png|webp|jpg|jpeg|ico)\z/iD', $name) !== 1) {
            return null;
        }
        $file = dirname(__DIR__, 2) . '/public/' . $path;
        $root = realpath(dirname(__DIR__, 2) . '/public');
        $resolved = realpath($file);
        return $root !== false && $resolved === $root . '/' . $path && is_file($file) && !is_link($file) ? $path : null;
    }
}
