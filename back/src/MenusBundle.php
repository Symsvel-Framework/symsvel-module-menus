<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus;

use Symfony\Component\DependencyInjection\ContainerBuilder;
use SymSvel\Module\Menus\Declaration\NativeShellNavigationProvider;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Declaration\NativeBoReferences;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;
use SymSvel\Module\Menus\Controller\BoMenusController;
use SymSvel\Module\Menus\Controller\PublicMenusController;
use SymSvel\Module\Menus\Controller\AuthenticatedMenusController;
use SymSvel\Module\Menus\Navigation\AuthenticatedMenuResolver;
use SymSvel\Module\Menus\Navigation\ResolvedMenuPresentation;
use SymSvel\Module\Menus\Navigation\ContentsPageLinks;
use SymSvel\Module\Menus\Navigation\PublicPageLinks;
use SymSvel\Module\Menus\Navigation\PublicMenuResolver;
use Symfony\Component\DependencyInjection\ContainerInterface;
use Symfony\Component\DependencyInjection\Reference;
use SymSvel\Module\Menus\Navigation\MenuProjection;
use SymSvel\Module\Menus\Permission\MenusPermissionProvider;
use Symfony\Component\DependencyInjection\Argument\TaggedIteratorArgument;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Persistence\PlacementRepository;
use Symfony\Component\DependencyInjection\Loader\Configurator\ContainerConfigurator;
use Symfony\Component\HttpKernel\Bundle\AbstractBundle;
use SymSvel\Module\Menus\Persistence\MenuRepository;

final class MenusBundle extends AbstractBundle
{
    public function loadExtension(array $config, ContainerConfigurator $container, ContainerBuilder $builder): void
    {
        $builder->register(MenuRepository::class)->setAutowired(true);
        $builder->register(NativeMenuSlots::class)
            ->setArgument('$appOrigin', '%env(default::SYMSVEL_APP_ORIGIN)%')
            ->setArgument('$frontOrigin', '%env(default::SYMSVEL_FRONT_ORIGIN)%');
        $builder->register(NativeMenuStore::class)->setAutowired(true);
        $builder->register(NativeBoReferences::class)->setAutowired(true);
        $builder->register(MenuProjection::class)->setAutowired(true);
        $builder->register(ContentsPageLinks::class)
            ->setArgument(0, new Reference('SymSvel\Module\Contents\Publication\ContentExposure', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        $builder->setAlias(PublicPageLinks::class, ContentsPageLinks::class);
        $builder->register(\SymSvel\Module\Menus\Navigation\ContentsMenuEligibility::class)
            ->setArgument(0, new Reference('SymSvel\\Module\\Contents\\Publication\\ContentExposure', ContainerInterface::NULL_ON_INVALID_REFERENCE));
        $builder->setAlias(\SymSvel\Module\Menus\Navigation\EditorialMenuEligibility::class, \SymSvel\Module\Menus\Navigation\ContentsMenuEligibility::class);
        $builder->register(\SymSvel\Module\Menus\Navigation\EditorialMenuMembership::class)->setAutowired(true);
        $builder->register(\SymSvel\Module\Menus\Controller\ContentMenuController::class)->setAutowired(true)->addTag('controller.service_arguments');
        $builder->register(PublicMenuResolver::class)->setAutowired(true);
        $builder->register(ResolvedMenuPresentation::class)->setAutowired(true);
        $builder->register(AuthenticatedMenuResolver::class)->setAutowired(true);
        $builder->register(AuthenticatedMenusController::class)->setAutowired(true)
            ->setArgument('$identity',new Reference('SymSvel\Module\Auth\Identity\RequestPrincipalResolver',ContainerInterface::NULL_ON_INVALID_REFERENCE))
            ->addTag('controller.service_arguments');
        $builder->register(PublicMenusController::class)->setAutowired(true)->addTag('controller.service_arguments');
        $builder->register(MenusPermissionProvider::class)->addTag('symsvel.acls.permission_provider');
        $builder->register(BoMenusController::class)->setAutowired(true)->addTag('controller.service_arguments');
        $builder->register(NativeShellNavigationProvider::class)
            ->setArgument('$bundles', '%kernel.bundles%')
            ->addTag('symsvel.menus.definition_provider');
        $builder->register(NavigationCatalogue::class)
            ->setArgument(0, new TaggedIteratorArgument('symsvel.menus.definition_provider'));
        $builder->register(PlacementRepository::class)->setAutowired(true);
    }
}
