<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Unit\Payload\Error;

use Leads\Core\Exception\AccessDeniedException;
use Leads\Core\Exception\ClientError;
use Leads\Core\Exception\EntityNotFoundException;
use Leads\Core\Payload\Error\HttpProblemException;
use Leads\Core\Payload\Error\PayloadExceptionListener;
use Leads\Core\Payload\Error\PayloadTooLargeException;
use Leads\Core\Payload\Error\PayloadViolationException;
use Leads\Core\Payload\Error\StateConflictException;
use Leads\Core\Payload\Error\Violation;
use Leads\Core\Payload\Error\ViolationList;
use Leads\Core\Tests\Fixture\Log\SpyLogger;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\EventDispatcher\EventDispatcher;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\EventListener\ErrorListener;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Поведение на настоящем диспетчере рядом с симфонийским ErrorListener: слушатель бандла —
 * запасной, событие до него не останавливается, а уровень лога задаёт маппинг
 * framework.exceptions (здесь передан вручную; реальный конфиг проверяет интеграционный тест).
 */
final class PayloadExceptionListenerOrderTest extends TestCase
{
    /**
     * @return iterable<string, array{\Throwable, int}>
     */
    public static function clientErrors(): iterable
    {
        $violations = new ViolationList([
            new Violation('body/email', 'This value is not a valid email address.', 'validation.failed'),
        ]);

        yield 'cast 400' => [PayloadViolationException::fromCast($violations), 400];
        yield 'validator 422' => [PayloadViolationException::fromValidator($violations), 422];
        yield 'conflict 409' => [new StateConflictException('body/email', 'Email is already taken.'), 409];
        yield 'too large 413' => [new PayloadTooLargeException(1024), 413];
        yield 'not found 404' => [new EntityNotFoundException(), 404];
        yield 'access denied 403' => [new AccessDeniedException(), 403];
    }

    #[DataProvider('clientErrors')]
    public function testClientErrorIsAnsweredAndLoggedAtDebugOnly(\Throwable $exception, int $status): void
    {
        $logger = new SpyLogger();
        $dispatcher = $this->dispatcher($logger);

        $event = $this->event($exception);
        $dispatcher->dispatch($event, KernelEvents::EXCEPTION);

        $response = $event->getResponse();
        $this->assertNotNull($response);
        $this->assertSame($status, $response->getStatusCode());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
        $this->assertSame(['debug'], array_column($logger->records, 'level'));
    }

    public function testProjectSubscriberWithDefaultPrioritySeesExceptionAndBundleStillAnswers(): void
    {
        $dispatcher = $this->dispatcher(new SpyLogger());

        $seen = 0;
        $dispatcher->addListener(
            KernelEvents::EXCEPTION,
            static function (ExceptionEvent $event) use (&$seen): void {
                if ($event->getThrowable() instanceof HttpProblemException) {
                    ++$seen;
                }
            },
        );

        $event = $this->event(new StateConflictException('body/email', 'Email is already taken.'));
        $dispatcher->dispatch($event, KernelEvents::EXCEPTION);

        $this->assertSame(1, $seen);
        $this->assertSame(409, $event->getResponse()?->getStatusCode());
    }

    public function testProjectSubscriberResponseWinsOverBundle(): void
    {
        $dispatcher = $this->dispatcher(new SpyLogger());
        $dispatcher->addListener(
            KernelEvents::EXCEPTION,
            static function (ExceptionEvent $event): void {
                $event->setResponse(new JsonResponse(['error' => 'custom'], 418));
            },
        );

        $event = $this->event(new EntityNotFoundException());
        $dispatcher->dispatch($event, KernelEvents::EXCEPTION);

        $response = $event->getResponse();
        $this->assertNotNull($response);
        $this->assertSame(418, $response->getStatusCode());
        $this->assertSame('{"error":"custom"}', $response->getContent());
    }

    public function testServerErrorIsLoggedAsCriticalAndStillAnsweredAsProblemJson(): void
    {
        $logger = new SpyLogger();
        $dispatcher = $this->dispatcher($logger);

        $exception = new class ('Upstream unavailable') extends \RuntimeException implements HttpProblemException {
            public function getStatusCode(): int
            {
                return 503;
            }

            public function getProblemType(): string
            {
                return '/errors/upstream';
            }

            public function getTitle(): string
            {
                return 'Upstream unavailable';
            }

            public function getViolations(): ViolationList
            {
                return new ViolationList([]);
            }
        };

        $event = $this->event($exception);
        $dispatcher->dispatch($event, KernelEvents::EXCEPTION);

        $this->assertSame(['critical'], array_column($logger->records, 'level'));

        $response = $event->getResponse();
        $this->assertNotNull($response);
        $this->assertSame(503, $response->getStatusCode());
        $this->assertSame('application/problem+json', $response->headers->get('Content-Type'));
    }

    private function dispatcher(SpyLogger $logger): EventDispatcher
    {
        $mapping = [ClientError::class => ['log_level' => 'debug', 'status_code' => null, 'log_channel' => null]];

        $dispatcher = new EventDispatcher();
        $dispatcher->addSubscriber(new ErrorListener(null, $logger, false, $mapping));
        $dispatcher->addSubscriber(new PayloadExceptionListener());

        return $dispatcher;
    }

    private function event(\Throwable $exception): ExceptionEvent
    {
        return new ExceptionEvent(
            $this->createStub(HttpKernelInterface::class),
            Request::create('/sample'),
            HttpKernelInterface::MAIN_REQUEST,
            $exception,
        );
    }
}
