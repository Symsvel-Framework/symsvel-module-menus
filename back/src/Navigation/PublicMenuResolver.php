<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Languages\Service\LanguageCatalog;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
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
    ) {}

    /** null: unknown placement or unavailable locale. Empty list: declared, unassigned/empty. */
    public function resolve(string $scope, string $locale, string $placement): ?array
    {
        if (!in_array($scope, ['app', 'front'], true)
            || !in_array($locale, array_column($this->languages->publicLanguages(), 'iso_code'), true)) {
            return null;
        }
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
                $routes[$route->key] = true;
            }
        }
        $ids = [];
        foreach ($menu['items'] as $entry) {
            if ($entry['kind'] === 'page') {
                $ids[] = $entry['target'];
            }
        }
        $pages = $this->pages->resolve($scope, $locale, array_values(array_unique($ids)));
        // Guard the adapter boundary: only the requested IDs and safe canonical slugs.
        $pages = array_filter($pages, static fn ($page, $id): bool =>
            in_array($id, $ids, true) && is_array($page)
            && is_string($page['title'] ?? null) && trim($page['title']) !== ''
            && is_string($page['slug'] ?? null) && strlen($page['slug']) <= 160
            && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $page['slug']) === 1,
            ARRAY_FILTER_USE_BOTH,
        );
        $visible = $this->projection->visible($scope, $menu['items'], $routes, array_fill_keys(array_keys($pages), true));

        $result = [];
        foreach ($visible as $item) {
            $label = $item['labels'][$locale] ?? $item['labels']['en'] ?? null;
            $href = $labelKey = null;
            $children = [];
            switch ($item['kind']) {
                case 'page':
                    $page = $pages[$item['target']];
                    $label ??= $page['title'];
                    $href = '/pages/'.$locale.'/'.$page['slug'];
                    break;
                case 'route':
                    $route = $this->catalogue->route($scope, $item['target']);
                    $href = $route->publicPath;
                    $labelKey = $route->labelKey;
                    break;
                case 'module':
                    $block = $this->catalogue->block($scope, $item['target']);
                    $labelKey = $block->labelKey;
                    foreach ($item['block'] as $entry) {
                        $route = $entry['kind'] === 'route' ? $this->catalogue->route($scope, $entry['target']) : null;
                        $children[] = self::node($entry, null, $route?->labelKey ?? $entry['labelKey'], $route?->publicPath);
                    }
                    break;
                case 'external':
                    $href = $item['target'];
                    break;
            }
            $result[] = self::node($item, $label, $labelKey, $href, $children);
        }
        return $result;
    }

    private static function node(array $item, ?string $label, ?string $labelKey, ?string $href, array $block = []): array
    {
        return [
            'id' => $item['id'], 'parent' => $item['parent'], 'kind' => $item['kind'],
            'label' => $label, 'labelKey' => $labelKey, 'href' => $href, 'block' => $block,
        ];
    }
}
