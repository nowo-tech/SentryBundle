<?php

declare(strict_types=1);

namespace Sentry;

/**
 * Stand-in for the unbound client of sentry-php 5, loaded only when sentry-php 4 is installed (see {@see SentryBundle\Sentry}).
 */
abstract class NoOpClient implements ClientInterface
{
}
