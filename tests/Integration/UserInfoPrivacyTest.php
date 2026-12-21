<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Integration;

use Nowo\SentryBundle\Tests\Kernel\SecuredTestKernel;
use Nowo\SentryBundle\Tests\Support\NoUserProvider;
use Nowo\SentryBundle\Tests\Support\RecordingTransport;
use Nowo\SentryBundle\Tests\Support\SentryApi;
use Nowo\SentryBundle\User\DefaultSentryUserContextProvider;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Symfony\Component\Filesystem\Filesystem;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

use function array_change_key_case;
use function array_filter;
use function hash_hmac;
use function json_encode;
use function uniqid;

use const JSON_THROW_ON_ERROR;

/**
 * What reaches the Sentry transport about the user when the listeners of sentry-symfony and of this bundle run together
 * in a host with SecurityBundle: a login, a normal request, an impersonated one, stateless ones and an anonymous one,
 * in one process and one kernel whose services are never reset, with the bundles registered in either order.
 *
 * Each case has its own process: the SDK installs its integrations once per process, bound to the first kernel's request.
 */
#[RunTestsInSeparateProcesses]
final class UserInfoPrivacyTest extends TestCase
{
    private const NOBODY = ['id' => null, 'username' => null, 'ip' => null, 'metadata' => []];

    private ?SecuredTestKernel $kernel = null;

    /** @var array<string, string> */
    private array $cookies = [];

    protected function tearDown(): void
    {
        $this->kernel?->shutdown();
        $this->kernel = null;
        (new Filesystem())->remove(SecuredTestKernel::baseDir());
    }

    /**
     * Configurations with which no identifier, impersonator or IP address may be sent, and whether the bundle sends its
     * pseudonymous id.
     *
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>|null, bool, bool}>
     */
    public static function privateConfigurations(): iterable
    {
        $configurations = [
            'defaults'                                     => [[], null, true],
            'send_user_identifier: false'                  => [['send_user_identifier' => false], null, true],
            'set_user_info: false'                         => [['set_user_info' => false], null, false],
            'provider without user'                        => [['user_context_provider' => NoUserProvider::class], null, false],
            'send_user_identifier: false, other key'       => [['send_user_identifier' => false], ['queues' => false], true],
            'set_user_info: false, other key'              => [['set_user_info' => false], ['queues' => false], false],
            'send_user_identifier: false, user_info false' => [['send_user_identifier' => false], ['user_info' => false], true],
            'set_user_info: false, user_info false'        => [['set_user_info' => false], ['user_info' => false], false],
        ];
        foreach ($configurations as $name => [$listener, $dataCollection, $pseudonymous]) {
            // sentry-symfony 5.x: the SDK defaults are the reference; its data collection is not changed by the bundle.
            if ($dataCollection !== null && SentryApi::hasHub()) {
                continue;
            }
            yield $name . ', SentryBundle first' => [$listener, $dataCollection, $pseudonymous, false];
            yield $name . ', this bundle first' => [$listener, $dataCollection, $pseudonymous, true];
        }
    }

    /**
     * @param array<string, mixed> $listener
     * @param array<string, mixed>|null $dataCollection
     */
    #[DataProvider('privateConfigurations')]
    public function testNoRequestSendsTheIdentifierTheImpersonatorOrTheIpAddress(array $listener, ?array $dataCollection, bool $pseudonymous, bool $bundleFirst): void
    {
        $users = $this->usersSent($listener, $dataCollection, $bundleFirst);

        $alice = $pseudonymous ? ['id' => self::pseudonym('alice@example.com')] + self::NOBODY : self::NOBODY;
        $root  = $pseudonymous ? ['id' => self::pseudonym('root@example.com')] + self::NOBODY : self::NOBODY;
        self::assertSame([
            'login'                        => self::NOBODY,
            'normal'                       => $root,
            'impersonated'                 => $alice,
            'stateless'                    => $alice,
            'stateless, before the bundle' => self::NOBODY,
            'anonymous'                    => self::NOBODY,
        ], $users);
    }

    /**
     * @param array<string, mixed> $listener
     * @param array<string, mixed>|null $dataCollection
     */
    #[DataProvider('headerConfigurations')]
    public function testTheHeadersOfAProxyDoNotCarryTheIpAddress(array $listener, ?array $dataCollection): void
    {
        $this->boot($listener, $dataCollection, false);

        $request = $this->send(Request::create('/fail', 'GET', [], [], [], [
            'HTTP_X_FORWARDED_FOR' => '203.0.113.7, 198.51.100.9',
            'HTTP_X_REAL_IP'       => '203.0.113.7',
            'HTTP_AUTHORIZATION'   => 'Custom test-authorization-value',
            'HTTP_COOKIE'          => 'preference=test-cookie-value',
            'HTTP_X_CSRF_TOKEN'    => 'test-csrf-value',
            'HTTP_X_HOST_HEADER'   => 'kept',
        ]))->getRequest();
        $headers = array_change_key_case($request['headers'] ?? []);

        // The filter adds to the SDK's own list and leaves other headers alone.
        self::assertSame(['kept'], $headers['x-host-header'] ?? null);
        foreach (['203.0.113.7', '198.51.100.9', 'test-authorization-value', 'test-cookie-value'] as $value) {
            self::assertStringNotContainsString($value, json_encode($request, JSON_THROW_ON_ERROR));
        }
        if (!SentryApi::hasHub()) {
            // 5.x has no name-based filter.
            self::assertStringNotContainsString('test-csrf-value', json_encode($request, JSON_THROW_ON_ERROR));
        }
    }

