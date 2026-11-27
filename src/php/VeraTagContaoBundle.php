<?php

declare(strict_types=1);

namespace VeraTag\Contao;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;

final class VeraTagContaoBundle extends AbstractBundle
{
    public function getPath(): string
    {
        // The Composer package owns public/, templates/ and config/ at its root.
        return dirname(__DIR__, 2);
    }

    public function loadExtension(array $config, ContainerConfigurator $containerConfigurator, ContainerBuilder $containerBuilder): void
    {
        // Service definitions live in the package's config/ folder, not next to this class.
        $containerConfigurator->import($this->getPath() . '/config/services.yaml');
    }
}
