<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Declaration\NavigationDefinitionProvider;
use SymSvel\Module\Menus\Declaration\NavigationPlacement;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\PlacementRepository;

final class PlacementRepositoryTest extends TestCase
{
    private Connection $connection;
    private MenuRepository $menus;

    protected function setUp(): void
    {
        $this->connection = DatabaseFixture::connect();
        DatabaseFixture::migrate($this->connection);
        $this->menus = new MenuRepository($this->connection);
    }

    protected function tearDown(): void
    {
        DatabaseFixture::close($this->connection);
    }

    public function testAssignmentReuseRemovalAndReturnOfDeclaration(): void
    {
        $menu = $this->menus->create('front', 'resources');
        $repo = $this->placements(['main', 'footer']);
        self::assertSame(['menu_id' => null, 'generation' => 0], $repo->find('front', 'main'));
        self::assertSame(1, $repo->assign('front', 'main', $menu, 0));
        self::assertSame(1, $repo->assign('front', 'footer', $menu, 0));
        self::assertSame(['menu_id' => $menu, 'generation' => 1], $repo->find('front', 'main'));
        self::assertNull($this->placements(['footer'])->find('front', 'main'));
        self::assertSame(['menu_id' => $menu, 'generation' => 1], $repo->find('front', 'main'));
        self::assertSame(2, $repo->assign('front', 'main', null, 1));
        self::assertSame(['menu_id' => null, 'generation' => 2], $repo->find('front', 'main'));
        self::assertSame(['menu_id' => $menu, 'generation' => 1], $repo->find('front', 'footer'));
        self::assertNotNull($this->menus->find($menu));
    }

    public function testConflictsAndScopeMismatchDoNotChangeAssignment(): void
    {
        $front = $this->menus->create('front', 'resources');
        $app = $this->menus->create('app', 'resources');
        $repo = $this->placements(['main']);
        $repo->assign('front', 'main', $front, 0);
        foreach ([
            ['menus.placement.conflict', fn () => $repo->assign('front', 'main', null, 0)],
            ['menus.placement.conflict', fn () => $repo->assign('front', 'main', null, 2)],
            ['menus.placement.menu_unavailable', fn () => $repo->assign('front', 'main', $app, 1)],
            ['menus.placement.unknown', fn () => $repo->assign('front', 'missing', $front, 0)],
        ] as [$expected, $operation]) {
            try {
                $operation();
                self::fail('Expected assignment rejection.');
            } catch (\DomainException $e) {
                self::assertSame($expected, $e->getMessage());
            }
            self::assertSame(['menu_id' => $front, 'generation' => 1], $repo->find('front', 'main'));
        }
    }

    private function placements(array $keys): PlacementRepository
    {
        $provider = new class($keys) implements NavigationDefinitionProvider {
            public function __construct(private array $keys) {}
            public function definitions(): iterable
            {
                foreach ($this->keys as $key) {
                    yield new NavigationPlacement('front', $key, 'bo.menus.'.$key);
                }
            }
        };

        return new PlacementRepository($this->connection, new NavigationCatalogue([$provider]));
    }
}
