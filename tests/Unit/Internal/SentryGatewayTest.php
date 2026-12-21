<?php

declare(strict_types=1);

namespace Nowo\SentryBundle\Tests\Unit\Internal;

use Nowo\SentryBundle\Internal\SentryGateway;
use Nowo\SentryBundle\Tests\Support\SentryApi;
use PHPUnit\Framework\TestCase;
use RuntimeException;
use Sentry\ClientBuilder;
use Sentry\ClientInterface;
use Sentry\Event;
use Sentry\EventId;
use Sentry\NoOpClient;
use Sentry\SentryBundle\Sentry;
use Sentry\SentrySdk;
use Sentry\Severity;
use Sentry\State\Hub;
use Sentry\State\Scope;

/**
 * The sentry-symfony 6.x side of the gateway (the 5.x side is what the other tests use while 5.x is installed), against
 * the real `Sentry` service on 6.x and its stand-in on 5.x.
 */
final class SentryGatewayTest extends TestCase
{
    /** @var list<Event> */
    private array $events = [];

    public function testNoSentryServiceMeansNoGateway(): void
    {
        self::assertNull(SentryGateway::from(null));
    }

    public function testReportsThroughTheSentryServiceAndTemporaryDataDoesNotStay(): void
    {
        $gateway = SentryGateway::from($this->sentry($this->recordingClient()));
        self::assertInstanceOf(SentryGateway::class, $gateway);

        $gateway->configureScope(static function (Scope $scope): void {
            $scope->setTag('request', 'one');
        });
        $gateway->withScope(static function (Scope $scope) use ($gateway): ?EventId {
            $scope->setExtra('sql', 'SELECT 1');

            return $gateway->captureException(new RuntimeException('first'));
        });
        $gateway->captureMessage('second', Severity::warning());

        self::assertCount(2, $this->events);
        self::assertSame(['request' => 'one'], $this->events[0]->getTags());
        self::assertSame(['sql' => 'SELECT 1'], $this->events[0]->getExtra());
        self::assertSame('second', $this->events[1]->getMessage());
        self::assertSame((string) Severity::warning(), (string) $this->events[1]->getLevel());
        self::assertSame(['request' => 'one'], $this->events[1]->getTags());
        self::assertSame([], $this->events[1]->getExtra(), 'data of the temporary scope stayed');
    }

    public function testUserInfoFollowsTheDataCollectionOption(): void
    {
        foreach ([true, false] as $userInfo) {
            $client = ClientBuilder::create(['data_collection' => ['user_info' => $userInfo]])->getClient();
            self::assertSame($userInfo, SentryGateway::from($this->sentry($client))?->collectsUserInfo());
        }
    }

    public function testAnUnboundClientCollectsNoUserInfo(): void
    {
        $sentry = $this->createStub(Sentry::class);
        $sentry->method('getClient')->willReturn($this->createStub(NoOpClient::class));

        self::assertFalse(SentryGateway::from($sentry)?->collectsUserInfo());
    }

    private function sentry(ClientInterface $client): Sentry
    {
        if (SentryApi::hasHub()) {
            return new Sentry(new Hub($client));
        }

        SentrySdk::init($client);

        return new Sentry();
    }

    private function recordingClient(): ClientInterface
    {
        return ClientBuilder::create([
            'default_integrations' => false,
            'before_send'          => function (Event $event): ?Event {
                $this->events[] = $event;

                return null;
            },
        ])->getClient();
    }
}
