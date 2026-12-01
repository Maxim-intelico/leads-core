<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Unit\Exception;

use Leads\Core\Exception\AccessDeniedException;
use Leads\Core\Exception\ClientError;
use Leads\Core\Exception\EntityNotFoundException;
use Leads\Core\Exception\UserNotFoundException;
use Leads\Core\Payload\Error\MalformedPayloadException;
use Leads\Core\Payload\Error\PayloadTooLargeException;
use Leads\Core\Payload\Error\PayloadViolationException;
use Leads\Core\Payload\Error\StateConflictException;
use Leads\Core\Validator\ApiValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Маркер — единственное, что держит 4xx бандла вне Sentry и error-лога:
 * новое клиентское исключение без него молча вернёт шум.
 */
final class ClientErrorTest extends TestCase
{
    /**
     * @return iterable<string, array{class-string}>
     */
    public static function clientErrorClasses(): iterable
    {
        yield 'payload violation' => [PayloadViolationException::class];
        yield 'malformed payload' => [MalformedPayloadException::class];
        yield 'payload too large' => [PayloadTooLargeException::class];
        yield 'state conflict' => [StateConflictException::class];
        yield 'entity not found' => [EntityNotFoundException::class];
        yield 'user not found' => [UserNotFoundException::class];
        yield 'access denied' => [AccessDeniedException::class];
        yield 'api validation' => [ApiValidationException::class];
    }

    /**
     * @param class-string $class
     */
    #[DataProvider('clientErrorClasses')]
    public function testBundleClientExceptionCarriesMarker(string $class): void
    {
        $this->assertTrue(is_a($class, ClientError::class, true));
    }
}
