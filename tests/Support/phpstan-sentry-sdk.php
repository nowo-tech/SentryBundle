<?php

declare(strict_types=1);

/**
 * PHPStan settings for the Sentry SDK generation in vendor/ (included by phpstan.neon.dist).
 *
 * The bundle supports sentry-symfony 5.x (sentry-php 4) and 6.x (sentry-php 5); PHPStan sees only the installed one.
 * The types of the other generation come from stand-ins, and `SentryScope` names the scope the callbacks receive:
 * `Sentry\State\Scope` on sentry-php 4, `Sentry\State\IsolationScope` on sentry-php 5 (where `Scope` is abstract).
 */
$sdk4 = is_file(dirname(__DIR__, 2) . '/vendor/sentry/sentry/src/State/HubInterface.php');

return [
    'parameters' => [
        'scanFiles' => $sdk4
            ? [__DIR__ . '/Sdk6/Sentry.php', __DIR__ . '/Sdk6/NoOpClient.php']
            : [__DIR__ . '/Sdk5/HubInterface.php'],
        'typeAliases' => [
            'SentryScope' => $sdk4 ? 'Sentry\State\Scope' : 'Sentry\State\IsolationScope',
        ],
    ],
];
