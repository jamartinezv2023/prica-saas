<?php

declare(strict_types=1);

namespace App\Shared\Infrastructure\Tenant;

use App\Shared\Domain\Tenant\TenantId;
use Symfony\Component\EventDispatcher\Attribute\AsEventListener;
use Symfony\Component\HttpKernel\Event\RequestEvent;

#[AsEventListener(event: 'kernel.request', priority: 100)]
final class TenantRequestSubscriber
{
    public function __construct(private readonly TenantContext $context) {}

    public function __invoke(RequestEvent $event): void
    {
        $request = $event->getRequest();

        if (str_starts_with($request->getPathInfo(), '/api/v1/health')) {
            return;
        }

        $tenant = $request->headers->get('X-Tenant-Id')
            ?? $request->attributes->getString('tenantId');

        if ($tenant !== '') {
            $this->context->set(new TenantId($tenant));
        }
    }
}
