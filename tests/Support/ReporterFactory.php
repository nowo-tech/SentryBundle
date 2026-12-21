<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Support;

use Nowo\SentryBundle\Service\SentryErrorReporter;
use Sentry\SentryBundle\Sentry;
use Sentry\State\HubInterface;

final readonly class ReporterFactory
{
    public function __construct(private HubInterface|Sentry $sentry)
    {
    }

    public static function create(HubInterface|Sentry $sentry): SentryErrorReporter
    {
        return new SentryErrorReporter($sentry);
    }

    public function make(): SentryErrorReporter
    {
        return self::create($this->sentry);
    }
}
