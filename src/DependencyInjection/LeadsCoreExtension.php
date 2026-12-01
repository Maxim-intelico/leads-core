<?php

declare(strict_types=1);

namespace Leads\Core\DependencyInjection;

use Leads\Core\Exception\ClientError;
use Leads\Core\Payload\Cast\ValueCaster;
use Leads\Core\Payload\Source\ValueSource;
use Leads\Core\Sentry\ClientErrorFilter;
use Psr\Log\LogLevel;
use Sentry\Event;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;
use Symfony\Component\DependencyInjection\Extension\PrependExtensionInterface;
use Symfony\Component\DependencyInjection\Loader\YamlFileLoader;

final class LeadsCoreExtension extends Extension implements PrependExtensionInterface
{
    /**
     * Клиентские ошибки (ClientError) не должны шуметь у потребителя без его участия:
     * - framework.exceptions: запись ErrorListener понижается до debug;
     * - sentry.options.before_send: автоматический захват отбрасывается фильтром.
     *
     * Конфиг именно prepend: значения проекта (свой before_send, свой log_level) сильнее.
     */
    public function prepend(ContainerBuilder $container): void
    {
        if ($container->hasExtension('framework')) {
            $container->prependExtensionConfig('framework', [
                'exceptions' => [
                    ClientError::class => ['log_level' => LogLevel::DEBUG],
                ],
            ]);
        }

        if ($container->hasExtension('sentry')) {
            $container->prependExtensionConfig('sentry', [
                'options' => ['before_send' => ClientErrorFilter::class],
            ]);
        }
    }

    public function load(array $configs, ContainerBuilder $container): void
    {
        $container->registerForAutoconfiguration(ValueSource::class)
            ->addTag('leads_core.payload.source');
        $container->registerForAutoconfiguration(ValueCaster::class)
            ->addTag('leads_core.payload.caster');

        $loader = new YamlFileLoader(
            $container,
            new FileLocator(__DIR__ . '/../Resources/config'),
        );

        $loader->load('services.yaml');

        // sentry/sentry — необязательная зависимость: без неё класс фильтра не загрузится.
        if (class_exists(Event::class)) {
            $container->register(ClientErrorFilter::class);
        }
    }
}
