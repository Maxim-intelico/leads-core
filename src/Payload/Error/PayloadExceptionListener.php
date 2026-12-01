<?php

declare(strict_types=1);

namespace Leads\Core\Payload\Error;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Ответ по умолчанию для HttpProblemException: RFC 9457 (application/problem+json).
 *
 * Это запасной обработчик: приоритет PRIORITY ниже обычных подписчиков проекта, но выше
 * рендера ошибки симфони (-128). Подписчик проекта с приоритетом по умолчанию видит
 * исключение первым: поставил свой ответ — этот слушатель не вызывается; не поставил —
 * ответит бандл. Распространение события до PRIORITY не останавливается, поэтому
 * логирование (ErrorListener, приоритет 0) и профайлер работают как обычно.
 *
 * Что попадает в лог и Sentry, решает не этот слушатель, а маркер
 * Leads\Core\Exception\ClientError.
 *
 * errors — массив даже в режиме fail-fast (всегда один элемент): клиенты сразу
 * пишут итерацию, и включение накопления позже не сломает контракт.
 */
final class PayloadExceptionListener implements EventSubscriberInterface
{
    public const int PRIORITY = -100;

    public static function getSubscribedEvents(): array
    {
        return [
            KernelEvents::EXCEPTION => ['onKernelException', self::PRIORITY],
        ];
    }

    public function onKernelException(ExceptionEvent $event): void
    {
        $exception = $event->getThrowable();

        if (($exception instanceof HttpProblemException) === false) {
            return;
        }

        $status = $this->status($exception);

        $response = new JsonResponse(
            data: [
                'type' => $exception->getProblemType(),
                'title' => $exception->getTitle(),
                'status' => $status,
                'errors' => $exception->getViolations(),
            ],
            status: $status,
            headers: ['Content-Type' => 'application/problem+json'],
        );

        $event->setResponse($response);
    }

    /**
     * Статус вне 4xx/5xx — ошибка реализации исключения; отвечаем 500, а не падаем в JsonResponse.
     */
    private function status(HttpProblemException $exception): int
    {
        $status = $exception->getStatusCode();

        if ($status < 400 || $status > 599) {
            return Response::HTTP_INTERNAL_SERVER_ERROR;
        }

        return $status;
    }
}
