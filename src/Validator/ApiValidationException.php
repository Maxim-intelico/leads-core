<?php

declare(strict_types=1);

namespace Leads\Core\Validator;

use Leads\Core\Exception\ClientError;
use Leads\Core\Payload\Error\HttpProblemException;
use Leads\Core\Payload\Error\Violation;
use Leads\Core\Payload\Error\ViolationList;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Validator\ConstraintViolationListInterface;

class ApiValidationException extends \Exception implements HttpProblemException, ClientError
{
    /** @var array<array-key, array{property: string, message: string}> */
    public array $errors;

    public function __construct(ConstraintViolationListInterface $violationList)
    {
        $errors = [];

        foreach ($violationList as $violation) {
            $errors[] = [
                'property' => $violation->getPropertyPath(),
                'message' => (string)$violation->getMessage(),
            ];
        }

        $this->errors = $errors;

        parent::__construct((string)json_encode($errors));
    }

    public function getErrors(): array
    {
        return $this->errors;
    }

    public function getStatusCode(): int
    {
        return Response::HTTP_UNPROCESSABLE_ENTITY;
    }

    public function getProblemType(): string
    {
        return '/errors/validation';
    }

    public function getTitle(): string
    {
        return 'Request payload is invalid';
    }

    public function getViolations(): ViolationList
    {
        $violations = [];

        foreach ($this->errors as $error) {
            $violations[] = new Violation($error['property'], $error['message'], 'validation.failed');
        }

        return new ViolationList($violations);
    }
}
