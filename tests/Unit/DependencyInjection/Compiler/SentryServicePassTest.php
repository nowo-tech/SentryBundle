<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\DependencyInjection\Compiler;

use Composer\InstalledVersions;
use LogicException;
use Nowo\SentryBundle\DependencyInjection\Compiler\SentryServicePass;
use Nowo\SentryBundle\DependencyInjection\NowoSentryExtension;
use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\EventListener\SubRequestAccessDeniedContextListener;
use Nowo\SentryBundle\Service\ErrorReporterInterface;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\Tests\Support\HubConsumer;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\SentryBundle\DependencyInjection\SentryExtension;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use stdClass;
use Symfony\Component\DependencyInjection\Argument\BoundArgument;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

use function array_reverse;
use function implode;

/**
 * The bundle's services get the Sentry service that is registered: the hub (sentry-symfony 5.x) or `Sentry` (6.x).
 */
final class SentryServicePassTest extends TestCase
{
    private const SERVICES = [
        SentryRequestListener::class,
        SubRequestAccessDeniedContextListener::class,
        SentryErrorReporter::class,
        DefaultSentryUserContextProvider::class,
    ];

    /**
     * @return iterable<string, array{string, string}>
     */
    public static function registeredServices(): iterable
    {
        yield 'sentry-symfony 5.x' => [HubInterface::class, HubInterface::class];
        yield 'sentry-symfony 6.x' => [Sentry::class, Sentry::class];
        yield 'no Sentry service: the optional reference stays' => [stdClass::class, HubInterface::class];
    }

    #[DataProvider('registeredServices')]
    public function testEveryServiceGetsTheRegisteredSentryService(string $registered, string $expected): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition($registered, new Definition(stdClass::class));
        (new NowoSentryExtension())->load([], $container);

        (new SentryServicePass())->process($container);

