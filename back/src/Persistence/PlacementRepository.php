<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Persistence;

use Doctrine\DBAL\Connection;
use Doctrine\DBAL\Exception\UniqueConstraintViolationException;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;

/** @internal Assigns menus to declared slots; callers must enforce administrative permissions. */
final readonly class PlacementRepository
{
    public function __construct(
        private Connection $connection,
        private NavigationCatalogue $catalogue,
    ) {
    }

    /** An absent declaration hides a retained assignment; no cleanup or silent reassignment. */
    public function find(string $scope, string $key): ?array
    {
        if ($this->catalogue->placement($scope, $key) === null) {
            return null;
        }
        $row = $this->connection->fetchAssociative(
            'SELECT menu_id, generation FROM symsvel_menu_placements WHERE menu_scope = ? AND placement_key = ?',
            [$scope, $key],
        );
        return $row === false
            ? ['menu_id' => null, 'generation' => 0]
            : ['menu_id' => $row['menu_id'], 'generation' => (int) $row['generation']];
    }

    /** Generation 0 creates a row; clearing an assignment retains its generation. */
    public function assign(string $scope, string $key, ?string $menuId, int $expectedGeneration): int
    {
        if ($this->catalogue->placement($scope, $key) === null) {
            throw new \DomainException('menus.placement.unknown');
        }
        if ($expectedGeneration < 0 || $expectedGeneration >= 2147483647
            || ($menuId !== null && !preg_match('/\A[0-9a-f]{32}\z/D', $menuId))) {
            throw new \InvalidArgumentException('menus.placement.invalid');
        }

        $next = $expectedGeneration + 1;
        try {
            return $this->connection->transactional(function () use ($scope, $key, $menuId, $expectedGeneration, $next): int {
                if ($menuId !== null && $this->connection->fetchOne(
                    'SELECT id FROM symsvel_menus WHERE id = ? AND menu_scope = ?', [$menuId, $scope],
                ) === false) {
                    throw new \DomainException('menus.placement.menu_unavailable');
                }

                $identity = ['menu_scope' => $scope, 'placement_key' => $key];
                if ($expectedGeneration === 0) {
                    $this->connection->insert('symsvel_menu_placements', $identity + [
                        'menu_id' => $menuId, 'generation' => $next,
                    ]);
                } elseif ($this->connection->update('symsvel_menu_placements', [
                    'menu_id' => $menuId, 'generation' => $next,
                ], $identity + ['generation' => $expectedGeneration]) !== 1) {
                    throw new \DomainException('menus.placement.conflict');
                }

                return $next;
            });
        } catch (UniqueConstraintViolationException $exception) {
            throw new \DomainException('menus.placement.conflict', 0, $exception);
        }
    }
}
