<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\Service;

use Exception;
use InvalidArgumentException;
use LogicException;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\Tests\Support\SentryApi;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;
use Sentry\EventId;
use Sentry\Severity;

use function array_key_exists;

use const JSON_THROW_ON_ERROR;

/**
 * Test case for SentryErrorReporter.
 *
 * @author Héctor Franco Aceituno <hectorfranco@nowo.tech>
 * @copyright 2026 Nowo.tech
 */
class SentryErrorReporterTest extends TestCase
{
    /**
     * Test that captureException successfully reports an exception.
     */
    public function testCaptureExceptionSuccess(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setExtra')
                    ->with('custom_message', 'Custom message');

                return $callback($scope);
            });

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->with($exception)
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, [], 'Custom message');

        $this->assertTrue($result);
    }

    /**
     * Test that captureException returns false when hub is null.
     */
    public function testCaptureExceptionWithNullHub(): void
    {
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test');
        $reporter  = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->captureException($exception));
    }

    /**
     * Test that captureMessage returns false when hub is null.
     */
    public function testCaptureMessageWithNullHub(): void
    {
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->captureMessage('Test', 'error'));
    }

    /**
     * Test that addBreadcrumb returns false when hub is null.
     */
    public function testAddBreadcrumbWithNullHub(): void
    {
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->addBreadcrumb('Test', 'info'));
    }

    /**
     * Test that setUser returns false when hub is null.
     */
    public function testSetUserWithNullHub(): void
    {
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->setUser(['id' => '1']));
    }

    /**
     * Test that setContext returns false when hub is null.
     */
    public function testSetContextWithNullHub(): void
    {
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->setContext(['key' => 'value']));
    }

    /**
     * Test that captureError returns false when hub is null.
     */
    public function testCaptureErrorWithNullHub(): void
    {
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter(null, $logger);

        $this->assertFalse($reporter->captureError('Test error', [], 'error'));
    }

    /**
     * Test that captureException handles Sentry failures gracefully.
     */
    public function testCaptureExceptionHandlesSentryFailure(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method('captureException')
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error')
            ->with(
                'Failed to capture exception in Sentry',
                $this->callback(static function ($context) {
                    return isset($context['original_exception']) && isset($context['sentry_error']);
                }),
            );

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception);

        $this->assertFalse($result);
    }

    /**
     * Test that captureException works without logger.
     */
    public function testCaptureExceptionWithoutLogger(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method('captureException')
            ->willThrowException(new RuntimeException('Sentry error'));

        $reporter = new SentryErrorReporter($hub, null);
        $result   = $reporter->captureException($exception);

        $this->assertFalse($result);
    }

    /**
     * Test that captureException adds context data.
     */
    public function testCaptureExceptionWithContext(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');
        $context   = ['key1' => 'value1', 'key2' => 'value2'];

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(2))
                    ->method('setExtra')
                    ->willReturnSelf();

                return $callback($scope);
            });

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, $context);

        $this->assertTrue($result);
    }

    /**
     * Test that captureMessage successfully reports a message.
     */
    public function testCaptureMessageSuccess(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureMessage')
            ->with('Test message', $this->isInstanceOf(Severity::class))
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error');

        $this->assertTrue($result);
    }

    /**
     * Test that captureMessage handles Sentry failures gracefully.
     */
    public function testCaptureMessageHandlesSentryFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method('captureMessage')
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error')
            ->with(
                'Failed to capture message in Sentry',
                $this->callback(static function ($context) {
                    return isset($context['message']) && isset($context['level']);
                }),
            );

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error');

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage adds context data.
     */
    public function testCaptureMessageWithContext(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = ['key1' => 'value1'];

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setExtra')
                    ->willReturnSelf();

                return $callback($scope);
            });

        $hub->expects($this->once())
            ->method('captureMessage')
            ->willReturn(EventId::generate());

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error', $context);

        $this->assertTrue($result);
    }

    /**
     * Test that captureError is a convenience method for captureMessage.
     */
    public function testCaptureError(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(static fn (callable $callback): mixed => $callback(SentryApi::newScope()));
        $hub->expects($this->once())
            ->method('captureMessage')
            ->willReturn(EventId::generate());

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureError('Test error', ['context' => 'data']);

        $this->assertTrue($result);
    }

    /**
     * Test that addBreadcrumb successfully adds a breadcrumb.
     */
    public function testAddBreadcrumbSuccess(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);
        $scope  = $this->createMock(SentryApi::scopeClass());
        $scope->method('addBreadcrumb')->willReturnSelf();

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willReturnCallback(static function (callable $callback) use ($scope): void {
                $callback($scope);
            });

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('Test breadcrumb', 'info', ['data' => 'value']);

        $this->assertTrue($result);
    }

    /**
     * Test that addBreadcrumb handles Sentry failures gracefully.
     */
    public function testAddBreadcrumbHandlesSentryFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('Test breadcrumb', 'info');

        $this->assertFalse($result);
    }

    /**
     * Test addBreadcrumb with different log levels to cover mapLogLevelToBreadcrumbLevel branches.
     */
    public function testAddBreadcrumbWithVariousLevels(): void
    {
        $scope = $this->createMock(SentryApi::scopeClass());
        $scope->method('addBreadcrumb')->willReturnSelf();
        $hub = $this->createMock(SentryApi::serviceId());
        $hub->method(SentryApi::configureScope())->willReturnCallback(static function (callable $cb) use ($scope) {
            $cb($scope);
        });
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter($hub, $logger);

        $this->assertTrue($reporter->addBreadcrumb('d', 'debug'));
        $this->assertTrue($reporter->addBreadcrumb('w', 'warning'));
        $this->assertTrue($reporter->addBreadcrumb('w2', 'warn'));
        $this->assertTrue($reporter->addBreadcrumb('e', 'error'));
        $this->assertTrue($reporter->addBreadcrumb('f', 'fatal'));
        $this->assertTrue($reporter->addBreadcrumb('c', 'critical'));
    }

    /**
     * Test that when Sentry fails and logger also throws, reporter returns false without propagating.
     */
    public function testAddBreadcrumbWhenLoggerThrows(): void
    {
        $hub = $this->createMock(SentryApi::serviceId());
        $hub->method(SentryApi::configureScope())->willThrowException(new RuntimeException('Sentry error'));

        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error')->willThrowException(new RuntimeException('Logger error'));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('Test', 'info');

        $this->assertFalse($result);
    }

    /**
     * Test that setUser successfully sets user context.
     */
    public function testSetUserSuccess(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $logger   = $this->createMock(LoggerInterface::class);
        $userData = ['id' => '123', 'username' => 'testuser'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) use ($userData) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setUser')
                    ->with($userData);
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setUser($userData);

        $this->assertTrue($result);
    }

    /**
     * Test that setUser handles Sentry failures gracefully.
     */
    public function testSetUserHandlesSentryFailure(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $logger   = $this->createMock(LoggerInterface::class);
        $userData = ['id' => '123', 'email' => 'jane@example.com'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error')
            ->with('Failed to set user context in Sentry', $this->callback(static function (array $context): bool {
                return $context['user_data_keys'] === ['id', 'email']
                    && !array_key_exists('user_data', $context)
                    && !str_contains(json_encode($context, JSON_THROW_ON_ERROR), 'jane@example.com');
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setUser($userData);

        $this->assertFalse($result);
    }

    /**
     * Test that setContext successfully sets context data.
     */
    public function testSetContextSuccess(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = ['key1' => 'value1', 'key2' => 'value2'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(2))
                    ->method('setExtra')
                    ->willReturnSelf();
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setContext($context);

        $this->assertTrue($result);
    }

    /**
     * Test that setContext handles Sentry failures gracefully.
     */
    public function testSetContextHandlesSentryFailure(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = ['key1' => 'value1', 'api_token' => 's3cr3t'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error')
            ->with('Failed to set context in Sentry', $this->callback(static function (array $logContext): bool {
                return $logContext['context_keys'] === ['key1', 'api_token']
                    && !array_key_exists('context', $logContext)
                    && !str_contains(json_encode($logContext, JSON_THROW_ON_ERROR), 's3cr3t');
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setContext($context);

        $this->assertFalse($result);
    }

    /**
     * Test that mapLogLevelToSentryLevel maps levels correctly.
     */
    public function testMapLogLevelToSentryLevel(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $reporter = new SentryErrorReporter($hub, $logger);

        // Test all level mappings
        $hub->expects($this->exactly(6))
            ->method('captureMessage')
            ->willReturn(EventId::generate());

        $reporter->captureMessage('debug', 'debug');
        $reporter->captureMessage('info', 'info');
        $reporter->captureMessage('warning', 'warning');
        $reporter->captureMessage('warn', 'warn');
        $reporter->captureMessage('error', 'error');
        $reporter->captureMessage('fatal', 'fatal');
    }

    /**
     * Test that default level is error for unknown levels.
     */
    public function testMapLogLevelToSentryLevelDefault(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureMessage')
            ->with('Test', $this->isInstanceOf(Severity::class))
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $reporter->captureMessage('Test', 'unknown-level');
    }

    /**
     * Test that captureException returns false when eventId is null.
     */
    public function testCaptureExceptionReturnsFalseWhenEventIdIsNull(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method('captureException')
            ->with($exception)
            ->willReturn(null);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception);

        $this->assertFalse($result);
    }

    /**
     * Test that captureException works without context and message.
     */
    public function testCaptureExceptionWithoutContextAndMessage(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->never())
            ->method(SentryApi::withScope());

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->with($exception)
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception);

        $this->assertTrue($result);
    }

    /**
     * Test that captureException handles configureScope failure.
     */
    public function testCaptureExceptionHandlesConfigureScopeFailure(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willThrowException(new RuntimeException('Scope error'));

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, ['key' => 'value']);

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage returns false when eventId is null.
     */
    public function testCaptureMessageReturnsFalseWhenEventIdIsNull(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method('captureMessage')
            ->willReturn(null);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error');

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage works without context.
     */
    public function testCaptureMessageWithoutContext(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->never())
            ->method(SentryApi::withScope());

        $hub->expects($this->once())
            ->method('captureMessage')
            ->willReturn(EventId::generate());

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error');

        $this->assertTrue($result);
    }

    /**
     * Test that captureMessage handles configureScope failure.
     */
    public function testCaptureMessageHandlesConfigureScopeFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willThrowException(new RuntimeException('Scope error'));

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test message', 'error', ['key' => 'value']);

        $this->assertFalse($result);
    }

    /**
     * Test that addBreadcrumb works without data.
     */
    public function testAddBreadcrumbWithoutData(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);
        $scope  = $this->createMock(SentryApi::scopeClass());
        $scope->method('addBreadcrumb')->willReturnSelf();

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willReturnCallback(static function (callable $callback) use ($scope): void {
                $callback($scope);
            });

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('Test breadcrumb', 'info');

        $this->assertTrue($result);
    }

    /**
     * Test that addBreadcrumb handles configureScope failure.
     */
    public function testAddBreadcrumbHandlesConfigureScopeFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Scope error'));

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('Test breadcrumb', 'info');

        $this->assertFalse($result);
    }

    /**
     * Test that setContext works with empty array.
     */
    public function testSetContextWithEmptyArray(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->never())
                    ->method('setExtra');
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setContext([]);

        $this->assertTrue($result);
    }

    /**
     * Test that setUser works with empty array.
     */
    public function testSetUserWithEmptyArray(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setUser')
                    ->with([]);
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setUser([]);

        $this->assertTrue($result);
    }

    /**
     * Test that setUser works without logger.
     */
    public function testSetUserWithoutLogger(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $userData = ['id' => '123'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $reporter = new SentryErrorReporter($hub, null);
        $result   = $reporter->setUser($userData);

        $this->assertFalse($result);
    }

    /**
     * Test that setContext works without logger.
     */
    public function testSetContextWithoutLogger(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $context = ['key1' => 'value1'];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $reporter = new SentryErrorReporter($hub, null);
        $result   = $reporter->setContext($context);

        $this->assertFalse($result);
    }

    /**
     * Test that addBreadcrumb works without logger.
     */
    public function testAddBreadcrumbWithoutLogger(): void
    {
        $hub = $this->createMock(SentryApi::serviceId());

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willThrowException(new RuntimeException('Sentry error'));

        $reporter = new SentryErrorReporter($hub, null);
        $result   = $reporter->addBreadcrumb('Test breadcrumb', 'info');

        $this->assertFalse($result);
    }

    /**
     * Test that logError handles logger failure gracefully.
     */
    public function testLogErrorHandlesLoggerFailure(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method('captureException')
            ->willThrowException(new RuntimeException('Sentry error'));

        $logger->expects($this->once())
            ->method('error')
            ->willThrowException(new RuntimeException('Logger error'));

        // Should not throw, even if logger fails
        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception);

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage handles configureScope failure with context.
     */
    public function testCaptureMessageHandlesConfigureScopeFailureWithContext(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willThrowException(new RuntimeException('Scope error'));

        $hub->expects($this->never())
            ->method('captureMessage');

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Test', 'error', ['key' => 'value']);

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage supports critical level.
     */
    public function testCaptureMessageWithCriticalLevel(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureMessage')
            ->with('Critical message', $this->isInstanceOf(Severity::class))
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('Critical message', 'critical');

        $this->assertTrue($result);
    }

    /**
     * Test that captureException with only message (no context).
     */
    public function testCaptureExceptionWithOnlyMessage(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setExtra')
                    ->with('custom_message', 'Only message');

                return $callback($scope);
            });

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, [], 'Only message');

        $this->assertTrue($result);
    }

    /**
     * Test that captureException with only context (no message).
     */
    public function testCaptureExceptionWithOnlyContext(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');
        $context   = ['key' => 'value'];

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->once())
                    ->method('setExtra')
                    ->with('key', 'value');

                return $callback($scope);
            });

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, $context);

        $this->assertTrue($result);
    }

    /**
     * Test that captureException with both context and message works correctly.
     */
    public function testCaptureExceptionWithContextAndMessage(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');
        $context   = ['key1' => 'value1', 'key2' => 'value2'];

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(3))
                    ->method('setExtra')
                    ->willReturnSelf();

                return $callback($scope);
            });

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureException')
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, $context, 'Custom message');

        $this->assertTrue($result);
    }

    /**
     * Test that captureException works with different exception types.
     */
    public function testCaptureExceptionWithDifferentExceptionTypes(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $exceptions = [
            new InvalidArgumentException('Invalid argument'),
            new LogicException('Logic error'),
            new RuntimeException('Runtime error'),
            new Exception('Generic exception'),
        ];

        foreach ($exceptions as $exception) {
            $hub     = $this->createMock(SentryApi::serviceId());
            $eventId = EventId::generate();
            $hub->expects($this->once())
                ->method('captureException')
                ->with($exception)
                ->willReturn($eventId);

            $reporter = new SentryErrorReporter($hub, $logger);
            $result   = $reporter->captureException($exception);

            $this->assertTrue($result);
        }
    }

    /**
     * Test that captureMessage works with all severity levels.
     */
    public function testCaptureMessageWithAllSeverityLevels(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $levels = ['debug', 'info', 'warning', 'warn', 'error', 'fatal', 'critical'];

        foreach ($levels as $level) {
            $hub     = $this->createMock(SentryApi::serviceId());
            $eventId = EventId::generate();
            $hub->expects($this->once())
                ->method('captureMessage')
                ->with('Test message', $this->isInstanceOf(Severity::class))
                ->willReturn($eventId);

            $reporter = new SentryErrorReporter($hub, $logger);
            $result   = $reporter->captureMessage('Test message', $level);

            $this->assertTrue($result);
        }
    }

    /**
     * Test that setContext handles different data types in context.
     */
    public function testSetContextWithDifferentDataTypes(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = [
            'string'  => 'value',
            'integer' => 123,
            'float'   => 45.67,
            'boolean' => true,
            'array'   => ['nested' => 'data'],
            'null'    => null,
        ];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(6))
                    ->method('setExtra')
                    ->willReturnSelf();
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setContext($context);

        $this->assertTrue($result);
    }

    /**
     * Test that constructor accepts null logger.
     */
    public function testConstructorWithNullLogger(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $reporter = new SentryErrorReporter($hub, null);

        $this->assertInstanceOf(SentryErrorReporter::class, $reporter);
    }

    /**
     * Test that constructor accepts logger.
     */
    public function testConstructorWithLogger(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $logger   = $this->createMock(LoggerInterface::class);
        $reporter = new SentryErrorReporter($hub, $logger);

        $this->assertInstanceOf(SentryErrorReporter::class, $reporter);
    }

    /**
     * Test that constructor accepts empty config.
     */
    public function testConstructorWithEmptyConfig(): void
    {
        $hub      = $this->createMock(SentryApi::serviceId());
        $reporter = new SentryErrorReporter($hub, null);

        $this->assertInstanceOf(SentryErrorReporter::class, $reporter);
    }

    /**
     * Test that captureMessage with empty string message.
     */
    public function testCaptureMessageWithEmptyString(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureMessage')
            ->with('', $this->isInstanceOf(Severity::class))
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureMessage('', 'error');

        $this->assertTrue($result);
    }

    /**
     * Test that addBreadcrumb with empty message.
     */
    public function testAddBreadcrumbWithEmptyMessage(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);
        $scope  = $this->createMock(SentryApi::scopeClass());
        $scope->method('addBreadcrumb')->willReturnSelf();

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willReturnCallback(static function (callable $callback) use ($scope): void {
                $callback($scope);
            });

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->addBreadcrumb('', 'info');

        $this->assertTrue($result);
    }

    /**
     * Test that captureException handles configureScope failure when adding context.
     */
    public function testCaptureExceptionHandlesConfigureScopeFailureWhenAddingContext(): void
    {
        $hub       = $this->createMock(SentryApi::serviceId());
        $logger    = $this->createMock(LoggerInterface::class);
        $exception = new RuntimeException('Test exception');

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willThrowException(new RuntimeException('Scope error'));

        $hub->expects($this->never())
            ->method('captureException');

        $logger->expects($this->once())
            ->method('error');

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureException($exception, ['key' => 'value']);

        $this->assertFalse($result);
    }

    /**
     * Test that captureMessage handles mapLogLevelToSentryLevel failure.
     */
    public function testCaptureMessageHandlesMapLogLevelFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);

        // This should not happen in practice, but we test the default case
        $eventId = EventId::generate();
        $hub->expects($this->once())
            ->method('captureMessage')
            ->with('Test', $this->isInstanceOf(Severity::class))
            ->willReturn($eventId);

        $reporter = new SentryErrorReporter($hub, $logger);
        // Use an unknown level to trigger default case
        $result = $reporter->captureMessage('Test', 'unknown-level-xyz');

        $this->assertTrue($result);
    }

    /**
     * Test that addBreadcrumb handles mapLogLevelToSentryLevel failure.
     */
    public function testAddBreadcrumbHandlesMapLogLevelFailure(): void
    {
        $hub    = $this->createMock(SentryApi::serviceId());
        $logger = $this->createMock(LoggerInterface::class);
        $scope  = $this->createMock(SentryApi::scopeClass());
        $scope->method('addBreadcrumb')->willReturnSelf();

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->willReturnCallback(static function (callable $callback) use ($scope): void {
                $callback($scope);
            });

        $reporter = new SentryErrorReporter($hub, $logger);
        // Use an unknown level to trigger default case
        $result = $reporter->addBreadcrumb('Test', 'unknown-level-xyz');

        $this->assertTrue($result);
    }

    /**
     * Test that setContext with numeric keys converts them to strings.
     */
    public function testSetContextWithNumericKeys(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = [
            0            => 'value0',
            1            => 'value1',
            'string_key' => 'value2',
        ];

        $hub->expects($this->once())
            ->method(SentryApi::configureScope())
            ->with($this->callback(function ($callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(3))
                    ->method('setExtra')
                    ->willReturnSelf();
                $callback($scope);

                return true;
            }));

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->setContext($context);

        $this->assertTrue($result);
    }

    /**
     * Test that captureError passes context correctly.
     */
    public function testCaptureErrorPassesContextCorrectly(): void
    {
        $hub     = $this->createMock(SentryApi::serviceId());
        $logger  = $this->createMock(LoggerInterface::class);
        $context = ['key1' => 'value1', 'key2' => 'value2'];

        $hub->expects($this->once())
            ->method(SentryApi::withScope())
            ->willReturnCallback(function (callable $callback) {
                $scope = $this->createMock(SentryApi::scopeClass());
                $scope->expects($this->exactly(2))
                    ->method('setExtra')
                    ->willReturnSelf();

                return $callback($scope);
            });

        $hub->expects($this->once())
            ->method('captureMessage')
            ->willReturn(EventId::generate());

        $reporter = new SentryErrorReporter($hub, $logger);
        $result   = $reporter->captureError('Test error', $context, 'error');

        $this->assertTrue($result);
    }
}
