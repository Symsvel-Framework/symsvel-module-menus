<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;

/** Anonymous navigation only. Does not confer access to any target. */
final readonly class PublicMenuResolver
{
    public function __construct(
        private NavigationCatalogue $catalogue,
        private PlacementRepository $placements,
        private MenuRepository $menus,
        private MenuProjection $projection,
        private PublicPageLinks $pages,
        private LanguageCatalog $languages,
        private ?NativeMenuSlots $nativeSlots = null,
    ) {}

    /** null: unknown placement or unavailable locale. Empty list: declared, unassigned/empty. */
    public function resolve(string $scope, string $locale, string $placement): ?array
    {
        if (!in_array($scope, ['app', 'front'], true)
            || !in_array($locale, array_column($this->languages->publicLanguages(), 'iso_code'), true)) {
            return null;
        }
        if ($this->nativeSlots !== null && !$this->nativeSlots->contains($scope,$placement)) return null;
        $assignment = $this->placements->find($scope, $placement);
        if ($assignment === null) {
            return null;
        }
        if ($assignment['menu_id'] === null) {
            return [];
        }
        $menu = $this->menus->find($assignment['menu_id']);
        if ($menu === null || $menu['scope'] !== $scope) {
            return [];
        }

        $routes = [];
        foreach ($this->catalogue->routes() as $route) {
            if ($route->scope === $scope && $route->publicPath !== null) {
                $routes[$route->key] = $route->publicPath;
            }
        }
        return (new ResolvedMenuPresentation($this->catalogue,$this->projection,$this->pages))->present($scope,$locale,$menu['items'],$routes);
    }
}
