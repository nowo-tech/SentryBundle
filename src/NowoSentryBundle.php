<?php

declare(strict_types=1);

namespace Nowo\SentryBundle;

use Nowo\SentryBundle\DependencyInjection\NowoSentryExtension;
use Sentry\SentryBundle\SentryBundle;
use Symfony\Component\DependencyInjection\Compiler\PassConfig;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\ExtensionInterface;
use Symfony\Component\HttpKernel\Bundle\Bundle;

/**
 * Symfony bundle for enhanced Sentry integration.
 *
 * This bundle complements the official Sentry Symfony bundle with additional
 * event listeners and configuration options to improve error reporting
 * and monitoring capabilities.
 *
 * Features:
 * - Enhanced request context with user and session information
 * - Configurable filtering of main-request access denied exceptions
 * - Sub-request access denied reporting with Sentry context enrichment
 * - Truncation of oversized performance transactions (envelope size limits)
 * - Uptime bot detection and handling
 * - Doctrine DBAL SQL exception reporting (including caught errors)
 * - Compatible with existing Sentry configuration
 *
 * Register both {@see SentryBundle} and this bundle.
 * Symfony Flex recipes typically register both; otherwise add them in bundles.php.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
final class NowoSentryBundle extends Bundle
{
    public function build(ContainerBuilder $container): void
    {
        parent::build($container);

        // 1.13.2: the hub (sentry-symfony 5.x) or the Sentry service (6.x), whichever is registered.
        $container->addCompilerPass(new DependencyInjection\Compiler\SentryServicePass());
        // 1.13.2: sentry-symfony 6.x does not collect user info against the bundle's settings.
        $container->addCompilerPass(new DependencyInjection\Compiler\SentryUserInfoPass());
        $container->addCompilerPass(new DependencyInjection\Compiler\BeforeSendChainPass());
        $container->addCompilerPass(new DependencyInjection\Compiler\BeforeSendTransactionChainPass());
        // 1.13: the request listener uses the user context provider the host chose (deprecated or framework-free port).
        $container->addCompilerPass(new DependencyInjection\Compiler\UserContextProvidersPass(), PassConfig::TYPE_BEFORE_REMOVING);
    }

    /**
     * Overridden to allow for the custom extension alias.
     *
     * Creates and returns the container extension instance if not already created.
     * The extension is cached after the first call to ensure the same instance is returned
     * on subsequent calls.
     *
     * @return ExtensionInterface|null The container extension instance, or null if not available
     */
    public function getContainerExtension(): ?ExtensionInterface
    {
        if ($this->extension === null) {
            // @igor-ignore - Boot-time Symfony Bundle extension cache (not request state).
            $this->extension = new NowoSentryExtension();
        }

        return $this->extension instanceof ExtensionInterface ? $this->extension : null;
    }
}
