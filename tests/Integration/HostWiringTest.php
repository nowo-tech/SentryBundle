<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Integration;

use Closure;
use Nowo\SentryBundle\Service\SentryErrorReporter;
use Nowo\SentryBundle\Tests\Kernel\PortsTestKernel;
use Nowo\SentryBundle\Tests\Support\RecordingTransport;
use Nowo\SentryBundle\Tests\Support\ReporterFactory;
use Nowo\SentryBundle\Tests\Support\SentryApi;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use stdClass;
use Symfony\Component\DependencyInjection\Compiler\CompilerPassInterface;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\Filesystem\Filesystem;

use function Symfony\Component\DependencyInjection\Loader\Configurator\service;
use function uniqid;

/**
 * Definitions of the bundle's classes made by the host build and report, whatever way they get the Sentry service.
 */
final class HostWiringTest extends TestCase
{
    private ?PortsTestKernel $kernel = null;

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        (new Filesystem())->remove(PortsTestKernel::baseDir());
    }

    /**
     * @return iterable<string, array{Closure(ContainerConfigurator): void}>
     */
    public static function wirings(): iterable
    {
        yield 'autowired' => [static function (ContainerConfigurator $container): void {
            $container->services()->set('host.reporter', SentryErrorReporter::class)->autowire()->public();
        }];
        yield 'autowired with a factory' => [static function (ContainerConfigurator $container): void {
            $container->services()->set('host.reporter', SentryErrorReporter::class)->autowire()->public()
                ->factory([ReporterFactory::class, 'create'])->args([service(SentryApi::serviceId())]);
        }];
        yield 'autowired with a factory without arguments' => [static function (ContainerConfigurator $container): void {
            $container->services()->set(ReporterFactory::class)->args([service(SentryApi::serviceId())]);
            $container->services()->set('host.reporter', SentryErrorReporter::class)->autowire()->public()
                ->factory([service(ReporterFactory::class), 'make']);
        }];
        yield 'bound by name' => [static function (ContainerConfigurator $container): void {
            $container->services()->defaults()->autowire()->bind('$sentryHub', service(SentryApi::serviceId()))
                ->set('host.reporter', SentryErrorReporter::class)->public();
        }];
        yield 'bound by type' => [static function (ContainerConfigurator $container): void {
            $container->services()->defaults()->autowire()->bind(SentryApi::serviceId(), service(SentryApi::serviceId()))
                ->set('host.reporter', SentryErrorReporter::class)->public();
        }];
        yield 'bound by type and name, not autowired' => [static function (ContainerConfigurator $container): void {
            $container->services()->defaults()->bind(SentryApi::serviceId() . ' $sentryHub', service(SentryApi::serviceId()))
                ->set('host.reporter', SentryErrorReporter::class)->public();
        }];
        foreach (['type' => SentryApi::serviceId(), 'name' => '$sentryHub', 'type and name' => SentryApi::serviceId() . ' $sentryHub'] as $name => $key) {
            yield 'child of a parent bound by ' . $name => [static function (ContainerConfigurator $container) use ($key): void {
                $container->services()->set('host.parent', SentryErrorReporter::class)->abstract()->bind($key, service(SentryApi::serviceId()));
                $container->services()->set('host.reporter')->parent('host.parent')->autowire()->public();
            }];
            yield 'child with the class, of a parent bound by ' . $name => [static function (ContainerConfigurator $container) use ($key): void {
                $container->services()->set('host.parent')->abstract()->bind($key, service(SentryApi::serviceId()));
                $container->services()->set('host.reporter', SentryErrorReporter::class)->parent('host.parent')->autowire()->public();
            }];
        }
        yield 'class in a parameter' => [static function (ContainerConfigurator $container): void {
            $container->parameters()->set('app.reporter_class', SentryErrorReporter::class);
            $container->services()->set('host.reporter', '%app.reporter_class%')->autowire()->public();
        }];
    }

    public function testAnUnrelatedClassSetByALaterPassBuilds(): void
    {
        $this->kernel = new PortsTestKernel(uniqid('wiring', true), [], static function (ContainerConfigurator $container): void {
            $container->services()->set('host.late', '%app.class_set_later%')->public();
        }, false, new class implements CompilerPassInterface {
            public function process(ContainerBuilder $container): void
            {
                $container->setParameter('app.class_set_later', stdClass::class);
            }
        });
        $this->kernel->boot();

        self::assertInstanceOf(stdClass::class, $this->kernel->getContainer()->get('host.late'));
    }

    /**
     * @param Closure(ContainerConfigurator): void $wiring
     */
    #[DataProvider('wirings')]
    public function testTheHostReporterReachesTheTransport(Closure $wiring): void
    {
        $this->kernel = new PortsTestKernel(uniqid('wiring', true), [], static function (ContainerConfigurator $container) use ($wiring): void {
            $container->extension('sentry', ['register_error_handler' => false, 'options' => ['transport' => RecordingTransport::class]]);
            $container->services()->set(RecordingTransport::class)->public();
            $wiring($container);
        }, false);
        $this->kernel->boot();

        $reporter = $this->kernel->getContainer()->get('host.reporter');
        self::assertInstanceOf(SentryErrorReporter::class, $reporter);
        self::assertTrue($reporter->captureException(new RuntimeException('host failure')));

        $transport = $this->kernel->getContainer()->get(RecordingTransport::class);
        self::assertInstanceOf(RecordingTransport::class, $transport);
        self::assertCount(1, $transport->events);
    }
}
