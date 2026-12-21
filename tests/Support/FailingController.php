<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use RuntimeException;

final class FailingController
{
    public function __invoke(): never
    {
        throw new RuntimeException('controller failed');
    }
}
