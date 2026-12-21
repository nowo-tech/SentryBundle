<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\DependencyInjection\Compiler;

use Nowo\SentryBundle\DependencyInjection\Compiler\SentryUserInfoPass;
use Nowo\SentryBundle\DependencyInjection\NowoSentryExtension;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;
use stdClass;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Definition;

use function count;
use function implode;
use function restore_error_handler;
use function set_error_handler;

use const E_USER_DEPRECATED;

/**
 * On sentry-symfony 6.x the client does not collect user info against the bundle's settings; the host's value wins.
 */
final class SentryUserInfoPassTest extends TestCase
{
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

        (new SentryUserInfoPass())->process($container);

        self::assertSame($expected, $container->getDefinition(DefaultSentryUserContextProvider::class)->getArgument('$sendUserIdentifier'));
    }

    /**
     * @return iterable<string, array{string, array<string, mixed>, array<string, mixed>, array<string, mixed>, bool}>
     */
    public static function collectionPolicies(): iterable
    {
        $headers = ['http_headers' => ['request' => ['mode' => 'denyList', 'terms' => ['x-forwarded-for', 'x-real-ip']]]];
        $set     = ['data_collection' => ['user_info' => false] + $headers];
        $off     = ['data_collection' => ['user_info' => false]];
        $on      = ['data_collection' => ['user_info' => true]];
        $key     = ['data_collection' => ['queues' => false]];

        yield 'not configured' => [Sentry::class, [], [], $set, false];
        yield 'not configured, identifier opt-in' => [Sentry::class, ['send_user_identifier' => true], [], $set, false];
        yield 'other key only: follows the client' => [Sentry::class, [], $key, $key, false];
        yield 'other key only, set_user_info: false' => [Sentry::class, ['set_user_info' => false], $key, ['data_collection' => ['user_info' => false, 'queues' => false] + $headers], false];
        yield 'other key only, send_user_identifier: false' => [Sentry::class, ['send_user_identifier' => false], $key, ['data_collection' => ['user_info' => false, 'queues' => false] + $headers], false];
        yield 'headers of the host' => [Sentry::class, ['set_user_info' => false], ['data_collection' => ['http_headers' => ['request' => ['mode' => 'off']]]], ['data_collection' => ['user_info' => false, 'http_headers' => ['request' => ['mode' => 'off']]]], false];
        yield 'host true' => [Sentry::class, [], $on, $on, false];
        yield 'host true, set_user_info: false' => [Sentry::class, ['set_user_info' => false], $on, $on, true];
        yield 'host true, send_user_identifier: false' => [Sentry::class, ['send_user_identifier' => false], $on, $on, true];
        yield 'host false' => [Sentry::class, ['set_user_info' => false], $off, $off, false];
        yield '5.x, not configured' => [HubInterface::class, ['set_user_info' => false], [], [], false];
        yield '5.x, host true' => [HubInterface::class, ['set_user_info' => false], $on, $on, false];
    }

    /**
     * @param array<string, mixed> $listener
     * @param array<string, mixed> $options
     * @param array<string, mixed> $expected
     */
    #[DataProvider('collectionPolicies')]
    public function testTheClientCollectsUserInfoOnlyWhenTheHostWantsIt(string $registered, array $listener, array $options, array $expected, bool $warns): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition($registered, new Definition(stdClass::class));
        $container->setDefinition('sentry.client.options', new Definition(stdClass::class, [$options]));
        (new NowoSentryExtension())->load([['request_listener' => $listener]], $container);

        $messages = [];
        set_error_handler(static function (int $type, string $message) use (&$messages): bool {
            $messages[] = $message;

            return true;
        }, E_USER_DEPRECATED);
        try {
            (new SentryUserInfoPass())->process($container);
        } finally {
            restore_error_handler();
        }

        self::assertEquals($expected, $container->getDefinition('sentry.client.options')->getArgument(0));
        self::assertCount($warns ? 1 : 0, $messages);
        self::assertCount(count($messages), $container->getCompiler()->getLog());
        if ($warns) {
            self::assertStringContainsString('against nowo_sentry.request_listener.' . (isset($listener['set_user_info']) ? 'set_user_info' : 'send_user_identifier') . ': false', $messages[0]);
        }
    }

    public function testUnreadableClientOptionsAreLogged(): void
    {
        $container = new ContainerBuilder();
        $container->setDefinition(Sentry::class, new Definition(stdClass::class));

        (new SentryUserInfoPass())->process($container);

        self::assertStringContainsString('set sentry.options.data_collection.user_info yourself', implode("\n", $container->getCompiler()->getLog()));
    }
}
