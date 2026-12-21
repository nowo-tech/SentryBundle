<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\DependencyInjection\Compiler;

use Nowo\SentryBundle\DependencyInjection\Compiler\SentryServicePass;
use Nowo\SentryBundle\DependencyInjection\NowoSentryExtension;
use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\EventListener\SubRequestAccessDeniedContextListener;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;
use Symfony\Component\DependencyInjection\Reference;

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

    /**
     * @return iterable<string, array{string, array<string, mixed>|null, bool|null, bool|null}>
     */
    public static function identifierPolicies(): iterable
    {
        $explicit = ['data_collection' => ['user_info' => true]];
        yield '6.x, SDK defaults: not sent' => [Sentry::class, ['dsn' => null], null, false];
        yield '6.x, options unknown: not sent' => [Sentry::class, null, null, false];
        yield '6.x, data_collection configured: follows the client' => [Sentry::class, $explicit, null, null];
        yield '6.x, explicit opt-in kept' => [Sentry::class, [], true, true];
        yield '6.x, explicit opt-out kept' => [Sentry::class, $explicit, false, false];
        yield '5.x: follows the client' => [HubInterface::class, [], null, null];
    }

    /**
     * @param array<string, mixed>|null $options
     */
    #[DataProvider('identifierPolicies')]
    public function testTheIdentifierIsNeverSentBecauseOfTheSdkDefault(string $registered, ?array $options, ?bool $configured, ?bool $expected): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition($registered, new Definition(stdClass::class));
        if ($options !== null) {
            $container->setDefinition('sentry.client.options', new Definition(stdClass::class, [$options]));
        }
        (new NowoSentryExtension())->load([['request_listener' => ['send_user_identifier' => $configured]]], $container);

        (new SentryServicePass())->process($container);

        self::assertSame($expected, $container->getDefinition(DefaultSentryUserContextProvider::class)->getArgument('$sendUserIdentifier'));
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
}