    /**
     * @return iterable<string, array{array<string, mixed>, array<string, mixed>|null}>
     */
    public static function headerConfigurations(): iterable
    {
        yield 'defaults' => [[], null];
        yield 'send_user_identifier: false' => [['send_user_identifier' => false], null];
        yield 'set_user_info: false' => [['set_user_info' => false], null];
        if (!SentryApi::hasHub()) {
            yield 'set_user_info: false, other key' => [['set_user_info' => false], ['queues' => false]];
            yield 'the documented options' => [[], ['user_info' => false, 'http_headers' => ['request' => ['mode' => 'denyList', 'terms' => ['x-forwarded-for', 'x-real-ip']]]]];
        }
    }

    #[DataProvider('bundleOrders')]
    public function testAnExplicitUserInfoOfTheHostIsKept(bool $bundleFirst): void
    {
        if (SentryApi::hasHub()) {
            // On 5.x the option also exists only from 5.17 on; the bundle never changes it (SentryUserInfoPassTest).
            $this->expectNotToPerformAssertions();

            return;
        }

        $users = $this->usersSent(['set_user_info' => false], ['user_info' => true], $bundleFirst);

        self::assertSame('root@example.com', $users['login']['id'] ?? null);
        self::assertSame('root@example.com', $users['normal']['id'] ?? null);
        self::assertSame('127.0.0.1', $users['anonymous']['ip'] ?? null);
    }

    /**
     * @return iterable<string, array{bool}>
     */
    public static function bundleOrders(): iterable
    {
        yield 'SentryBundle first' => [false];
        yield 'this bundle first' => [true];
    }

    /**
     * Documented in SECURITY.md: user_info does not cover the submitted user name, http_bodies does.
     *
     * @param array<string, mixed>|null $dataCollection
     */
    #[DataProvider('loginBodies')]
    public function testTheBodyOfALoginRequestIsNotUserInfo(?array $dataCollection, ?string $userName): void
    {
        if (SentryApi::hasHub()) {
            $this->expectNotToPerformAssertions();

            return;
        }

        $this->boot([], $dataCollection, false);
        $request = $this->login()->getRequest();

        self::assertSame('http://localhost/login', $request['url'] ?? null);
        self::assertSame($userName, $request['data']['_username'] ?? null);
    }

    /**
     * @return iterable<string, array{array<string, mixed>|null, string|null}>
     */
    public static function loginBodies(): iterable
    {
        yield 'SDK default' => [null, 'root@example.com'];
        yield 'user_info: false' => [['user_info' => false], 'root@example.com'];
        yield 'no bodies' => [['user_info' => false, 'http_bodies' => []], null];
    }

    /**
     * @param array<string, mixed> $listener
     * @param array<string, mixed>|null $dataCollection
     *
     * @return array<string, array<string, mixed>>
     */
    private function usersSent(array $listener, ?array $dataCollection, bool $bundleFirst): array
    {
        $this->boot($listener, $dataCollection, $bundleFirst);

        $users           = ['login' => self::user($this->login())];
        $users['normal'] = self::user($this->send(Request::create('/fail')));
        $this->handle(Request::create('/fail?_switch_user=alice@example.com'));
        $users['impersonated'] = self::user($this->send(Request::create('/fail')));

        $this->cookies                         = [];
        $basic                                 = ['PHP_AUTH_USER' => 'alice@example.com', 'PHP_AUTH_PW' => 'test'];
        $users['stateless']                    = self::user($this->send(Request::create('/api/fail', 'GET', [], [], [], $basic)));
        $users['stateless, before the bundle'] = self::user($this->send(Request::create('/api/fail?early=1', 'GET', [], [], [], $basic)));
        $users['anonymous']                    = self::user($this->send(Request::create('/fail')));

        return $users;
    }

    /**
     * @param array<string, mixed> $listener
     * @param array<string, mixed>|null $dataCollection
     */
    private function boot(array $listener, ?array $dataCollection, bool $bundleFirst): void
    {
        $this->cookies = [];
        $this->kernel  = new SecuredTestKernel(uniqid('secured', true), $listener, $dataCollection, $bundleFirst);
        $this->kernel->boot();
    }

    private function login(): Event
    {
        return $this->send(Request::create('/login', 'POST', ['_username' => 'root@example.com', '_password' => 'test']));
    }

    /** The only event the request sends. */
    private function send(Request $request): Event
    {
        $transport         = $this->transport();
        $transport->events = [];
        $this->handle($request);
        self::assertCount(1, $transport->events, $request->getUri());

        return $transport->events[0];
    }

    /** One worker request: straight to the HTTP kernel, so the services are not reset, then terminate. */
    private function handle(Request $request): Response
    {
        self::assertInstanceOf(SecuredTestKernel::class, $this->kernel);
        $request->cookies->add($this->cookies);
        $httpKernel = $this->kernel->getContainer()->get('http_kernel');
        $response   = $httpKernel->handle($request);
        foreach ($response->headers->getCookies() as $cookie) {
            $this->cookies[$cookie->getName()] = (string) $cookie->getValue();
        }
        $httpKernel->terminate($request, $response);

        return $response;
    }

    private function transport(): RecordingTransport
    {
        $transport = $this->kernel?->getContainer()->get(RecordingTransport::class);
        self::assertInstanceOf(RecordingTransport::class, $transport);

        return $transport;
    }

    /**
     * @return array<string, mixed>
     */
    private static function user(Event $event): array
    {
        $user = $event->getUser();

        return ['id' => $user?->getId(), 'username' => $user?->getUsername(), 'ip' => $user?->getIpAddress(), 'metadata' => array_filter($user?->getMetadata() ?? [])];
    }

    private static function pseudonym(string $identifier): string
    {
        return hash_hmac('sha256', $identifier, hash_hmac('sha256', DefaultSentryUserContextProvider::KEY_DERIVATION_LABEL, 'secured-kernel-test-value', true));
    }
}
