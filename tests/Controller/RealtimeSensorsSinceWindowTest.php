<?php

declare(strict_types=1);

namespace Tests\Controller;

use App\Controller\AbstractRealtimeApiController;
use App\Service\Realtime\RealtimeDataProviderInterface;
use PHPUnit\Framework\TestCase;
use Slim\Psr7\Factory\ServerRequestFactory;
use Slim\Psr7\Response;

/**
 * `sensors/since/{timestamp}` est public : un timestamp très ancien chargeait toute la table
 * (825 000 lignes) et épuisait les 2 Go de mémoire PHP. La fenêtre est bornée (6.72.1).
 */
final class RealtimeSensorsSinceWindowTest extends TestCase
{
    private function sinceReceivedByProvider(int $timestamp): int
    {
        $received = 0;
        $provider = $this->createMock(RealtimeDataProviderInterface::class);
        $provider->expects($this->once())->method('getReadingsSince')
            ->willReturnCallback(static function (int $since) use (&$received): array {
                $received = $since;

                return [];
            });
        $controller = new class ($provider) extends AbstractRealtimeApiController {
        };

        $response = $controller->getSensorsSince(
            (new ServerRequestFactory())->createServerRequest('GET', '/'),
            new Response(),
            ['timestamp' => (string) $timestamp]
        );
        self::assertSame(200, $response->getStatusCode());

        return $received;
    }

    public function testVeryOldTimestampIsBounded(): void
    {
        $min = time() - AbstractRealtimeApiController::SINCE_MAX_WINDOW_SECONDS;
        self::assertGreaterThanOrEqual($min, $this->sinceReceivedByProvider(1));
    }

    public function testRecentTimestampIsUnchanged(): void
    {
        $recent = time() - 3600;
        self::assertSame($recent, $this->sinceReceivedByProvider($recent));
    }
}
