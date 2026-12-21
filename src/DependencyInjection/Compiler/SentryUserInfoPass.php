<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\DependencyInjection\Compiler;

use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use Sentry\SentryBundle\Sentry;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;

use function array_key_exists;
use function implode;
use function is_array;
use function sprintf;
use function trigger_error;

use const E_USER_DEPRECATED;

/**
 * Keeps the bundle's privacy settings true on sentry-symfony 6.x (since 1.13.2), whose client collects user info unless
 * told otherwise: its own listeners then send the identifier of the logged-in user (often an e-mail), the one of the
 * impersonating user and the IP address, before or instead of the bundle's request listener.
 *
 * `sentry.options.data_collection.user_info` becomes `false` when the host did not set it and
 * `request_listener.set_user_info` is false, `request_listener.send_user_identifier` is false, or `data_collection` is
 * not configured (the 5.x default). The proxy headers with the IP address are then filtered too, unless the host configured
 * `http_headers`. A value set by the host is kept; `true` against one of those two settings triggers a
 * notice in debug builds. Nothing changes on 5.x.
 */
final class SentryUserInfoPass implements CompilerPassInterface
{
    private const OPTIONS_ID = 'sentry.client.options';

    private const IP_HEADERS = ['x-forwarded-for', 'x-real-ip'];

    public function process(ContainerBuilder $container): void
    {
        if (SentryServicePass::sentryService($container) !== Sentry::class) {
            return;
        }

        $options        = $container->hasDefinition(self::OPTIONS_ID) ? $container->getDefinition(self::OPTIONS_ID)->getArguments()[0] ?? null : null;
        $dataCollection = is_array($options) ? $options['data_collection'] ?? null : null;

        if ($dataCollection === null) {
            $this->neverSendTheIdentifierByDefault($container);
        }
        if (!is_array($options)) {
            $container->log($this, sprintf('The options of the Sentry client ("%s") cannot be read: set sentry.options.data_collection.user_info yourself.', self::OPTIONS_ID));

            return;
        }

        /** @var array<string, mixed> $listener */
        $listener = $container->getParameter('nowo_sentry.request_listener');
        $settings = [];
        foreach (['set_user_info', 'send_user_identifier'] as $setting) {
            if (($listener[$setting] ?? null) === false) {
                $settings[] = 'nowo_sentry.request_listener.' . $setting . ': false';
            }
        }

        if (isset($dataCollection['user_info'])) {
            if ($dataCollection['user_info'] === true && $settings !== []) {
                $message = sprintf('sentry.options.data_collection.user_info: true makes SentryBundle send the identifier and the IP address of the user, against %s. Set one or the other.', implode(' and ', $settings));
                $container->log($this, $message);
                // The only level Symfony shows for a container build; any other one breaks the build in debug mode.
                @trigger_error('NowoSentryBundle: ' . $message, E_USER_DEPRECATED);
            }

            return;
        }

        if ($dataCollection === null || $settings !== []) {
            // The IP address is also in these headers behind a proxy. 5.x filters them, 6.x does not. The terms add to the
            // SDK's own list of sensitive names, which always applies.
            $options['data_collection'] = ['user_info' => false] + ($dataCollection ?? []) + ['http_headers' => ['request' => ['mode' => 'denyList', 'terms' => self::IP_HEADERS]]];
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $container->getDefinition(self::OPTIONS_ID)->setArgument(0, $options);
        }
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
