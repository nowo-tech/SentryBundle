<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Internal;

use Sentry\DataCollection\DataCollectionOptions;
use Sentry\DataCollection\DataCollectionPolicy;
use Sentry\EventId;
use Sentry\NoOpClient;
use Sentry\SentryBundle\Sentry;
use Sentry\Severity;
use Sentry\State\HubInterface;
use Throwable;

use function class_exists;

/**
 * The few Sentry SDK calls this bundle makes, on either SDK generation (since 1.13.2).
 *
 * - sentry-symfony 5.x (sentry-php 4): the `Sentry\State\HubInterface` service;
 * - sentry-symfony 6.x (sentry-php 5): hubs are gone; the `Sentry\SentryBundle\Sentry` service works on the isolation
 *   scope of the current request, command or message.
 *
 * Only one of the two types exists in an installation; naming the other one in a type or an `instanceof` is safe because
 * PHP does not load it.
 *
 * Callbacks receive a `SentryScope`: `Sentry\State\Scope` on 5.x, `Sentry\State\IsolationScope` (a `Scope`) on 6.x. The
 * alias is defined for PHPStan in tests/Support/phpstan-sentry-sdk.php; closures keep the native `Scope` type, valid on both.
 *
 * Worker mode: only the shared service is kept, never a scope or a client. The current ones are resolved on every call.
 *
 * @internal
 */
final class SentryGateway
{
    private function __construct(private readonly HubInterface|Sentry $sentry)
    {
    }

    /**
     * @return self|null null when no Sentry service is available (nothing can be reported)
     */
    public static function from(HubInterface|Sentry|null $sentry): ?self
    {
        return $sentry === null ? null : new self($sentry);
    }

    /**
     * Calls the callback with the current scope.
     *
     * @param callable(SentryScope): void $callback
     */
    public function configureScope(callable $callback): void
    {
        if ($this->sentry instanceof HubInterface) {
            $this->sentry->configureScope($callback);

            return;
        }

        $this->sentry->configureIsolationScope($callback);
    }

    /**
     * Calls the callback with a temporary copy of the current scope, dropped when it returns.
     *
     * @param callable(SentryScope): ?EventId $callback
     */
    public function withScope(callable $callback): ?EventId
    {
        return $this->sentry instanceof HubInterface
            ? $this->sentry->withScope($callback)
            : $this->sentry->withIsolationScope($callback);
    }

    public function captureException(Throwable $exception): ?EventId
    {
        return $this->sentry->captureException($exception);
    }

    public function captureMessage(string $message, Severity $level): ?EventId
    {
        return $this->sentry->captureMessage($message, $level);
    }

    /**
     * Whether the Sentry client collects user info (`data_collection.user_info`, or the 5.x `send_default_pii`); false
     * when no client is bound.
     */
    public function collectsUserInfo(): bool
    {
        if (!$this->sentry instanceof HubInterface) {
            $client = $this->sentry->getClient();

            // Its options are the SDK defaults, which collect user info: nobody configured that.
            return !$client instanceof NoOpClient && self::collectsUserInfoBy($client->getOptions()->getDataCollection());
        }

        // sentry/sentry 4.34+: `data_collection.user_info` wins over the legacy `send_default_pii`.
        if (class_exists(DataCollectionPolicy::class)) {
            return DataCollectionPolicy::fromHub($this->sentry)->shouldCollectUserInfo();
        }

        return $this->sentry->getClient()?->getOptions()->shouldSendDefaultPii() ?? false;
    }

    /**
     * Nullable so that it type-checks on either SDK: sentry-php 5 always returns the options.
     */
    private static function collectsUserInfoBy(?DataCollectionOptions $dataCollection): bool
    {
        return $dataCollection?->shouldCollectUserInfo() ?? false;
    }
}
