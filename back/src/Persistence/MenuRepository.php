<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Persistence;

use Doctrine\DBAL\Connection;
use SymSvel\Module\Menus\Navigation\MenuTree;

/** @internal Stores composition, not authorization or target resolution. */
final class MenuRepository
{
    public function __construct(private readonly Connection $connection)
    {
    }

    public function create(string $scope, string $key): string
    {
        if (!in_array($scope, ['bo', 'app', 'front'], true) || !self::key($key)) {
            throw new \InvalidArgumentException('menus.identity.invalid');
        }

        $id = bin2hex(random_bytes(16));
        $this->connection->insert('symsvel_menus', [
            'id' => $id, 'menu_scope' => $scope, 'menu_key' => $key, 'generation' => 0,
        ]);
        return $id;
    }

    /** Bounded keyset listing, independent of the installed host set. */
    public function list(?string $scope = null, ?string $after = null): array
    {
        if ($scope !== null && !in_array($scope, ['bo', 'app', 'front'], true)) {
            throw new \InvalidArgumentException('menus.identity.invalid');
        }
        if ($after !== null) {
            self::identity($after);
        }
        $query = $this->connection->createQueryBuilder()
            ->select('id', 'menu_scope', 'menu_key', 'generation')->from('symsvel_menus')
            ->orderBy('id', 'ASC')->setMaxResults(100);
        if ($scope !== null) {
            $query->andWhere('menu_scope = :scope')->setParameter('scope', $scope);
        }
        if ($after !== null) {
            $query->andWhere('id > :after')->setParameter('after', $after);
        }
        return $query->executeQuery()->fetchAllAssociative();
    }

    public function findByKey(string $scope, string $key): ?array
    {
        if (!in_array($scope, ['bo', 'app', 'front'], true) || !self::key($key)) {
            throw new \InvalidArgumentException('menus.identity.invalid');
        }
        $id = $this->connection->fetchOne(
            'SELECT id FROM symsvel_menus WHERE menu_scope = ? AND menu_key = ?', [$scope, $key],
        );
        return $id === false ? null : $this->find((string) $id);
    }

    /** Single-statement snapshot so generation and entries cannot describe different writes. */
    public function find(string $id): ?array
    {
        self::identity($id);
        $rows = $this->connection->fetchAllAssociative(
            'SELECT m.menu_scope, m.menu_key, m.generation, i.item_id, i.parent_id, i.sort_order, i.kind, i.target, i.labels FROM symsvel_menus m LEFT JOIN symsvel_menu_items i ON i.menu_id = m.id WHERE m.id = ?',
            [$id],
        );
        if ($rows === []) {
            return null;
        }
        $items = [];
        foreach ($rows as $row) {
            if ($row['item_id'] === null) {
                continue;
            }
            $items[] = [
                'id' => (int) $row['item_id'],
                'parent' => $row['parent_id'] === null ? null : (int) $row['parent_id'],
                'position' => (int) $row['sort_order'],
                'kind' => $row['kind'],
                'target' => $row['target'],
                'labels' => json_decode($row['labels'], true, 16, JSON_THROW_ON_ERROR),
            ];
        }
        return [
            'id' => $id,
            'scope' => $rows[0]['menu_scope'],
            'key' => $rows[0]['menu_key'],
            'generation' => (int) $rows[0]['generation'],
            'items' => self::validate($items),
        ];
    }

    /** Replace one complete editable tree, or leave all previously stored data unchanged. */
    public function replaceTree(string $id, int $expectedGeneration, array $items): int
    {
        self::identity($id);
        if ($expectedGeneration < 0 || $expectedGeneration >= 2147483647) {
            throw new \InvalidArgumentException('menus.generation.invalid');
        }
        $items = self::validate($items);
        $next = $expectedGeneration + 1;

        return $this->connection->transactional(function () use ($id, $expectedGeneration, $items, $next): int {
            if ($this->connection->update('symsvel_menus', ['generation' => $next], [
                'id' => $id, 'generation' => $expectedGeneration,
            ]) !== 1) {
                throw new \DomainException('menus.generation.conflict');
            }
            $this->connection->delete('symsvel_menu_items', ['menu_id' => $id]);
            foreach ($items as $item) {
                $this->connection->insert('symsvel_menu_items', [
                    'menu_id' => $id, 'item_id' => $item['id'], 'parent_id' => $item['parent'],
                    'sort_order' => $item['position'], 'kind' => $item['kind'], 'target' => $item['target'],
                    'labels' => json_encode((object) $item['labels'], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE),
                ]);
            }
            return $next;
        });
    }

    private static function validate(array $items): array
    {
        if (!array_is_list($items) || count($items) > 1000) {
            throw new \InvalidArgumentException('menus.tree.invalid');
        }

        $normalized = [];
        foreach ($items as $item) {
            if (!is_array($item) || !array_key_exists('parent', $item)
                || !array_key_exists('target', $item) || !is_array($item['labels'] ?? null)) {
                throw new \InvalidArgumentException('menus.item.invalid');
            }
            foreach (['id', 'position'] as $field) {
                if (!is_int($item[$field] ?? null) || $item[$field] > 2147483647) {
                    throw new \InvalidArgumentException('menus.item.invalid');
                }
            }
            if ($item['parent'] !== null && (!is_int($item['parent']) || $item['parent'] > 2147483647)) {
                throw new \InvalidArgumentException('menus.item.invalid');
            }

            $kind = $item['kind'] ?? null;
            $target = $item['target'];
            $valid = match ($kind) {
                'page' => is_string($target) && preg_match('/\A[0-9a-f]{32}\z/D', $target) === 1,
                'route', 'module' => is_string($target) && self::key($target),
                'external' => is_string($target) && self::external($target),
                'group', 'separator' => $target === null,
                default => false,
            };
            $labels = $item['labels'];
            if (!$valid || count($labels) > 100 || (in_array($kind, ['group', 'external'], true) && $labels === [])) {
                throw new \InvalidArgumentException('menus.item.invalid');
            }
            foreach ($labels as $locale => $label) {
                if (!is_string($locale) || strlen($locale) > 20 || !preg_match('/\A[a-z]{2,4}(?:-[a-z0-9]{2,8})*\z/D', $locale)
                    || !is_string($label) || strlen($label) > 255 || trim($label) === ''
                    || !preg_match('//u', $label) || preg_match('/[\x00-\x1f\x7f]/', $label)) {
                    throw new \InvalidArgumentException('menus.label.invalid');
                }
            }
            ksort($labels, SORT_STRING);
            $normalized[] = [
                'id' => $item['id'], 'parent' => $item['parent'], 'position' => $item['position'],
                'kind' => $kind, 'target' => $target, 'labels' => $labels,
            ];
        }

        return MenuTree::ordered($normalized);
    }

    private static function key(string $key): bool
    {
        return strlen($key) <= 160 && preg_match('/\A[a-z][a-z0-9_-]*(?:\.[a-z][a-z0-9_-]*)*\z/D', $key) === 1;
    }

    private static function identity(string $id): void
    {
        if (!preg_match('/\A[0-9a-f]{32}\z/D', $id)) {
            throw new \InvalidArgumentException('menus.identity.invalid');
        }
    }

    private static function external(string $url): bool
    {
        if (strlen($url) > 2048 || preg_match('/[\x00-\x20\x7f]/', $url) || str_contains($url, '\\')
            || filter_var($url, FILTER_VALIDATE_URL) === false) {
            return false;
        }
        $parts = parse_url($url);
        return is_array($parts) && in_array(strtolower($parts['scheme'] ?? ''), ['https', 'http'], true)
            && !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass']);
    }
}
