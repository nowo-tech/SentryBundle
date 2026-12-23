<?php

declare(strict_types=1);

namespace Sentry\State;

use Sentry\EventId;
use Sentry\Severity;
use Throwable;

/**
 * Stand-in for the hub of sentry-php 4 (sentry-symfony 5.x), read by PHPStan only when sentry-php 5 is installed: the
 * methods the bundle calls. The CI cells on sentry-symfony 5 run the tests against the real interface.
 */
interface HubInterface
{
    public function getClient(): ?Sdk4Client;

    /**
     * @param callable(SentryScope): void $callback
     */
    public function configureScope(callable $callback): void;

    /**
     * @template T
     *
     * @param callable(SentryScope): T $callback
     *
     * @return T
     */
    public function withScope(callable $callback);

    public function captureException(Throwable $exception): ?EventId;

    public function captureMessage(string $message, ?Severity $level = null): ?EventId;
}

/**
 * The sentry-php 4 client, as far as the bundle reads it.
 */
interface Sdk4Client
{
    public function getOptions(): Sdk4Options;
}

/**
 * The sentry-php 4 options, as far as the bundle reads them (`send_default_pii` was removed in sentry-php 5).
 */
interface Sdk4Options
{
    public function shouldSendDefaultPii(): bool;
}
