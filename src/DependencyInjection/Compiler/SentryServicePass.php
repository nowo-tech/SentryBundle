<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\DependencyInjection\Compiler;

use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\EventListener\SubRequestAccessDeniedContextListener;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Reference;

use function array_key_exists;
use function in_array;
use function is_array;

/**
 * Gives the bundle's services the Sentry service that the installed sentry-symfony registers (since 1.13.2):
 * `Sentry\State\HubInterface` (5.x) or `Sentry\SentryBundle\Sentry` (6.x, which removed the hub).
 *
 * Without it the optional hub reference of `services.yaml` resolves to null on 6.x and the bundle reports nothing, with
 * no error. An autowired definition of one of these classes made by the host gets the service too: autowiring cannot
 * choose between the two types of the constructor. An argument the host set to anything else is kept.
 *
 * It also keeps the privacy default of `request_listener.send_user_identifier: null` on 6.x, where the client collects
 * user info unless told otherwise: the identifier (often an e-mail) is sent only when the host configured
 * `sentry.options.data_collection`, as on 5.x, never because of the new SDK default.
 */
final class SentryServicePass implements CompilerPassInterface
{
    private const CLASSES = [
        SentryRequestListener::class,
        SubRequestAccessDeniedContextListener::class,
        SentryErrorReporter::class,
        DefaultSentryUserContextProvider::class,
    ];

    private const OPTIONS_ID = 'sentry.client.options';

    public function process(ContainerBuilder $container): void
    {
        $service = null;
        foreach ([HubInterface::class, Sentry::class] as $id) {
            if ($container->has($id)) {
                $service = $id;
                break;
            }
        }
        if ($service === null) {
            return;
        }

        foreach ($container->getDefinitions() as $id => $definition) {
            if (!in_array($definition->getClass() ?? $id, self::CLASSES, true)) {
                continue;
            }

            $arguments = $definition->getArguments();
            $key       = array_key_exists(0, $arguments) ? 0 : '$sentryHub';
            $current   = $arguments[$key] ?? null;
            $missing   = !array_key_exists($key, $arguments) && $definition->isAutowired();

            if ($missing || ($current instanceof Reference && (string) $current === HubInterface::class)) {
                // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
                $definition->setArgument($key, new Reference($service));
            }
        }

        if ($service === Sentry::class && !$this->configuresDataCollection($container)) {
            $this->neverSendTheIdentifierByDefault($container);
        }
    }

    private function configuresDataCollection(ContainerBuilder $container): bool
    {
        if (!$container->hasDefinition(self::OPTIONS_ID)) {
            return false;
        }

        $options = $container->getDefinition(self::OPTIONS_ID)->getArguments()[0] ?? null;

        return is_array($options) && isset($options['data_collection']);
    }

    private function neverSendTheIdentifierByDefault(ContainerBuilder $container): void
    {
        if (!$container->hasDefinition(DefaultSentryUserContextProvider::class)) {
            return;
        }

        $provider  = $container->getDefinition(DefaultSentryUserContextProvider::class);
        $arguments = $provider->getArguments();
        if (array_key_exists('$sendUserIdentifier', $arguments) && $arguments['$sendUserIdentifier'] === null) {
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $provider->setArgument('$sendUserIdentifier', false);
        }
    }
}
