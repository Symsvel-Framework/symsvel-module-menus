<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Declaration;

use SymSvel\Module\Menus\Navigation\MenuTree;

/** Module-owned internal tree. The administrator positions the entire block. */
final readonly class NavigationBlock
{
    /** @var list<array{id:int,parent:?int,position:int,kind:string,target:?string,labelKey:?string}> */
    public array $entries;

    public function __construct(
        public string $scope,
        public string $key,
        public string $labelKey,
        array $entries,
    ) {
        NavigationIdentity::validate($scope, $key, $labelKey);
        if (!array_is_list($entries) || $entries === [] || count($entries) > 250) {
            throw new \InvalidArgumentException('Invalid navigation block size.');
        }
        $normalized = [];
        foreach ($entries as $entry) {
            if (!is_array($entry) || !array_key_exists('parent', $entry)
                || !array_key_exists('target', $entry) || !array_key_exists('labelKey', $entry)) {
                throw new \InvalidArgumentException('Invalid navigation block entry.');
            }
            $kind = $entry['kind'] ?? null;
            $target = $entry['target'];
            $label = $entry['labelKey'];
            if ($kind === 'route' && is_string($target) && $label === null) {
                NavigationIdentity::validate($scope, $target, $labelKey);
            } elseif ($kind === 'group' && $target === null && is_string($label)) {
                NavigationIdentity::validateLabel($scope, $label);
            } elseif (!($kind === 'separator' && $target === null && $label === null)) {
                throw new \InvalidArgumentException('Invalid navigation block entry.');
            }
            $normalized[] = [
                'id' => $entry['id'] ?? null, 'parent' => $entry['parent'],
                'position' => $entry['position'] ?? null, 'kind' => $kind,
                'target' => $target, 'labelKey' => $label,
            ];
        }
        $this->entries = MenuTree::ordered($normalized);
    }
}
