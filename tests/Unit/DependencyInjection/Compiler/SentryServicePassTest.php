<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\DependencyInjection\Compiler;

use Composer\InstalledVersions;
use LogicException;
use Nowo\SentryBundle\DependencyInjection\Compiler\SentryServicePass;
use Nowo\SentryBundle\DependencyInjection\NowoSentryExtension;
use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\EventListener\SubRequestAccessDeniedContextListener;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\SentryBundle\DependencyInjection\SentryExtension;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use stdClass;
use Symfony\Component\DependencyInjection\ChildDefinition;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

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

        self::assertSame(Sentry::class, (string) $container->getDefinition('host.autowired')->getArgument('$sentryHub'));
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

        self::assertSame(HubInterface::class, (string) $container->getDefinition('host.reporter')->getArgument('$sentryHub'));
    }

    public function testAClassWhoseParameterALaterPassSetsIsUnknown(): void
    {
        $container = $this->container(HubInterface::class);
        $container->setDefinition('host.late', new Definition('%app.class_set_later%'));
        $container->setDefinition('host.late_child', new ChildDefinition('host.late'));
        $container->setDefinition('host.reporter', (new Definition(SentryErrorReporter::class))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame([], $container->getDefinition('host.late')->getArguments());
        self::assertSame(HubInterface::class, (string) $container->getDefinition('host.reporter')->getArgument('$sentryHub'));
    }

    public function testAnAliasForTheArgumentNameWinsAsWithAutowiring(): void
    {
        $container = $this->container(HubInterface::class);
        $container->setAlias(HubInterface::class . ' $sentryHub', 'host.sentry');
        $container->setDefinition('host.sentry', new Definition(stdClass::class));
        $container->setDefinition('host.reporter', (new Definition(SentryErrorReporter::class))->setAutowired(true));

        (new SentryServicePass())->process($container);

        self::assertSame(HubInterface::class . ' $sentryHub', (string) $container->getDefinition('host.reporter')->getArgument('$sentryHub'));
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
        self::assertSame(Sentry::class, (string) $container->getDefinition('host.open_child')->getArgument('$sentryHub'));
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

    private function container(string $service): ContainerBuilder
    {
        $container = new ContainerBuilder();
        $container->setDefinition($service, new Definition(stdClass::class));

        return $container;
    }
}
