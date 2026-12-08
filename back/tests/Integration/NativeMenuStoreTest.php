<?php

declare(strict_types=1);

namespace SymSvel\Module\Menus\Tests\Integration;

use Doctrine\DBAL\Connection;
use PHPUnit\Framework\TestCase;
use SymSvel\Module\Menus\Declaration\NativeMenuSlots;
use SymSvel\Module\Menus\Declaration\NativeShellNavigationProvider;
use SymSvel\Module\Menus\Declaration\NavigationCatalogue;
use SymSvel\Module\Menus\Persistence\MenuRepository;
use SymSvel\Module\Menus\Persistence\NativeMenuStore;
use SymSvel\Module\Menus\Persistence\PlacementRepository;

final class NativeMenuStoreTest extends TestCase
{
    private Connection $connection;
    private MenuRepository $menus;
    private PlacementRepository $placements;
    private NativeMenuStore $store;

    protected function setUp(): void
    {
        $this->connection = DatabaseFixture::connect();
        DatabaseFixture::migrate($this->connection);
        $this->menus = new MenuRepository($this->connection);
        $catalogue = new NavigationCatalogue([new NativeShellNavigationProvider([])]);
        $this->placements = new PlacementRepository($this->connection, $catalogue);
        $this->store = new NativeMenuStore($this->connection, $this->menus, $this->placements,
            new NativeMenuSlots('https://app.example.test', 'https://front.example.test'));
    }

    protected function tearDown(): void
    {
        DatabaseFixture::close($this->connection);
    }

    private static function items(): array
    {
        return [['id'=>1,'parent'=>null,'position'=>0,'kind'=>'group','target'=>null,'labels'=>['en'=>'Help']]];
    }

    public function testNativeSlotsDependOnRuntimeOriginsAndNeverCreateOnRead(): void
    {
        self::assertSame(['bo'=>['shell.sidebar']], (new NativeMenuSlots())->available());
        self::assertSame([
            'bo'=>['shell.sidebar'],
            'app'=>['shell.sidebar','shell.main','shell.footer'],
            'front'=>['shell.main','shell.footer'],
        ], (new NativeMenuSlots('https://app.example.test','https://front.example.test'))->available());
        self::assertSame(['bo'=>['shell.sidebar'],'app'=>['shell.sidebar','shell.main','shell.footer']],
            (new NativeMenuSlots('https://app.example.test'))->available());
        self::assertSame(['bo'=>['shell.sidebar'],'front'=>['shell.main','shell.footer']],
            (new NativeMenuSlots('', 'https://front.example.test'))->available());
        self::assertNull($this->store->find('bo','shell.topbar'));
        self::assertNull($this->store->find('app','shell.topbar'));
        self::assertNull($this->store->find('front','custom'));
        self::assertTrue($this->store->find('bo','shell.sidebar')['enabled']);
        self::assertTrue($this->store->find('front','shell.main')['enabled']);
        self::assertFalse($this->store->find('app','shell.main')['enabled']);
        self::assertSame([], $this->menus->list());
        self::assertSame(0, (int) $this->connection->fetchOne('SELECT COUNT(*) FROM symsvel_menu_placements'));
    }

    public function testDisableAndReactivatePreserveTheSameTree(): void
    {
        $saved = $this->store->save('app','shell.main',0,0,true,self::items());
        self::assertSame(1,$saved['generation']);
        $id = $this->menus->findByKey('app','shell.main')['id'];
        self::assertSame($id,$this->placements->find('app','shell.main')['menu_id']);
        $disabled = $this->store->save('app','shell.main',1,1,false,self::items());
        self::assertFalse($disabled['enabled']);
        self::assertNull($this->placements->find('app','shell.main')['menu_id']);
        self::assertSame(self::items(),$this->store->find('app','shell.main')['items']);
        $active = $this->store->save('app','shell.main',2,2,true,self::items());
        self::assertSame(3,$active['generation']);
        self::assertSame($id,$this->placements->find('app','shell.main')['menu_id']);
        self::assertCount(1,$this->menus->list('app'));
    }

