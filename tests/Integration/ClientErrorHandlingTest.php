<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Integration;

use Leads\Core\Tests\Fixture\Log\SpyLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\HttpFoundation\Request;

/**
 * Сквозная проверка на настоящем ядре: приоритет слушателя и уровень лога берутся из
 * контейнера (prepend-конфиг бандла), а не выставляются тестом вручную.
 */
final class ClientErrorHandlingTest extends KernelTestCase
{
    /**
     * @return iterable<string, array{string, int}>
     */
    public static function clientErrorRoutes(): iterable
    {
        yield 'payload validator error' => ['/_test/payload-violation', 422];
        yield 'legacy not found' => ['/_test/not-found', 404];
    }

    #[DataProvider('clientErrorRoutes')]
    public function testClientErrorGetsProblemJsonAndOnlyDebugLog(string $uri, int $status): void
    {
        $kernel = self::bootKernel();

        $response = $kernel->handle(Request::create($uri));

        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame(['debug'], $this->uncaughtExceptionLevels());
    }

    public function testServerErrorIsStillLoggedAsCritical(): void
    {
        $kernel = self::bootKernel();

        $response = $kernel->handle(Request::create('/_test/server-error'));

        $this->assertSame(500, $response->getStatusCode());
        $this->assertSame(['critical'], $this->uncaughtExceptionLevels());
    }

    protected function tearDown(): void
    {
        parent::tearDown();

        // FrameworkBundle::boot() регистрирует exception handler и не снимает его —
        // без restore PHPUnit помечает тест как risky.
        restore_exception_handler();
    }

    protected static function getKernelClass(): string
    {
        return TestKernel::class;
    }

    /**
     * @return list<mixed>
     */
    private function uncaughtExceptionLevels(): array
    {
        $logger = self::getContainer()->get('logger');
        $this->assertInstanceOf(SpyLogger::class, $logger);

        $levels = [];
        foreach ($logger->records as $record) {
            if (str_starts_with((string)$record['message'], 'Uncaught PHP Exception')) {
                $levels[] = $record['level'];
            }
        }

        return $levels;
    }
}
