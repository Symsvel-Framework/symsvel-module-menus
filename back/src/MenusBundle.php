<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use SymSvel\Module\Menus\Persistence\MenuRepository;

final class MenusBundle extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->register(MenuRepository::class)->setAutowired(true);
    }
}