        foreach (self::SERVICES as $id) {
            $argument = $container->getDefinition($id)->getArgument('$sentryHub');
            self::assertInstanceOf(Reference::class, $argument, $id);
            self::assertSame($expected, (string) $argument, $id);
        }
    }

    public function testHostDefinitionsOfTheseClassesGetItAndExplicitChoicesAreKept(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(Sentry::class, new Definition(stdClass::class));
        $container->setDefinition('host.autowired', (new Definition(SentryErrorReporter::class))->setAutowired(true));
        $container->setDefinition('host.positional', new Definition(SentryErrorReporter::class, [new Reference(HubInterface::class)]));
        $container->setDefinition('host.own_service', (new Definition(SentryErrorReporter::class, [new Reference('host.sentry')]))->setAutowired(true));
        $container->setDefinition('host.null', (new Definition(SentryErrorReporter::class))->setAutowired(true)->setArgument('$sentryHub', null));
        $container->setDefinition('host.manual', new Definition(DefaultSentryUserContextProvider::class));
        $container->setDefinition('host.other', (new Definition(stdClass::class))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame(Sentry::class, $this->boundHub($container->getDefinition('host.autowired')));
        self::assertSame(Sentry::class, (string) $container->getDefinition('host.positional')->getArgument(0));
        self::assertSame('host.sentry', (string) $container->getDefinition('host.own_service')->getArgument(0));
        self::assertNull($container->getDefinition('host.null')->getArgument('$sentryHub'));
        self::assertSame([], $container->getDefinition('host.manual')->getArguments());
        self::assertSame([], $container->getDefinition('host.other')->getArguments());
    }

    #[DataProvider('sentryServices')]
    public function testFactoriesOfTheHostAreLeftAlone(string $service): void
    {
        $container = $this->container($service);
        $container->setDefinition('host.factory', (new Definition(SentryErrorReporter::class))->setAutowired(true)->setFactory([new Reference('host.maker'), 'make']));

        (new SentryServicePass())->process($container);

        self::assertSame([], $container->getDefinition('host.factory')->getArguments());
    }

    /**
     * @return iterable<string, array{string}>
     */
    public static function sentryServices(): iterable
    {
        yield 'sentry-symfony 5.x' => [HubInterface::class];
        yield 'sentry-symfony 6.x' => [Sentry::class];
    }

    public function testAClassGivenAsAParameterIsRecognised(): void
    {
        $container = $this->container(HubInterface::class);
        $container->setParameter('app.reporter_class', SentryErrorReporter::class);
        $container->setDefinition('host.reporter', (new Definition('%app.reporter_class%'))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame(HubInterface::class, $this->boundHub($container->getDefinition('host.reporter')));
    }

    public function testAClassWhoseParameterALaterPassSetsIsUnknown(): void
    {
        $container = $this->container(HubInterface::class);
        $container->setDefinition('host.late', new Definition('%app.class_set_later%'));
        $container->setDefinition('host.late_child', new ChildDefinition('host.late'));
        $container->setDefinition('host.reporter', (new Definition(SentryErrorReporter::class))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame([], $container->getDefinition('host.late')->getArguments());
        self::assertSame(HubInterface::class, $this->boundHub($container->getDefinition('host.reporter')));
    }

    public function testAnAliasForTheArgumentNameWinsAsWithAutowiring(): void
    {
        $container = $this->container(HubInterface::class);
        $container->setAlias(HubInterface::class . ' $sentryHub', 'host.sentry');
        $container->setDefinition('host.sentry', new Definition(stdClass::class));
        $container->setDefinition('host.reporter', (new Definition(SentryErrorReporter::class))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame(HubInterface::class . ' $sentryHub', $this->boundHub($container->getDefinition('host.reporter')));
    }

    public function testChildDefinitionsKeepWhatTheirParentDecides(): void
    {
        $container = $this->container(Sentry::class);
        $container->setDefinition('host.parent', (new Definition(SentryErrorReporter::class, [new Reference('host.sentry')]))->setAbstract(true));
        $container->setDefinition('host.child', (new ChildDefinition('host.parent'))->setAutowired(true));
        $container->setDefinition('host.open_parent', (new Definition(SentryErrorReporter::class))->setAbstract(true));
        $container->setDefinition('host.open_child', (new ChildDefinition('host.open_parent'))->setAutowired(true));
        $container->setDefinition('host.replacing_child', (new ChildDefinition('host.parent'))->replaceArgument(0, new Reference(HubInterface::class)));

        (new SentryServicePass())->process($container);

        self::assertSame([], $container->getDefinition('host.child')->getArguments());
        self::assertSame(Sentry::class, $this->boundHub($container->getDefinition('host.open_child')));
        self::assertSame(Sentry::class, (string) $container->getDefinition('host.replacing_child')->getArguments()['index_0']);
    }

    public function testSentryBundleWithoutAKnownSentryServiceFailsTheBuild(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension(new SentryExtension());

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('Installed sentry/sentry-symfony: ' . InstalledVersions::getPrettyVersion('sentry/sentry-symfony'));
        (new SentryServicePass())->process($container);
    }

    public function testWithoutSentryBundleTheContainerLogSaysNothingIsReported(): void
    {
        $container = new ContainerBuilder();
        (new NowoSentryExtension())->load([], $container);

        (new SentryServicePass())->process($container);

        self::assertStringContainsString('NowoSentryBundle reports nothing to Sentry', implode("\n", $container->getCompiler()->getLog()));
    }

    /**
     * Whole compilation of what a host can write for each of the four classes, on both Sentry services.
     *
     * @param callable(ContainerBuilder, string, array<string, mixed>): void $host
     */
    #[DataProvider('hostDefinitions')]
    public function testTheHubOfTheHostIsKept(callable $host, string $expected, bool $consumer = false): void
    {
        foreach (self::SERVICES as $class) {
            foreach (self::sentryServices() as $generation => [$service]) {
                $container = $this->container($service);
                foreach ([$service, 'host.hub', 'host.other_hub', 'host.stack'] as $id) {
                    $container->register($id, stdClass::class)->setPublic(true);
                }
                $container->setParameter('host.class', $class);
                $host($container, $class, self::otherArguments($class));
                $container->getDefinition('host.service')->setPublic(true);
                $container->addCompilerPass(new SentryServicePass());
                $container->compile();

                $arguments = $container->getDefinition('host.service')->getArguments();
                $message   = $class . ', ' . $generation;
                self::assertSame($expected === 'default' ? $service : $expected, (string) ($arguments[0] ?? $arguments['$sentryHub'] ?? 'null'), $message);
                if ($consumer) {
                    self::assertSame('host.hub', (string) $container->getDefinition('host.consumer')->getArgument(0), $message);
                }
            }
        }
    }

    /**
     * @return iterable<string, array{0: callable(ContainerBuilder, string, array<string, mixed>): void, 1: string, 2?: bool}>
     */
    public static function hostDefinitions(): iterable
    {
        $hub      = new Reference('host.hub');
        $other    = new Reference('host.other_hub');
        $autowire = static fn (string $class, array $arguments): Definition => (new Definition($class, $arguments))->setAutowired(true);

        $keys = ['type' => HubInterface::class, 'type and name' => HubInterface::class . ' $sentryHub', 'name' => '$sentryHub'];
        foreach ($keys as $name => $key) {
            foreach (['parent first', 'child first'] as $order) {
                yield 'autowired parent, child binds by ' . $name . ', ' . $order => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $key, $hub, $order): void {
                    $definitions = [
                        'host.parent'  => $autowire($class, $arguments),
                        'host.service' => (new ChildDefinition('host.parent'))->setBindings([$key => $hub]),
                    ];
                    $container->addDefinitions($order === 'parent first' ? $definitions : array_reverse($definitions));
                }, 'host.hub'];
            }

            yield '_instanceof binds by ' . $name => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $key, $hub): void {
                $container->setDefinition('host.service', $autowire($class, $arguments)->setInstanceofConditionals([$class => (new ChildDefinition(''))->setBindings([$key => $hub])]));
            }, 'host.hub'];

            foreach ([false, true] as $consumer) {
                yield '_defaults bind by ' . $name . ' and _instanceof' . ($consumer ? ', shared with another service' : '') => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $key, $hub, $consumer): void {
                    // One object, as the loaders do for the bindings of _defaults.
                    $bindings = [$key => new BoundArgument($hub)];
                    $container->setDefinition('host.service', $autowire($class, $arguments)->setBindings($bindings)->setInstanceofConditionals([$class => (new ChildDefinition(''))->addTag('host.tag')]));
                    if ($consumer) {
                        $container->setDefinition('host.consumer', (new Definition(HubConsumer::class))->setAutowired(true)->setPublic(true)->setBindings($bindings));
                    }
                }, 'host.hub', $consumer];
            }
        }

        yield '_instanceof without a binding' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire): void {
            $container->setDefinition('host.service', $autowire($class, $arguments)->setInstanceofConditionals([$class => (new ChildDefinition(''))->addTag('host.tag')]));
        }, 'default'];
        yield 'binding of the parent' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $hub): void {
            $container->setDefinition('host.parent', $autowire($class, $arguments)->setBindings([HubInterface::class => $hub]));
            $container->setDefinition('host.service', new ChildDefinition('host.parent'));
        }, 'host.hub'];
        yield 'class of the child, autowiring of the parent' => [static function (ContainerBuilder $container, string $class, array $arguments): void {
            $container->setDefinition('host.parent', (new Definition())->setAbstract(true)->setAutowired(true));
            $container->setDefinition('host.service', (new ChildDefinition('host.parent'))->setClass($class)->setArguments($arguments));
        }, 'default'];
        yield 'argument by type' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $hub): void {
            $container->setDefinition('host.service', $autowire($class, [HubInterface::class => $hub] + $arguments));
        }, 'host.hub'];
        yield 'argument by type in the parent' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $hub): void {
            $container->setDefinition('host.parent', $autowire($class, [HubInterface::class => $hub] + $arguments));
            $container->setDefinition('host.service', new ChildDefinition('host.parent'));
        }, 'host.hub'];
        yield 'argument replaced by the child' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire, $hub, $other): void {
            $container->setDefinition('host.parent', $autowire($class, [$other] + $arguments));
            $container->setDefinition('host.service', (new ChildDefinition('host.parent'))->replaceArgument(0, $hub));
        }, 'host.hub'];
        yield 'optional hub in a binding' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire): void {
            $container->setDefinition('host.service', $autowire($class, $arguments)->setBindings([HubInterface::class => new Reference(HubInterface::class, ContainerInterface::NULL_ON_INVALID_REFERENCE)]));
        }, 'default'];
        yield 'empty argument' => [static function (ContainerBuilder $container, string $class, array $arguments) use ($autowire): void {
            $container->setDefinition('host.service', $autowire($class, [''] + $arguments));
        }, 'default'];
    }

    public function testADefinitionInsideAnotherOneIsWired(): void
    {
        $container = $this->container(Sentry::class);
        $inner     = (new Definition(SentryErrorReporter::class))->setAutowired(true);
        $container->register('host.composite', stdClass::class)->setArguments([[$inner]]);

        (new SentryServicePass())->process($container);

        self::assertSame(Sentry::class, $this->boundHub($inner));
    }

    /**
     * The aliases exist already, the services behind them do not.
     */
    #[DataProvider('sentryServices')]
    public function testServicesOfALaterPassAreAllowed(string $service): void
    {
        $container = $this->container($service);
        $container->setAlias(ErrorReporterInterface::class, 'host.late_reporter');
        $container->setAlias('host.late_parent', 'host.late_target');
        $orphan = (new ChildDefinition('host.late_parent'))->setClass(SentryErrorReporter::class);
        $loop   = (new ChildDefinition('host.loop'))->setClass(SentryErrorReporter::class);
        $container->addDefinitions(['host.orphan' => $orphan, 'host.loop' => $loop]);

        (new SentryServicePass())->process($container);

        self::assertSame([], $orphan->getBindings());
        self::assertSame([], $loop->getBindings());
    }

    /**
     * @return array<string, mixed>
     */
    private static function otherArguments(string $class): array
    {
        return match ($class) {
            SentryRequestListener::class                 => ['$config' => [], '$environment' => 'test'],
            SubRequestAccessDeniedContextListener::class => ['$requestStack' => new Reference('host.stack'), '$config' => []],
            default                                      => [],
        };
    }

    private function boundHub(Definition $definition): string
    {
        return (string) $definition->getBindings()['$sentryHub']->getValues()[0];
    }

    private function container(string $service): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition($service, new Definition(stdClass::class));

        return $container;
    }
}
