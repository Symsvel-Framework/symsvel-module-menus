<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Unit;

use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NavigationBlock;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NavigationDefinitionProvider;
use SymSvel\Module\Menus\Declaration\NavigationPlacement;
use SymSvel\Module\Menus\Declaration\NavigationRoute;
use SymSvel\Module\Menus\Navigation\BlockProjection;

final class NavigationCatalogueTest extends TestCase
{
    public function testScopeIsolationAndImmutableBlockProjection(): void
    {
        $placement = new NavigationPlacement('front', 'main', 'bo.menus.main');
        $route = new NavigationRoute('front', 'blog.list', 'front.blog.list');
        $child = new NavigationRoute('front', 'blog.archive', 'front.blog.archive');
        $block = new NavigationBlock('front', 'blog.main', 'front.blog.title', [
            self::entry(3, 2, 0, 'route', 'blog.archive'),
            self::entry(2, 1, 0, 'route', 'blog.list'),
            self::entry(1, null, 0, 'group', null, 'front.blog.title'),
        ]);
        $catalogue = new NavigationCatalogue([self::provider([
            $block, $child, $placement, $route, new NavigationPlacement('app', 'main', 'bo.menus.main'),
        ])]);
        self::assertSame(['app:main', 'front:main'], array_keys($catalogue->placements()));
        self::assertSame($placement, $catalogue->placement('front', 'main'));
        self::assertSame($block, $catalogue->block('front', 'blog.main'));
        self::assertNull($catalogue->block('app', 'blog.main'));
        self::assertSame([1, 2, 3], array_column($block->entries, 'id'));
        self::assertSame([], BlockProjection::visible($block, []));
        self::assertSame([], BlockProjection::visible($block, ['blog.archive' => true]));
        self::assertSame([1, 2], array_column(BlockProjection::visible($block, ['blog.list' => true]), 'id'));
        self::assertSame([1, 2, 3], array_column(BlockProjection::visible($block, ['blog.list' => true, 'blog.archive' => true]), 'id'));
        self::assertCount(3, $block->entries);
    }

    public function testDuplicateDefinitionIsRejected(): void
    {
        $placement = new NavigationPlacement('front', 'main', 'bo.menus.main');
        $this->expectException(\LogicException::class);
        new NavigationCatalogue([self::provider([$placement]), self::provider([$placement])]);
    }

    public function testCrossScopeRouteCannotPopulateBlock(): void
    {
        $block = new NavigationBlock('front', 'blog.main', 'front.blog.title', [
            self::entry(1, null, 0, 'route', 'blog.list'),
        ]);
        $this->expectException(\LogicException::class);
        new NavigationCatalogue([self::provider([$block, new NavigationRoute('app', 'blog.list', 'app.blog.list')])]);
    }

    public function testRawLabelsAreRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new NavigationPlacement('front', 'main', 'Main menu');
    }

    public function testNestedModuleIsRejected(): void
    {
        $this->expectException(\InvalidArgumentException::class);
        new NavigationBlock('front', 'blog.main', 'front.blog.title', [
            self::entry(1, null, 0, 'module', 'other.main'),
        ]);
    }

    private static function entry(int $id, ?int $parent, int $position, string $kind, ?string $target, ?string $labelKey = null): array
    {
        return compact('id', 'parent', 'position', 'kind', 'target', 'labelKey');
    }

    private static function provider(array $definitions): NavigationDefinitionProvider
    {
        return new class($definitions) implements NavigationDefinitionProvider {
            public function __construct(private array $values) {}
            public function definitions(): iterable { yield from $this->values; }
        };
    }
}