    public function testStaleAndInvalidWritesRollBackBothPointersAndTrees(): void
    {
        $saved = $this->store->save('front','shell.footer',0,0,true,self::items());
        $invalid = self::items();
        $invalid[0]['parent'] = 1;
        foreach ([
            fn () => $this->store->save('front','shell.footer',0,1,true,[]),
            fn () => $this->store->save('front','shell.footer',1,0,true,[]),
            fn () => $this->store->save('front','shell.footer',1,1,false,[]),
            fn () => $this->store->save('front','shell.footer',1,1,true,$invalid),
        ] as $write) {
            try { $write(); self::fail('Expected write rejection.'); }
            catch (\DomainException | \InvalidArgumentException) {}
            self::assertSame($saved,$this->store->find('front','shell.footer'));
        }
        try {
            $this->store->save('app','shell.footer',0,0,true,$invalid);
            self::fail('Expected invalid initial write rejection.');
        } catch (\InvalidArgumentException) {}
        self::assertNull($this->menus->findByKey('app','shell.footer'));
        self::assertSame(['menu_id'=>null,'generation'=>0],$this->placements->find('app','shell.footer'));
    }

    public function testLegacySharedTreeIsNotRenamedOrDeleted(): void
    {
        $legacy = $this->menus->create('front','legacy');
        $this->menus->replaceTree($legacy,0,self::items());
        $this->placements->assign('front','shell.main',$legacy,0);
        $this->placements->assign('front','shell.footer',$legacy,0);
        $before = $this->store->find('front','shell.main');
        self::assertSame(self::items(),$before['items']);
        $this->store->save('front','shell.main',1,1,true,self::items());
        self::assertNotSame($legacy,$this->placements->find('front','shell.main')['menu_id']);
        self::assertSame($legacy,$this->placements->find('front','shell.footer')['menu_id']);
        self::assertSame(self::items(),$this->menus->find($legacy)['items']);
    }

    public function testSharedCanonicalTreeCannotMutateAnotherSlot(): void
    {
        $id = $this->menus->create('front','shell.main');
        $this->menus->replaceTree($id,0,self::items());
        $this->placements->assign('front','shell.main',$id,0);
        $this->placements->assign('front','shell.footer',$id,0);
        try {
            $this->store->save('front','shell.main',1,1,true,[]);
            self::fail('Expected shared tree conflict.');
        } catch (\DomainException) {}
        self::assertSame(self::items(),$this->menus->find($id)['items']);
        self::assertSame($id,$this->placements->find('front','shell.footer')['menu_id']);
    }

    public function testDistinctLegacyTopbarIsReportedAndRetainedWithoutSilentMerge(): void
    {
        $legacy = $this->menus->create('app','legacy-topbar');
        $this->menus->replaceTree($legacy,0,self::items());
        $this->placements->assign('app','shell.topbar',$legacy,0);
        $main = $this->store->find('app','shell.main');
        self::assertTrue($main['legacyTopbar']);
        self::assertSame([],$main['items']);
        $saved = $this->store->save('app','shell.main',0,0,true,self::items());
        self::assertTrue($saved['legacyTopbar']);
        self::assertSame($legacy,$this->placements->find('app','shell.topbar')['menu_id']);
        self::assertSame(self::items(),$this->menus->find($legacy)['items']);
        self::assertNull($this->store->find('app','shell.topbar'));
    }

    public function testFourLetterDataLabelsAreRetained(): void
    {
        $items = self::items();
        $items[0]['labels']['abcd'] = 'Localized';
        $this->store->save('front','shell.main',0,0,true,$items);
        self::assertSame('Localized',$this->store->find('front','shell.main')['items'][0]['labels']['abcd']);
    }

    public function testConflictingCanonicalAndLegacyAssignmentsAreNotSilentlyOverwritten(): void
    {
        $legacy = $this->menus->create('app','legacy');
        $this->menus->create('app','shell.main');
        $this->placements->assign('app','shell.main',$legacy,0);
        $this->expectException(\DomainException::class);
        $this->store->find('app','shell.main');
    }
}
