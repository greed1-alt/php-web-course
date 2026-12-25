<?php

/*
 * Что это: Unit-тест /health при недоступной БД (ЛР 11).
 * Что делает: Ответ 503 и fail без текста ошибки, запись ошибки в журнал.
 */

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Controller\HealthController;
use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use PHPUnit\Framework\Attributes\Group;

/** Отказ БД: 503 и «fail» без текста исключения; подробности уходят только в лог. */
#[Group('deployment')]
final class HealthControllerTest extends TestCase
{
    public function testDatabaseDownGives503WithoutDetails(): void
    {
        $db = $this->createStub(Connection::class);
        $db->method('executeQuery')->willThrowException(new \RuntimeException('SQLSTATE[HY000] [1045] Access denied for user parsimony@127.0.0.1 (using password: YES)'));
        $logger = $this->createMock(LoggerInterface::class);
        $logger->expects($this->once())->method('error');

        $response = (new HealthController($db, $logger))->health();

        self::assertSame(503, $response->getStatusCode());
        $body = json_decode((string) $response->getContent(), true);
        self::assertSame('fail', $body['status']);
        self::assertSame('fail', $body['checks']['database']);
        self::assertStringNotContainsString('Access denied', (string) $response->getContent());
        self::assertStringNotContainsString('parsimony@', (string) $response->getContent());
    }
}
