<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use RuntimeException;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\KernelEvents;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

use function Sentry\captureException;

/**
 * Failures the bundle's request listener (priority 0) never sees: one reported while a form login ends the request, and
 * one thrown right after a stateless request is authenticated.
 */
final class FailureProbe implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => ['onLogin', -512],
            KernelEvents::REQUEST    => ['onRequest', 5],
        ];
    }

    public function onLogin(LoginSuccessEvent $event): void
    {
        if ($event->getRequest()->getPathInfo() === '/login') {
            captureException(new RuntimeException('failed during login'));
        }
    }

    public function onRequest(RequestEvent $event): void
    {
        if ($event->isMainRequest() && $event->getRequest()->query->has('early')) {
            throw new RuntimeException('failed before the listener');
        }
    }
}
