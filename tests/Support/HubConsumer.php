<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use Sentry\State\HubInterface;

/**
 * A service of the host that uses the same hub binding as its definitions of the bundle's classes.
 */
final readonly class HubConsumer
{
    public function __construct(
        public HubInterface $sentryHub,
    ) {
    }
}
