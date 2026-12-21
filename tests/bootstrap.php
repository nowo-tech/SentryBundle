<?php

declare(strict_types=1);
use Sentry\State\HubInterface;

require_once dirname(__DIR__) . '/vendor/autoload.php';

// sentry-symfony 5.x installed: stand-ins for the two 6.x types, so the 6.x code path is tested there too.
if (interface_exists(HubInterface::class)) {
    foreach (['Sentry\SentryBundle\Sentry' => 'Sentry', 'Sentry\NoOpClient' => 'NoOpClient'] as $class => $file) {
        if (!class_exists($class)) {
            require_once __DIR__ . '/Support/Sdk6/' . $file . '.php';
        }
    }
}
