<?php

declare(strict_types=1);

namespace Leads\Core\Payload\Error;

/**
 * Контракт для PayloadExceptionListener: любое исключение с этим интерфейсом
 * превращается в ответ application/problem+json (RFC 9457).
 *
 * Интерфейс отвечает только за формат ответа. Клиентские ошибки (4xx), которые не должны
 * попадать в Sentry и шуметь в логе, дополнительно помечаются Leads\Core\Exception\ClientError.
 */
interface HttpProblemException extends \Throwable
{
    public function getStatusCode(): int;

    public function getProblemType(): string;

    public function getTitle(): string;

    public function getViolations(): ViolationList;
}
