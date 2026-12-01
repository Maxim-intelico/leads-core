<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Unit\Sentry;

use Leads\Core\Exception\EntityNotFoundException;
use Leads\Core\Sentry\ClientErrorFilter;
use PHPUnit\Framework\TestCase;
use Sentry\Event;
use Sentry\EventHint;
use Sentry\ExceptionMechanism;

final class ClientErrorFilterTest extends TestCase
{
    public function testDropsClientErrorCapturedAutomatically(): void
    {
        // Ровно такой hint собирает ErrorListener из sentry-symfony.
        $hint = EventHint::fromArray([
            'exception' => new EntityNotFoundException(),
            'mechanism' => new ExceptionMechanism(ExceptionMechanism::TYPE_GENERIC, false),
        ]);

        $this->assertNull(new ClientErrorFilter()(Event::createEvent(), $hint));
    }

    public function testKeepsClientErrorCapturedExplicitly(): void
    {
        // \Sentry\captureException($e): mechanism в hint не задаётся.
        $event = Event::createEvent();
        $hint = EventHint::fromArray(['exception' => new EntityNotFoundException()]);

        $this->assertSame($event, new ClientErrorFilter()($event, $hint));
    }

    public function testKeepsNonClientErrorCapturedAutomatically(): void
    {
        $event = Event::createEvent();
        $hint = EventHint::fromArray([
            'exception' => new \RuntimeException('boom'),
            'mechanism' => new ExceptionMechanism(ExceptionMechanism::TYPE_GENERIC, false),
        ]);

        $this->assertSame($event, new ClientErrorFilter()($event, $hint));
    }

    public function testKeepsServerErrorThatOnlyWrapsClientError(): void
    {
        $event = Event::createEvent();
        $hint = EventHint::fromArray([
            'exception' => new \RuntimeException('boom', 0, new EntityNotFoundException()),
            'mechanism' => new ExceptionMechanism(ExceptionMechanism::TYPE_GENERIC, false),
        ]);

        $this->assertSame($event, new ClientErrorFilter()($event, $hint));
    }

    public function testKeepsEventWithoutHint(): void
    {
        $event = Event::createEvent();

        $this->assertSame($event, new ClientErrorFilter()($event, null));
    }
}
