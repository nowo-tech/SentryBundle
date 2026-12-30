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
use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\Compiler\AbstractRecursivePass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Exception\ParameterNotFoundException;
use Symfony\Component\DependencyInjection\Exception\ServiceNotFoundException;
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
 * here. An argument, a binding or a factory of the host is never replaced, also when it comes from a parent definition, a
 * child definition or `_instanceof`.
 *
 * SentryBundle registered without either service (e.g. renamed by a later version) fails the build.
 */
final class SentryServicePass extends AbstractRecursivePass
{
    private const CLASSES = [
        SentryRequestListener::class,
        SubRequestAccessDeniedContextListener::class,
        SentryErrorReporter::class,
        DefaultSentryUserContextProvider::class,
    ];

    private const ARGUMENT = '$sentryHub';

    private const TYPES = [HubInterface::class, Sentry::class];

    /** @var list<non-empty-list<Definition>> each definition of one of the classes, followed by copies of its parents */
    private array $lineages = [];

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

        parent::process($container);
        foreach ($this->lineages as $lineage) {
            $this->wire($container, $lineage, $service);
        }
        // @igor-ignore - Compile-time collection; the pass never runs at request time.
        $this->lineages = [];
    }

    /**
     * Collects the definitions of the classes, also the ones written inside another definition.
     */
    protected function processValue(mixed $value, bool $isRoot = false): mixed
    {
        if ($value instanceof Definition && $this->container instanceof ContainerBuilder) {
            $lineage = $this->lineage($this->container, $value);
            if ($this->isWired($this->container, $lineage, $isRoot ? (string) $this->currentId : null)) {
                // @igor-ignore - Compile-time collection; the pass never runs at request time.
                $this->lineages[] = $lineage;
            }
        }

        return parent::processValue($value, $isRoot);
    }

    /**
     * The id of the Sentry service of the installed sentry-symfony, null when there is none.
     *
     * @return class-string|null
     */
    public static function sentryService(ContainerBuilder $container): ?string
    {
        foreach (self::TYPES as $id) {
            if ($container->has($id)) {
                return $id;
            }
        }

        return null;
    }

    /**
     * The definition behind an id. Null when it does not exist yet: a later pass may add it, also when an alias to it exists.
     */
    private function definition(ContainerBuilder $container, string $id): ?Definition
    {
        try {
            return $container->findDefinition($id);
        } catch (ServiceNotFoundException) {
            return null;
        }
    }

    /**
     * The definition and copies of its parents, nearest first. Copies, because the parents may be wired before the child:
     * what counts is what the host wrote.
     *
     * @return non-empty-list<Definition>
     */
    private function lineage(ContainerBuilder $container, Definition $definition): array
    {
        $lineage = [$definition];
        $seen    = [];
        while ($definition instanceof ChildDefinition && !isset($seen[$definition->getParent()])) {
            $seen[$definition->getParent()] = true;
            $definition                     = $this->definition($container, $definition->getParent());
            if ($definition instanceof Definition) {
                $lineage[] = clone $definition;
            }
        }

        return $lineage;
    }

    /**
     * Whether the container creates one of the classes from this definition. The class is its own, or its nearest parent's, or
     * its id; it is unknown when a later pass sets the parameter it uses. A factory of the host does its own wiring.
     *
     * @param non-empty-list<Definition> $lineage
     */
    private function isWired(ContainerBuilder $container, array $lineage, ?string $id): bool
    {
        $class = null;
        foreach ($lineage as $definition) {
            if ($definition->getFactory() !== null) {
                return false;
            }
            $class ??= $definition->getClass();
        }

        try {
            return in_array($container->getParameterBag()->resolveValue($class ?? $id), self::CLASSES, true);
        } catch (ParameterNotFoundException) {
            return false;
        }
    }

    /**
     * Gives a definition its Sentry service, in the order Symfony uses: argument, binding, autowiring.
     *
     * The service of autowiring is set as a binding, not as an argument: a child definition inherits it, and an argument would
     * win over the child's own binding.
     *
     * @param non-empty-list<Definition> $lineage
     * @param class-string $service
     */
    private function wire(ContainerBuilder $container, array $lineage, string $service): void
    {
        [$definition] = $lineage;
        $position     = $this->hubArgument($lineage);
        if ($position !== null) {
            $this->wireArgument($lineage, $position, $service);

            return;
        }

        $bindings = [];
        foreach ($lineage as $ancestor) {
            $bindings += $ancestor->getBindings();
        }
        foreach ([HubInterface::class . ' ' . self::ARGUMENT, Sentry::class . ' ' . self::ARGUMENT, self::ARGUMENT, ...self::TYPES] as $name) {
            if (!isset($bindings[$name])) {
                continue;
            }
            // The same binding under the argument's name: a binding by type does not match the constructor's union type.
            $values    = $bindings[$name]->getValues();
            $values[0] = $this->installedHub($values[0], $service);
            $binding   = clone $bindings[$name];
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $binding->setValues($values);
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $definition->setBindings([self::ARGUMENT => $binding] + $definition->getBindings());

            return;
        }

        if (!$this->isAutowired($lineage)) {
            return;
        }

        // As autowiring does: an alias for the argument's name first.
        $named = $service . ' ' . self::ARGUMENT;
        $hub   = new Reference($container->has($named) ? $named : $service);
        // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
        $definition->setBindings([self::ARGUMENT => new BoundArgument($hub, false)] + $definition->getBindings());
    }

    /**
     * A child definition is autowired as its parent, unless it says otherwise.
     *
     * @param non-empty-list<Definition> $lineage
     */
    private function isAutowired(array $lineage): bool
    {
        foreach ($lineage as $definition) {
            if (!$definition instanceof ChildDefinition || isset($definition->getChanges()['autowired'])) {
                return $definition->isAutowired();
            }
        }

        return false;
    }

    /**
     * Keeps the argument of the host. Two things change: a reference to the hub follows the installed version, and a key by
     * type becomes the argument's name, because it does not match the constructor's union type.
     *
     * @param non-empty-list<Definition> $lineage
     * @param array{int, int|string} $position see {@see hubArgument()}
     * @param class-string $service
     */
    private function wireArgument(array $lineage, array $position, string $service): void
    {
        [$definition]  = $lineage;
        [$owner, $key] = $position;
        $written       = $lineage[$owner]->getArguments()[$key];
        $hub           = $this->installedHub($written, $service);

        if ($owner === 0 && in_array($key, self::TYPES, true)) {
            $arguments = $definition->getArguments();
            unset($arguments[$key]);
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $definition->setArguments($arguments + [self::ARGUMENT => $hub]);
        } elseif ($hub !== $written) {
            // @igor-ignore - Container compile-time DI mutation; not runtime worker state.
            $definition->setArgument($owner === 0 ? $key : self::ARGUMENT, $hub);
        }
    }

    /**
     * Where the host wrote the argument: position in the lineage and key. Null when it did not, or left it empty ('') for
     * autowiring.
     *
     * @param non-empty-list<Definition> $lineage
     *
     * @return array{int, int|string}|null
     */
    private function hubArgument(array $lineage): ?array
    {
        foreach ($lineage as $owner => $definition) {
            $arguments = $definition->getArguments();
            // "index_0" is what replaceArgument(0, …) writes in a child definition.
            foreach ([self::ARGUMENT, 'index_0', 0, ...self::TYPES] as $key) {
                if (array_key_exists($key, $arguments)) {
                    return $arguments[$key] === '' ? null : [$owner, $key];
                }
            }
        }

        return null;
    }

    /**
     * @param class-string $service
     */
    private function installedHub(mixed $hub, string $service): mixed
    {
        return $service !== HubInterface::class && $hub instanceof Reference && (string) $hub === HubInterface::class
            ? new Reference($service, $hub->getInvalidBehavior())
            : $hub;
    }

    private function installedVersion(): string
    {
        return class_exists(InstalledVersions::class) && InstalledVersions::isInstalled('sentry/sentry-symfony')
            ? (string) InstalledVersions::getPrettyVersion('sentry/sentry-symfony')
            : 'unknown';
    }
}
