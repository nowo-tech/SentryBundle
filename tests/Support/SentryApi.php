<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\ClientInterface;
use Sentry\Event;
use Sentry\NoOpClient;
use Sentry\SentryBundle\Sentry;
use Sentry\SentrySdk;
use Sentry\State\Hub;
use Sentry\State\HubInterface;
use Sentry\State\IsolationScope;
use Sentry\State\Scope;
use Sentry\UserDataBag;

use function interface_exists;

/**
 * The Sentry SDK generation installed, so every test runs unchanged on sentry-symfony 5.x (hub) and 6.x (`Sentry`
 * service, isolation scope).
 */
final class SentryApi
{
    /** True on sentry-symfony 5.x / sentry-php 4. */
    public static function hasHub(): bool
    {
        return interface_exists(HubInterface::class);
    }

    /**
     * Type to mock, and id of the service the official bundle registers.
     *
     * @return class-string
     */
    public static function serviceId(): string
    {
        return self::hasHub() ? HubInterface::class : Sentry::class;
    }

    /** @return class-string<Scope> */
    public static function scopeClass(): string
    {
        return self::hasHub() ? Scope::class : IsolationScope::class;
    }

    public static function configureScope(): string
    {
        return self::hasHub() ? 'configureScope' : 'configureIsolationScope';
    }

    public static function withScope(): string
    {
        return self::hasHub() ? 'withScope' : 'withIsolationScope';
    }

    public static function newScope(): Scope
    {
        $class = self::scopeClass();

        return new $class();
    }

    /**
     * A real service with its own empty scope (on 6.x the SDK state is global: the last one created is the current one).
     */
    public static function newService(?ClientInterface $client = null): HubInterface|Sentry
    {
        if (self::hasHub()) {
            return new Hub($client);
        }

        SentrySdk::init($client);

        return new class($client ?? new NoOpClient()) extends Sentry {
            public function __construct(private readonly ClientInterface $boundClient)
            {
            }

            public function getClient(?IsolationScope $isolationScope = null): ClientInterface
            {
                return $this->boundClient;
            }
        };
    }

    /** A service whose client cannot be read. */
    public static function brokenService(): HubInterface|Sentry
    {
        if (self::hasHub()) {
            return new class extends Hub {
                public function getClient(): ?ClientInterface
                {
                    throw new RuntimeException('boom');
                }
            };
        }

        return new class extends Sentry {
            public function getClient(?IsolationScope $isolationScope = null): ClientInterface
            {
                throw new RuntimeException('boom');
            }
        };
    }

    /**
     * sentry-php 5 has no user segment: the `segment` key is kept as metadata.
     *
     * @return array{?string, array<string, mixed>}
     */
    public static function segmentAndMetadata(?UserDataBag $user): array
    {
        $metadata = $user?->getMetadata() ?? [];
        if (self::hasHub()) {
            return [$user?->getSegment(), $metadata];
        }

        $segment = $metadata['segment'] ?? null;
        unset($metadata['segment']);

        return [$segment, $metadata];
    }

    /** A client without a DSN: nothing is ever sent. */
    public static function client(bool $collectsUserInfo): ClientInterface
    {
        return ClientBuilder::create(self::hasHub() ? ['send_default_pii' => $collectsUserInfo] : ['data_collection' => ['user_info' => $collectsUserInfo]])->getClient();
    }

    /**
     * @param callable(Scope): void $callback
     */
    public static function scope(HubInterface|Sentry $service, callable $callback): void
    {
        $service->{self::configureScope()}($callback);
    }

    /**
     * Extra data an event captured with this scope carries.
     *
     * @return array<string, mixed>
     */
    public static function extraOf(Scope $scope): array
    {
        if (self::hasHub()) {
            return $scope->applyToEvent(Event::createEvent())?->getExtra() ?? [];
        }

        $event = null;
        SentrySdk::init(ClientBuilder::create([
            'default_integrations' => false,
            'before_send'          => static function (Event $sent) use (&$event): ?Event {
                $event = $sent;

                return null;
            },
        ])->getClient());
        \Sentry\withIsolationScope(static fn (): mixed => \Sentry\captureMessage('probe'), $scope);

        return $event?->getExtra() ?? [];
    }
}
