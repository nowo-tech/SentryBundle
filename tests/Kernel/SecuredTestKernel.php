<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Kernel;

use Nowo\SentryBundle\NowoSentryBundle;
use Nowo\SentryBundle\Tests\Support\FailingController;
use Nowo\SentryBundle\Tests\Support\FailureProbe;
use Nowo\SentryBundle\Tests\Support\NoUserProvider;
use Nowo\SentryBundle\Tests\Support\RecordingTransport;
use Psr\Log\NullLogger;
use Sentry\SentryBundle\SentryBundle;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Bundle\SecurityBundle\SecurityBundle;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;
use Symfony\Component\Security\Core\User\InMemoryUser;

use function array_replace_recursive;
use function sys_get_temp_dir;

/**
 * A host with SecurityBundle: a lazy form-login firewall with user switching and a stateless HTTP Basic one, so the
 * listeners of sentry-symfony run next to the bundle's. Events stay in {@see RecordingTransport}; there is no DSN.
 */
final class SecuredTestKernel extends Kernel
{
    use MicroKernelTrait;

    /**
     * @param array<string, mixed> $requestListener nowo_sentry.request_listener configuration
     * @param array<string, mixed>|null $dataCollection sentry.options.data_collection (null = not configured)
     * @param bool $bundleFirst register this bundle before SentryBundle
     */
    public function __construct(
        private readonly string $id,
        private readonly array $requestListener,
        private readonly ?array $dataCollection,
        private readonly bool $bundleFirst,
    ) {
        parent::__construct('test', false);
    }

    public function registerBundles(): iterable
    {
        yield new FrameworkBundle();
        yield new SecurityBundle();
        if ($this->bundleFirst) {
            yield new NowoSentryBundle();
        }
        yield new SentryBundle();
        if (!$this->bundleFirst) {
            yield new NowoSentryBundle();
        }
    }

    public function getProjectDir(): string
    {
        return __DIR__;
    }

    public function getCacheDir(): string
    {
        return self::baseDir() . '/' . $this->id . '/cache';
    }

    public function getLogDir(): string
    {
        return self::baseDir() . '/' . $this->id . '/log';
    }

    public static function baseDir(): string
    {
        return sys_get_temp_dir() . '/nowo-sentry-secured-tests';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'test'                 => true,
            'secret'               => 'secured-kernel-test-value',
            'http_method_override' => false,
            'session'              => ['storage_factory_id' => 'session.storage.factory.mock_file'],
        ]);
        $container->extension('security', [
            'password_hashers' => [InMemoryUser::class => 'plaintext'],
            'providers'        => ['users' => ['memory' => ['users' => [
                'alice@example.com' => ['password' => 'test', 'roles' => ['ROLE_USER']],
                'root@example.com'  => ['password' => 'test', 'roles' => ['ROLE_USER', 'ROLE_ALLOWED_TO_SWITCH']],
            ]]]],
            'firewalls' => [
                'api'  => ['pattern' => '^/api', 'stateless' => true, 'http_basic' => true],
                'main' => ['lazy' => true, 'form_login' => ['login_path' => '/login', 'check_path' => '/login', 'default_target_path' => '/fail'], 'switch_user' => true],
            ],
        ]);
        $options = ['transport' => RecordingTransport::class];
        if ($this->dataCollection !== null) {
            $options['data_collection'] = $this->dataCollection;
        }
        $container->extension('sentry', ['register_error_handler' => false, 'options' => $options]);
        $container->extension('nowo_sentry', ['request_listener' => array_replace_recursive(['set_session_id' => false], $this->requestListener)]);

        // Two kernels with the same configuration would share one container class, whose lazy files are in the removed cache
        // directory of the first.
        $container->parameters()->set('test.kernel_id', $this->id);

        $services = $container->services()->defaults()->autowire()->autoconfigure()->public();
        $services->set('logger', NullLogger::class);
        $services->set(RecordingTransport::class);
        $services->set(FailureProbe::class);
        $services->set(NoUserProvider::class);
        $services->set(FailingController::class)->tag('controller.service_arguments');
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('fail', '/fail')->controller(FailingController::class);
        $routes->add('api', '/api/fail')->controller(FailingController::class);
        $routes->add('login', '/login')->controller(FailingController::class);
    }
}
