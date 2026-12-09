<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Menus\Declaration\NavigationCatalogue;

/** Shared output projection; only already-authorized paths may enter this service. */
final readonly class ResolvedMenuPresentation
{
    public function __construct(
        private NavigationCatalogue $catalogue,
        private MenuProjection $projection,
        private PublicPageLinks $pages,
    ) {}

    /** @param array<string,?string> $paths Canonical route key => allowed path. */
    public function present(string $scope,string $locale,array $items,array $paths,bool $symbolicBo = false): array
    {
        $ids = [];
        foreach ($items as $entry) {
            if ($entry['kind'] === 'page') {
                $ids[] = $entry['target'];
            }
        }
        $pages = $scope === 'bo' ? [] : $this->pages->resolve($scope, $locale, array_values(array_unique($ids)));
        // Guard the adapter boundary: only the requested IDs and safe canonical slugs.
        $pages = array_filter($pages, static fn ($page, $id): bool =>
            in_array($id, $ids, true) && is_array($page)
            && is_string($page['title'] ?? null) && trim($page['title']) !== ''
            && is_string($page['slug'] ?? null) && strlen($page['slug']) <= 160
            && preg_match('/\A[a-z0-9]+(?:-[a-z0-9]+)*\z/D', $page['slug']) === 1,
            ARRAY_FILTER_USE_BOTH,
        );
        $visible = $this->projection->visible($scope, $items, array_fill_keys(array_keys($paths),true), array_fill_keys(array_keys($pages), true), $symbolicBo);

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
                    $href = $paths[$item['target']];
                    $labelKey = $route?->labelKey;
                    break;
                case 'module':
                    $block = $this->catalogue->block($scope, $item['target']);
                    $labelKey = $block->labelKey;
                    foreach ($item['block'] as $entry) {
                        $route = $entry['kind'] === 'route' ? $this->catalogue->route($scope, $entry['target']) : null;
                        $children[] = self::node($entry, null, $route?->labelKey ?? $entry['labelKey'], $route === null ? null : $paths[$entry['target']]);
                    }
                    break;
                case 'external':
                    $href = $item['target'];
                    break;
            }
            $node = self::node($item, $label, $labelKey, $href, $children);
            if ($scope === 'bo' && $symbolicBo && $item['kind'] === 'route' && str_starts_with($item['target'], 'native.')) {
                $node['nativeKey'] = $item['target'];
            }
            $result[] = $node;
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
