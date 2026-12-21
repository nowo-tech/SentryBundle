<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Integration;

use Nowo\SentryBundle\EventListener\SentryRequestListener;
use Nowo\SentryBundle\Service\ErrorReporterInterface;
use Nowo\SentryBundle\Tests\Kernel\PortsTestKernel;
use Nowo\SentryBundle\Tests\Support\RecordingTransport;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;

use function uniqid;

/**
 * With the installed sentry-symfony (5.x or 6.x), what the bundle reports reaches the Sentry transport. On 1.13.1 with
 * sentry-symfony 6 every service silently got no Sentry service: nothing was reported and nothing failed.
 */
final class SentryReportingTest extends TestCase
{
    private ?PortsTestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        (new Filesystem())->remove(PortsTestKernel::baseDir());
    }

    public function testReporterAndRequestListenerReachTheTransport(): void
    {
        $this->kernel = new PortsTestKernel(uniqid('reporting', true), [], static function (ContainerConfigurator $container): void {
            $container->extension('sentry', ['register_error_handler' => false, 'options' => ['transport' => RecordingTransport::class]]);
            $container->services()->set(RecordingTransport::class)->public();
        }, false);
        $this->kernel->boot();
        $container = $this->kernel->getContainer()->get('test.service_container');
        self::assertInstanceOf(ContainerInterface::class, $container);

        $listener = $container->get(SentryRequestListener::class);
        self::assertInstanceOf(SentryRequestListener::class, $listener);
        $listener->onKernelRequest(new RequestEvent($this->createStub(HttpKernelInterface::class), Request::create('https://shop.example.com/'), HttpKernelInterface::MAIN_REQUEST));

        $reporter = $container->get(ErrorReporterInterface::class);
        self::assertInstanceOf(ErrorReporterInterface::class, $reporter);
        self::assertTrue($reporter->captureException(new RuntimeException('payment gateway down'), ['order' => 'A-1']));

        $transport = $container->get(RecordingTransport::class);
        self::assertInstanceOf(RecordingTransport::class, $transport);
        self::assertCount(1, $transport->events);
        self::assertSame('payment gateway down', $transport->events[0]->getExceptions()[0]->getValue());
        self::assertSame('A-1', $transport->events[0]->getExtra()['order'] ?? null);
        self::assertSame('shop.example.com', $transport->events[0]->getTags()['domain'] ?? null);
    }
}
