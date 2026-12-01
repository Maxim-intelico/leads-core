<?php

declare(strict_types=1);

namespace Leads\Core\Exception;

use Leads\Core\Payload\Error\HttpProblemException;
use Leads\Core\Payload\Error\ViolationList;
use Symfony\Component\HttpFoundation\Response;

class EntityNotFoundException extends \RuntimeException implements HttpProblemException, ClientError
{
    public function __construct(
        string $message = 'Entity not found.',
        int $code = 404,
        ?\Throwable $previous = null,
    ) {
        parent::__construct(message: $message, code: $code, previous: $previous);
    }

    /**
     * Код исключения задаётся конструктором; вне 4xx — отвечаем статусом по умолчанию.
     */
    public function getStatusCode(): int
    {
        $code = $this->getCode();

        return $code >= 400 && $code < 500 ? $code : Response::HTTP_NOT_FOUND;
    }

    public function getProblemType(): string
    {
        return '/errors/not-found';
    }

    public function getTitle(): string
    {
        return $this->getMessage();
    }

    public function getViolations(): ViolationList
    {
        return new ViolationList([]);
    }
}
