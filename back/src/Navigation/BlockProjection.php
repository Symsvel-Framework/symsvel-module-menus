<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

use SymSvel\Module\Menus\Declaration\NavigationBlock;

/** Projects a trusted block against an already authorized host route set. Not an ACL service. */
final class BlockProjection
{
    /** @param array<string, true> $allowedRoutes Canonical keys from the same authorized scope. */
    public static function visible(NavigationBlock $block, array $allowedRoutes): array
    {
        $candidates = [];
        foreach ($block->entries as $entry) {
            if ($entry['parent'] !== null && !isset($candidates[$entry['parent']])) {
                continue;
            }
            if ($entry['kind'] === 'route' && ($allowedRoutes[$entry['target']] ?? false) !== true) {
                continue;
            }
            $candidates[$entry['id']] = $entry;
        }

        // Retain a group only if it leads to a visible route. Separators alone
        // cannot keep a block or a group alive.
        $visible = [];
        $hasRoute = [];
        foreach (array_reverse($candidates, true) as $id => $entry) {
            if ($entry['kind'] === 'route' || isset($hasRoute[$id])) {
                $visible[$id] = true;
                if ($entry['parent'] !== null) {
                    $hasRoute[$entry['parent']] = true;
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
