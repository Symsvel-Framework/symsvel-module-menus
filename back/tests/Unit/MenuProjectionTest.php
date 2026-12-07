<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NavigationBlock;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NavigationDefinitionProvider;
use SymSvel\Module\Menus\Declaration\NavigationRoute;
use SymSvel\Module\Menus\Navigation\MenuProjection;

final class MenuProjectionTest extends TestCase
{
    public function testFiltersUnresolvedAndUnauthorizedReferencesWithoutMutatingTree(): void
    {
        $provider = new class implements NavigationDefinitionProvider {
            public function definitions(): iterable
            {
                yield new NavigationRoute('front', 'blog.list', 'front.blog.list');
                yield new NavigationRoute('front', 'blog.archive', 'front.blog.archive');
                yield new NavigationRoute('app', 'app.profile', 'app.users.profile');
                yield new NavigationBlock('front', 'blog.main', 'front.blog.title', [
                    ['id' => 1, 'parent' => null, 'position' => 0, 'kind' => 'route', 'target' => 'blog.list', 'labelKey' => null],
                    ['id' => 2, 'parent' => null, 'position' => 1, 'kind' => 'route', 'target' => 'blog.archive', 'labelKey' => null],
                ]);
            }
        };
        $projection = new MenuProjection(new NavigationCatalogue([$provider]));
        $page = str_repeat('a', 32);
        $items = [
            self::item(1, null, 0, 'group', null),
            self::item(2, 1, 0, 'module', 'blog.main'),
            self::item(3, null, 1, 'page', $page),
            self::item(4, null, 2, 'route', 'app.profile'),
            self::item(5, null, 3, 'module', 'missing.main'),
            self::item(6, null, 4, 'group', null),
            self::item(7, 6, 0, 'route', 'blog.archive'),
        ];
        $visible = $projection->visible('front', $items, ['blog.list' => true, 'app.profile' => true], [$page => true]);
        self::assertSame([1, 2, 3], array_column($visible, 'id'));
        self::assertSame(['blog.list'], array_column($visible[1]['block'], 'target'));
        self::assertSame([], $projection->visible('front', $items, [], []));
        self::assertCount(7, $items);
        self::assertArrayNotHasKey('block', $items[1]);
    }

    private static function item(int $id, ?int $parent, int $position, string $kind, ?string $target): array
    {
        return compact('id', 'parent', 'position', 'kind', 'target') + ['labels' => []];
    }
}
