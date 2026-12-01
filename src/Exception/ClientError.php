<?php

declare(strict_types=1);

namespace Leads\Core\Exception;

/**
 * Маркер ошибки клиента (4xx): виноват запрос, а не сервис.
 *
 * Бандл для таких исключений понижает уровень записи симфонийского ErrorListener до debug
 * и не пускает в Sentry автоматический захват (см. Leads\Core\Sentry\ClientErrorFilter).
 * Явный \Sentry\captureException() из кода проекта проходит как обычно.
 *
 * Проектное исключение получает то же поведение, реализовав этот интерфейс.
 */
interface ClientError extends \Throwable
{
}
