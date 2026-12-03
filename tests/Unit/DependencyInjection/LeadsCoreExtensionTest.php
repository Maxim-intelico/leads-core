<?php

declare(strict_types=1);

namespace Leads\Core\Tests\Unit\DependencyInjection;

use Leads\Core\DependencyInjection\LeadsCoreExtension;
use Leads\Core\Exception\ClientError;
use Leads\Core\Sentry\ClientErrorFilter;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Extension\Extension;

final class LeadsCoreExtensionTest extends TestCase
{
    public function testPrependsDebugLogLevelForClientErrors(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extension('framework'));

        new LeadsCoreExtension()->prepend($container);

        $this->assertSame(
            [['exceptions' => [ClientError::class => ['log_level' => 'debug']]]],
            $container->getExtensionConfig('framework'),
        );
    }

    public function testPrependsSentryFilterBelowProjectConfig(): void
    {
        $container = new ContainerBuilder();
        $container->registerExtension($this->extension('sentry'));
        $container->loadFromExtension('sentry', ['dsn' => 'https://key@example.test/1']);

        new LeadsCoreExtension()->prepend($container);

        // Первым идёт конфиг бандла: значения проекта при слиянии его перекрывают.
        $this->assertSame(
            [
                ['options' => ['before_send' => ClientErrorFilter::class]],
                ['dsn' => 'https://key@example.test/1'],
            ],
            $container->getExtensionConfig('sentry'),
        );
    }

    public function testTouchesNothingWithoutFrameworkAndSentry(): void
    {
        $container = new ContainerBuilder();

        new LeadsCoreExtension()->prepend($container);

        $this->assertSame([], $container->getExtensionConfig('framework'));
        $this->assertSame([], $container->getExtensionConfig('sentry'));
    }

    public function testRegistersSentryFilterService(): void
    {
        $container = new ContainerBuilder();

        new LeadsCoreExtension()->load([], $container);

        $this->assertTrue($container->hasDefinition(ClientErrorFilter::class));
    }

    private function extension(string $alias): Extension
    {
        return new class ($alias) extends Extension {
            public function __construct(
                private readonly string $extensionAlias,
            ) {
            }

            public function getAlias(): string
            {
                return $this->extensionAlias;
            }

            public function load(array $configs, ContainerBuilder $container): void
            {
            }
        };
    }
}
