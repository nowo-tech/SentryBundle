<?php

declare(strict_types=1);

namespace Sentry\SentryBundle;

use LogicException;
use Sentry\ClientInterface;
use Sentry\EventId;
use Sentry\Severity;
use Sentry\State\Hub;
use Sentry\State\Scope;
use Throwable;

/**
 * Stand-in for the service of sentry-symfony 6.x, loaded only when 5.x is installed (tests/bootstrap.php) and read by
 * PHPStan: the methods the bundle calls, backed by a 5.x hub. The CI cells on sentry-symfony 6 run the same tests
 * against the real class.
 */
class Sentry
{
    public function __construct(private readonly Hub $hub = new Hub())
    {
    }

    public function getClient(): ClientInterface
    {
        return $this->hub->getClient() ?? throw new LogicException('Bind a client to the stand-in.');
    }

    /**
     * @param callable(Scope): void $callback
     */
    public function configureIsolationScope(callable $callback): void
    {
        $this->hub->configureScope($callback);
    }

    /**
     * @template T
     *
     * @param callable(Scope): T $callback
     *
     * @return T
     */
    public function withIsolationScope(callable $callback): mixed
    {
        return $this->hub->withScope($callback);
    }

    public function captureException(Throwable $exception): ?EventId
    {
        return $this->hub->captureException($exception);
    }

    public function captureMessage(string $message, ?Severity $level = null): ?EventId
    {
        return $this->hub->captureMessage($message, $level);
    }
}
