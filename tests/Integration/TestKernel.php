<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Integration;

use Leads\Core\Exception\EntityNotFoundException;
use Leads\Core\LeadsCoreBundle;
use Leads\Core\Payload\Error\PayloadViolationException;
use Leads\Core\Payload\Error\Violation;
use Leads\Core\Payload\Error\ViolationList;
use Leads\Core\Payload\PayloadMapper;
use Leads\Core\Tests\Fixture\Log\SpyLogger;
use Symfony\Bundle\FrameworkBundle\FrameworkBundle;
use Symfony\Bundle\FrameworkBundle\Kernel\MicroKernelTrait;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Kernel;
use Symfony\Component\Routing\Loader\Configurator\RoutingConfigurator;

/**
 * Минимальное ядро для интеграционных тестов бандла: FrameworkBundle + LeadsCoreBundle,
 * без собственной конфигурации — проверяется ровно та проводка, которую получит
 * потребитель библиотеки. Роуты /_test/* только бросают исключения: на них проверяется
 * обработка ошибок через настоящий kernel.exception.
 */
final class TestKernel extends Kernel
{
    use MicroKernelTrait;

    public function registerBundles(): iterable
    {
        return [new FrameworkBundle(), new LeadsCoreBundle()];
    }

    public function throwPayloadViolation(): Response
    {
        throw PayloadViolationException::fromValidator(new ViolationList([
            new Violation('query/toDate', 'fromDate must be before or equal to toDate.', 'validation.failed'),
        ]));
    }

    public function throwNotFound(): Response
    {
        throw new EntityNotFoundException();
    }

    public function throwServerError(): Response
    {
        throw new \RuntimeException('boom');
    }

    public function getCacheDir(): string
    {
        return sys_get_temp_dir() . '/leads-core-test-kernel/cache/' . $this->environment;
    }

    public function getLogDir(): string
    {
        return sys_get_temp_dir() . '/leads-core-test-kernel/log';
    }

    protected function configureContainer(ContainerConfigurator $container): void
    {
        $container->extension('framework', [
            'secret' => 'test',
            'test' => true,
            'http_method_override' => false,
            'php_errors' => ['log' => true],
            'validation' => ['email_validation_mode' => 'html5'],
        ]);

        // Сервисы бандла приватные — для теста проводки нужен публичный алиас.
        $container->services()
            ->alias('leads_core.test.payload_mapper', PayloadMapper::class)
            ->public();

        // Шпион вместо логгера по умолчанию: видно, с каким уровнем ErrorListener пишет исключение.
        $container->services()
            ->set('logger', SpyLogger::class)
            ->public();
    }

    protected function configureRoutes(RoutingConfigurator $routes): void
    {
        $routes->add('test_payload_violation', '/_test/payload-violation')
            ->controller('kernel::throwPayloadViolation');
        $routes->add('test_not_found', '/_test/not-found')
            ->controller('kernel::throwNotFound');
        $routes->add('test_server_error', '/_test/server-error')
            ->controller('kernel::throwServerError');
    }
}
