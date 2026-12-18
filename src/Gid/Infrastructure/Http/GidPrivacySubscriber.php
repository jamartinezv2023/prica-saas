<?php

declare(strict_types=1);

namespace App\Gid\Infrastructure\Http;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\ResponseEvent;
use Symfony\Component\HttpKernel\KernelEvents;

final class GidPrivacySubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [KernelEvents::RESPONSE => 'protect'];
    }
    public function protect(ResponseEvent $event): void
    {
        if (!preg_match('~^/(?:gid(?:/|$)|pedagogical-history(?:/|$)|inclusion/piar(?:/|$))~', $event->getRequest()->getPathInfo())) {
            return;
        }
        $event->getResponse()->headers->set('Cache-Control', 'private, no-store');
        $event->getResponse()->headers->set('Referrer-Policy', 'no-referrer');
    }
}
