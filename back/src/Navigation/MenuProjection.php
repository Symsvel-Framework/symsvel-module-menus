<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Menus\Declaration\NavigationCatalogue;

/**
 * @internal Pure reference projection. The host supplies authorized, available
 * route keys and published page IDs for this scope and request. Never grants access.
 */
final readonly class MenuProjection
{
    public function __construct(private NavigationCatalogue $catalogue)
    {
    }

    /**
     * @param array<string,true> $allowedRoutes
     * @param array<string,true> $allowedPages
     */
    public function visible(string $scope, array $items, array $allowedRoutes, array $allowedPages, bool $symbolicBo = false): array
    {
        if (!in_array($scope, ['bo', 'app', 'front'], true)) {
            throw new \InvalidArgumentException('menus.identity.invalid');
        }
        $candidates = [];
        foreach (MenuTree::ordered($items) as $entry) {
            if ($entry['parent'] !== null && !isset($candidates[$entry['parent']])) {
                continue;
            }
            if ($scope === 'bo' && $symbolicBo && !in_array($entry['kind'], ['route','group','separator'], true)) continue;
            $target = $entry['target'];
            if ($entry['kind'] === 'route' && ((!($scope === 'bo' && $symbolicBo) && $this->catalogue->route($scope, $target) === null) || ($allowedRoutes[$target] ?? false) !== true)) {
                continue;
            }
            if ($entry['kind'] === 'page' && ($allowedPages[$target] ?? false) !== true) {
                continue;
            }
            if ($entry['kind'] === 'module') {
                $block = $this->catalogue->block($scope, $target);
                $children = $block === null ? [] : BlockProjection::visible($block, $allowedRoutes);
                if ($children === []) {
                    continue;
                }
                $entry['block'] = $children;
            }
            $candidates[$entry['id']] = $entry;
        }

        $visible = [];
        $hasLink = [];
        foreach (array_reverse($candidates, true) as $id => $entry) {
            if (in_array($entry['kind'], ['route', 'page', 'module', 'external'], true) || isset($hasLink[$id])) {
                $visible[$id] = true;
                if ($entry['parent'] !== null) {
                    $hasLink[$entry['parent']] = true;
                }
            }
        }
        $result = [];
        foreach ($candidates as $id => $entry) {
            if (isset($visible[$id]) || ($entry['kind'] === 'separator'
                && ($entry['parent'] === null ? $visible !== [] : isset($visible[$entry['parent']])))) {
                $result[] = $entry;
            }
        }
        return $result;
    }
}
