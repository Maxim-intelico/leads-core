<?php

declare(strict_types=1);

namespace Leads\Core\Sentry;

use Leads\Core\Exception\ClientError;
use Sentry\Event;
use Sentry\EventHint;

/**
 * before_send для Sentry: отбрасывает ClientError, пойманные автоматически
 * (слушатель kernel.exception из sentry-symfony и глобальный обработчик помечают
 * такие события mechanism.handled = false).
 *
 * Явный \Sentry\captureException() mechanism не задаёт, поэтому проходит: проект,
 * который сам обрабатывает исключение, решает, отправлять его или нет.
 * Через ignore_exceptions так сделать нельзя — он отбрасывает и явные вызовы.
 *
 * Бандл подставляет фильтр в sentry.options.before_send сам. Если в проекте задан свой
 * before_send, он заменяет этот — тогда фильтр нужно вызвать из своего колбэка.
 */
final class ClientErrorFilter
{
    public function __invoke(Event $event, ?EventHint $hint = null): ?Event
    {
        if ($hint === null || ($hint->exception instanceof ClientError) === false) {
            return $event;
        }

        if ($hint->mechanism?->isHandled() === false) {
            return null;
        }

        return $event;
    }
}
