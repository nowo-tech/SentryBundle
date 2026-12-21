<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\DependencyInjection\Compiler;

use Composer\InstalledVersions;
use LogicException;
use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\EventListener\SubRequestAccessDeniedContextListener;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Reference;

use function array_key_exists;
use function class_exists;
use function in_array;
use function sprintf;

/**
 * Gives the bundle's services the Sentry service that the installed sentry-symfony registers (since 1.13.2):
 * `Sentry\State\HubInterface` (5.x) or `Sentry\SentryBundle\Sentry` (6.x, which removed the hub).
 *
 * Without it the optional hub reference of `services.yaml` resolves to null on 6.x and the bundle reports nothing, with
 * no error. A definition of one of these classes made by the host keeps the wiring it had when the constructor took only
 * the hub: autowiring and a binding by type no longer match the two types of the constructor, so the pass resolves them
 * here. An argument, a binding by name or a factory of the host is never replaced.
 *
 * SentryBundle registered without either service (e.g. renamed by a later version) fails the build.
 */
final class SentryServicePass implements CompilerPassInterface
{
    private const CLASSES = [
        SentryRequestListener::class,
        SubRequestAccessDeniedContextListener::class,
        SentryErrorReporter::class,
        DefaultSentryUserContextProvider::class,
    ];

    private const ARGUMENT = '$sentryHub';

    /**
     * @throws LogicException When SentryBundle is registered but its Sentry service is unknown to this bundle
     */
    public function process(ContainerBuilder $container): void
    {
        $service = self::sentryService($container);
        if ($service === null) {
            if ($container->hasExtension('sentry')) {
                throw new LogicException(sprintf('NowoSentryBundle would report nothing: SentryBundle is registered but neither "%s" (sentry-symfony 5.x) nor "%s" (6.x) is a service. Installed sentry/sentry-symfony: %s. Install a version supported by nowo-tech/sentry-bundle.', HubInterface::class, Sentry::class, $this->installedVersion()));
            }
            $container->log($this, 'SentryBundle is not registered: NowoSentryBundle reports nothing to Sentry. Register Sentry\SentryBundle\SentryBundle.');

            return;
        }

        foreach ($container->getDefinitions() as $id => $definition) {
            if ($definition->getFactory() === null && in_array($this->serviceClass($container, $definition, $id), self::CLASSES, true)) {
                $this->wire($container, $definition, $service);
            }
        }
    }

    /**
     * The id of the Sentry service of the installed sentry-symfony, null when there is none.
     *
     * @return class-string|null
     */
    public static function sentryService(ContainerBuilder $container): ?string
    {
        foreach ([HubInterface::class, Sentry::class] as $id) {
            if ($container->has($id)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * @param class-string $service
     */
    private function wire(ContainerBuilder $container, Definition $definition, string $service): void
    {
        $arguments = $definition->getArguments();
        foreach ([0, 'index_0', self::ARGUMENT] as $key) {
            if (!array_key_exists($key, $arguments)) {
                continue;
            }
            if ($arguments[$key] instanceof Reference && (string) $arguments[$key] === HubInterface::class) {
                // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
                $definition->setArgument($key, new Reference($service, $arguments[$key]->getInvalidBehavior()));
            }

            return;
        }

        // Before parent definitions are merged into their children: what a parent of the host decides counts too.
        $bindings = $definition->getBindings();
        foreach ($this->parents($container, $definition) as $parent) {
            $arguments = $parent->getArguments();
            if ($parent->getFactory() !== null || array_key_exists(0, $arguments) || array_key_exists('index_0', $arguments) || array_key_exists(self::ARGUMENT, $arguments)) {
                return;
            }
            $bindings += $parent->getBindings();
        }

        if (array_key_exists(self::ARGUMENT, $bindings)) {
            return;
        }
        foreach ([HubInterface::class, Sentry::class] as $type) {
            $binding = $bindings[$type . ' ' . self::ARGUMENT] ?? $bindings[$type] ?? null;
            if ($binding !== null) {
                // The same binding under the argument's name: the constructor's union type does not match it.
                // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
                $definition->setBindings($definition->getBindings() + [self::ARGUMENT => $binding]);

                return;
            }
        }

        if (!$definition->isAutowired()) {
            return;
        }

        // As autowiring does: an alias for the argument's name first.
        $named = $service . ' ' . self::ARGUMENT;
        // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
        $definition->setArgument(self::ARGUMENT, new Reference($container->has($named) ? $named : $service));
    }

    /**
     * The parent definitions, nearest first.
     *
     * @return iterable<string, Definition> by id
     */
    private function parents(ContainerBuilder $container, Definition $definition): iterable
    {
        while ($definition instanceof ChildDefinition && $container->has($definition->getParent())) {
            $id         = $definition->getParent();
            $definition = $container->findDefinition($id);

            yield $id => $definition;
        }
    }

    /**
     * The class of a definition: its own, its parent's, or its id. Null when it is not known yet, because a later compiler
     * pass sets the parameter it uses.
     */
    private function serviceClass(ContainerBuilder $container, Definition $definition, string $id): mixed
    {
        $class = $definition->getClass();
        if ($class === null) {
            foreach ($this->parents($container, $definition) as $parentId => $parent) {
                $id    = $parentId;
                $class = $parent->getClass();
                if ($class !== null) {
                    break;
                }
            }
        }

        try {
            return $container->getParameterBag()->resolveValue($class ?? $id);
        } catch (ParameterNotFoundException) {
            return null;
        }
    }

    private function installedVersion(): string
    {
        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('sentry/sentry-symfony')
            ? (string) InstalledVersions::getPrettyVersion('sentry/sentry-symfony')
            : 'unknown';
    }
}
