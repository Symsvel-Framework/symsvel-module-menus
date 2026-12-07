<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Navigation\MenuTree;

final class MenuTreeTest extends TestCase
{
    public function testOrdersSiblingsAndKeepsWholeModuleBlock(): void
    {
        $entries = [
            self::entry(3, 1, 1, 'module'),
            self::entry(4, null, 2),
            self::entry(1, null, 0, 'group'),
            self::entry(2, 1, 0),
        ];

        self::assertSame([1, 2, 3, 4], array_column(MenuTree::ordered($entries), 'id'));
        self::assertSame([], MenuTree::ordered([]));
    }

    #[DataProvider('invalidTrees')]
    public function testRejectsInvalidTree(array $entries): void
    {
        $this->expectException(\InvalidArgumentException::class);
        MenuTree::ordered($entries);
    }

    public static function invalidTrees(): iterable
    {
        yield 'duplicate ID' => [[self::entry(1, null, 0), self::entry(1, null, 1)]];
        yield 'duplicate position' => [[self::entry(1, null, 0), self::entry(2, null, 0)]];
        yield 'missing parent' => [[self::entry(1, 2, 0)]];
        yield 'self cycle' => [[self::entry(1, 1, 0)]];
        yield 'disconnected cycle' => [[self::entry(1, 2, 0), self::entry(2, 1, 0), self::entry(3, null, 0)]];
        yield 'module child' => [[self::entry(1, null, 0, 'module'), self::entry(2, 1, 0)]];
        yield 'separator child' => [[self::entry(1, null, 0, 'separator'), self::entry(2, 1, 0)]];
        yield 'unknown kind' => [[self::entry(1, null, 0, 'unknown')]];
        yield 'negative position' => [[self::entry(1, null, -1)]];
    }

    private static function entry(int $id, ?int $parent, int $position, string $kind = 'page'): array
    {
        return compact('id', 'parent', 'position', 'kind');
    }
}
