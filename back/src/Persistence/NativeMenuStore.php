<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;

/**
 * One persistent tree per native slot. The existing placement assignment is
 * an internal activation pointer; clearing it never deletes the tree.
 * Administrative ACL and target policy belong to the caller, not this store.
 *
 * @internal
 */
final readonly class NativeMenuStore
{
    public function __construct(
        private Connection $connection,
        private MenuRepository $menus,
        private PlacementRepository $placements,
        private NativeMenuSlots $slots,
    ) {}

    /** No database mutation on read, including a freshly installed project. */
    public function find(string $scope, string $key): ?array
    {
        if (!$this->slots->contains($scope, $key)) return null;
        $assignment = $this->placements->find($scope, $key);
        if ($assignment === null) return null;
        $canonical = $this->menus->findByKey($scope, $key);
        $assigned = $assignment['menu_id'] === null ? null : $this->menus->find($assignment['menu_id']);

        // Never silently choose between two independently configured trees.
        if ($assigned !== null && $canonical !== null && $assigned['id'] !== $canonical['id']) {
            throw new \DomainException('menus.placement.conflict');
        }
        if ($assigned !== null && $assigned['scope'] !== $scope) {
            throw new \DomainException('menus.placement.conflict');
        }
        $tree = $canonical ?? $assigned;
        return [
            'scope' => $scope,
            'key' => $key,
            'enabled' => !$this->slots->toggleable($scope, $key) || $assignment['menu_id'] !== null,
            'toggleable' => $this->slots->toggleable($scope, $key),
            'generation' => $tree['generation'] ?? 0,
            'placementGeneration' => $assignment['generation'],
            'items' => $tree['items'] ?? [],
            // Legacy authenticated topbar is retained separately, never silently overwritten.
            'legacyTopbar' => $scope === 'app' && $key === 'shell.main'
                ? $this->legacyTopbar($assignment['menu_id']) : false,
        ];
    }

    private function legacyTopbar(?string $mainId): bool
    {
        $legacy = $this->placements->find('app', 'shell.topbar');
        return $legacy !== null && $legacy['menu_id'] !== null && $legacy['menu_id'] !== $mainId
            && ($this->menus->find($legacy['menu_id'])['items'] ?? []) !== [];
    }

    /** Replace a slot's tree and activation pointer as one transaction. */
    public function save(string $scope, string $key, int $generation, int $placementGeneration, bool $enabled, array $items): array
    {
        if (!$this->slots->contains($scope, $key) || (!$enabled && !$this->slots->toggleable($scope, $key))) {
            throw new \InvalidArgumentException('menus.placement.invalid');
        }
        try {
            return $this->connection->transactional(function () use ($scope, $key, $generation, $placementGeneration, $enabled, $items): array {
                $existing = $this->find($scope, $key);
                if ($existing === null || $existing['generation'] !== $generation || $existing['placementGeneration'] !== $placementGeneration) {
                    throw new \DomainException('menus.generation.conflict');
                }
                $canonical = $this->menus->findByKey($scope, $key);
                if ($canonical === null) {
                    // A legacy shared tree is copied by the submitted snapshot,
                    // not renamed or deleted: other assignments remain intact.
                    $id = $this->menus->create($scope, $key);
                    $expected = 0;
                } else {
                    $id = $canonical['id'];
                    // A legacy assignment may still share even a canonical key.
                    // Refuse to alter another slot indirectly until it is reconciled.
                    if ((int) $this->connection->fetchOne(
                        'SELECT COUNT(*) FROM symsvel_menu_placements WHERE menu_id = ? AND NOT (menu_scope = ? AND placement_key = ?)',
                        [$id, $scope, $key],
                    ) !== 0) {
                        throw new \DomainException('menus.placement.conflict');
                    }
                    $expected = $generation;
                }
                $nextPlacement = $this->placements->assign($scope, $key, $enabled ? $id : null, $placementGeneration);
                $nextTree = $this->menus->replaceTree($id, $expected, $items);
                return [
                    'scope' => $scope, 'key' => $key, 'enabled' => $enabled,
                    'toggleable' => $existing['toggleable'], 'generation' => $nextTree,
                    'placementGeneration' => $nextPlacement,
                    'items' => $this->menus->find($id)['items'],
                    'legacyTopbar' => $scope === 'app' && $key === 'shell.main'
                        ? $this->legacyTopbar($enabled ? $id : null) : false,
                ];
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new \DomainException('menus.generation.conflict', 0, $exception);
        }
    }
}
