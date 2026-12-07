<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Navigation;

/** Validates and orders the editable entries of a single menu, not module-owned subtrees. */
final class MenuTree
{
    private const KINDS = ['page', 'route', 'module', 'external', 'group', 'separator'];

    /**
     * @param list<array{id: int, parent: ?int, position: int, kind: string}> $entries
     * @return list<array{id: int, parent: ?int, position: int, kind: string}>
     */
    public static function ordered(array $entries): array
    {
        $byId = [];
        $children = [];
        foreach ($entries as $entry) {
            if (!is_int($entry['id'] ?? null) || $entry['id'] < 1
                || !array_key_exists('parent', $entry)
                || ($entry['parent'] !== null && (!is_int($entry['parent']) || $entry['parent'] < 1))
                || !is_int($entry['position'] ?? null) || $entry['position'] < 0
                || !in_array($entry['kind'] ?? null, self::KINDS, true)
                || isset($byId[$entry['id']])) {
                throw new \InvalidArgumentException('Invalid or duplicate menu entry.');
            }

            $parent = $entry['parent'] ?? 0;
            if (isset($children[$parent][$entry['position']])) {
                throw new \InvalidArgumentException('Duplicate sibling position.');
            }

            $byId[$entry['id']] = $entry;
            $children[$parent][$entry['position']] = $entry;
        }

        foreach ($byId as $entry) {
            $parent = $entry['parent'];
            if ($parent !== null && (!isset($byId[$parent])
                || in_array($byId[$parent]['kind'], ['module', 'separator'], true))) {
                throw new \InvalidArgumentException('Invalid menu parent.');
            }
        }

        foreach ($children as &$siblings) {
            ksort($siblings, SORT_NUMERIC);
        }
        unset($siblings);

        // Iterative preorder: avoids recursive traversal of user-controlled depth.
        $stack = array_reverse(array_values($children[0] ?? []));
        $ordered = [];
        while ($stack !== []) {
            $entry = array_pop($stack);
            $ordered[] = $entry;
            foreach (array_reverse(array_values($children[$entry['id']] ?? [])) as $child) {
                $stack[] = $child;
            }
        }

        // Every entry has at most one parent; any unreachable component contains a cycle.
        if (count($ordered) !== count($byId)) {
            throw new \InvalidArgumentException('Cyclic menu tree.');
        }

        return $ordered;
    }
}
